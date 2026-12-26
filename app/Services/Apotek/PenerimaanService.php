<?php

namespace App\Services\Apotek;

use App\Models\Apotek\OpnameDetail;
use App\Models\Apotek\PembayaranSupplier;
use App\Models\Apotek\Penerimaan;
use App\Models\Apotek\PenerimaanDetail;
use App\Models\Apotek\PengeluaranResep;
use App\Models\Apotek\PenjualanUmumDetail;
use App\Models\Apotek\ReturPasienDetail;
use App\Models\Apotek\ReturSupplierDetail;
use App\Models\Apotek\StokBatch;
use App\Models\Master\Obat;
use App\Models\Master\Supplier;
use App\Models\Sys\LogAktivitas;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Penerimaan obat dari supplier (business-rules §8.3).
 */
class PenerimaanService
{
    public function __construct(private StokService $stok) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function simpan(array $data, User $oleh): Penerimaan
    {
        return DB::transaction(function () use ($data, $oleh) {
            $supplierId = (int) $data['supplier_id'];
            $noFaktur = (string) $data['no_faktur'];

            $supplier = Supplier::whereKey($supplierId)->lockForUpdate()->firstOrFail();

            if (! $supplier->aktif) {
                throw new InvalidArgumentException("Supplier {$supplier->nama} tidak aktif dan tidak dapat menerima obat masuk.");
            }

            if (Penerimaan::where('supplier_id', $supplierId)->where('no_faktur', $noFaktur)->where('status', 'aktif')->exists()) {
                throw new InvalidArgumentException("Faktur {$noFaktur} sudah pernah diterima dari supplier ini.");
            }

            $ppn = $data['ppn_persen'] ?? null;
            $ppn = ($ppn === null || $ppn === '') ? null : (string) $ppn;

            $siap = [];
            $kunciBaris = [];
            $subtotalGross = '0.00';
            $diskonItemTotal = '0.00';

            foreach ($data['detail'] as $baris) {
                $obat = Obat::findOrFail((int) $baris['obat_id']);

                if (! $obat->aktif) {
                    throw new InvalidArgumentException("Obat {$obat->nama} tidak aktif dan tidak dapat diterima.");
                }

                $ed = $this->normalisasiEd($baris, (string) $data['tanggal_faktur'], $obat);
                $kunci = $obat->id.'|'.trim((string) $baris['nomor_bets']).'|'.$ed;

                if (isset($kunciBaris[$kunci])) {
                    throw new InvalidArgumentException("Baris obat {$obat->nama} nomor bets {$baris['nomor_bets']} dengan kedaluwarsa {$ed} muncul lebih dari sekali dalam satu faktur.");
                }

                $kunciBaris[$kunci] = true;

                $lineGross = $this->bulat(bcmul((string) $baris['jumlah'], (string) $baris['harga_beli'], 6));
                $diskonMode = (string) ($baris['diskon_mode'] ?? '');
                $diskonRupiah = $this->nominalDiskon($diskonMode, $baris['diskon_value'] ?? null, $lineGross);

                if (bccomp($diskonRupiah, $lineGross, 2) > 0) {
                    throw new InvalidArgumentException("Diskon obat {$obat->nama} melebihi nilai baris.");
                }

                $diskonPersen = $diskonMode === 'persen' && isset($baris['diskon_value']) && $baris['diskon_value'] !== ''
                    ? bcadd((string) $baris['diskon_value'], '0', 2)
                    : null;

                $subtotalGross = bcadd($subtotalGross, $lineGross, 2);
                $diskonItemTotal = bcadd($diskonItemTotal, $diskonRupiah, 2);

                $siap[] = [
                    'obat' => $obat,
                    'ed' => $ed,
                    'baris' => $baris,
                    'diskon_persen' => $diskonPersen,
                    'diskon_rupiah' => $diskonRupiah,
                ];
            }

            $penerimaan = Penerimaan::create([
                'no_faktur' => $noFaktur,
                'supplier_id' => $supplierId,
                'tanggal_faktur' => $data['tanggal_faktur'],
                'tanggal_terima' => $data['tanggal_terima'],
                'ppn_persen' => $ppn,
                'catatan' => $data['catatan'] ?? null,
                'tanggal_jatuh_tempo' => $data['tanggal_jatuh_tempo'] ?? null,
                'no_po_sp' => $data['no_po_sp'] ?? null,
                'penerima_id' => $oleh->id,
                'total' => '0',
            ]);

            foreach ($siap as $item) {
                $baris = $item['baris'];
                $obat = $item['obat'];

                $detail = PenerimaanDetail::create([
                    'penerimaan_id' => $penerimaan->id,
                    'obat_id' => $obat->id,
                    'nomor_bets' => $baris['nomor_bets'],
                    'tanggal_kedaluwarsa' => $item['ed'],
                    'jumlah' => $baris['jumlah'],
                    'harga_beli' => $baris['harga_beli'],
                    'diskon_persen' => $item['diskon_persen'],
                    'diskon_rupiah' => $item['diskon_rupiah'],
                ]);

                $this->stok->tambahBatch($detail, $oleh);
            }

            $dasarDiskonFaktur = bcsub($subtotalGross, $diskonItemTotal, 2);
            $diskonFaktur = $this->nominalDiskon(
                (string) ($data['diskon_faktur_mode'] ?? ''),
                $data['diskon_faktur_value'] ?? null,
                $dasarDiskonFaktur,
            );

            if (bccomp($diskonFaktur, $dasarDiskonFaktur, 2) > 0) {
                throw new InvalidArgumentException('Diskon faktur melebihi sisa subtotal setelah diskon item.');
            }

            $dpp = bcsub($dasarDiskonFaktur, $diskonFaktur, 2);
            $ppnNominal = $ppn === null ? '0.00' : $this->bulat(bcmul($dpp, bcdiv($ppn, '100', 6), 6));
            $materai = $this->bulat((string) ($data['materai'] ?? '0'));
            $koreksi = bcadd((string) ($data['koreksi'] ?? '0'), '0', 2);
            $total = bcadd(bcadd(bcadd($dpp, $ppnNominal, 2), $materai, 2), $koreksi, 2);

            if (bccomp($total, '0', 2) < 0) {
                throw new InvalidArgumentException('Total faktur tidak boleh negatif. Periksa kembali diskon dan koreksi.');
            }

            $penerimaan->update([
                'total' => $total,
                'diskon_faktur_rupiah' => $diskonFaktur,
                'materai' => $materai,
                'koreksi' => $koreksi,
                'ppn_nominal' => $ppnNominal,
            ]);

            LogAktivitas::catat($oleh, 'terima_obat', 'apt_penerimaan', $penerimaan->id);

            return $penerimaan->refresh();
        });
    }

    public function batalkan(Penerimaan $penerimaan, User $oleh, string $alasan): Penerimaan
    {
        $alasan = trim($alasan);

        if ($alasan === '') {
            throw new InvalidArgumentException('Alasan pembatalan wajib diisi.');
        }

        return DB::transaction(function () use ($penerimaan, $oleh, $alasan) {
            $terkunci = Penerimaan::whereKey($penerimaan->id)->lockForUpdate()->firstOrFail();

            if ($terkunci->status !== 'aktif') {
                throw new InvalidArgumentException("Faktur berstatus {$terkunci->status} tidak dapat dibatalkan.");
            }

            if (PembayaranSupplier::where('penerimaan_id', $terkunci->id)->where('status', 'aktif')->exists()) {
                throw new InvalidArgumentException('Faktur sudah memiliki pembayaran supplier dan tidak dapat dibatalkan.');
            }

            $batch = StokBatch::with(['obat', 'penerimaanDetail'])
                ->whereHas('penerimaanDetail', fn ($query) => $query->where('penerimaan_id', $terkunci->id))
                ->orderBy('obat_id')
                ->orderBy('tanggal_kedaluwarsa')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            foreach ($batch as $baris) {
                if (bccomp((string) $baris->jumlah_sisa, (string) $baris->jumlah_masuk, 3) !== 0) {
                    throw new InvalidArgumentException("Batch {$baris->nomor_bets} sudah terpakai dan faktur tidak dapat dibatalkan.");
                }

                $terpakai = PengeluaranResep::where('stok_batch_id', $baris->id)->exists()
                    || PenjualanUmumDetail::where('stok_batch_id', $baris->id)->exists()
                    || ReturPasienDetail::where('stok_batch_id', $baris->id)->exists()
                    || OpnameDetail::where('stok_batch_id', $baris->id)
                        ->whereHas('opname', fn ($query) => $query->where('status', '!=', 'batal'))
                        ->exists()
                    || ReturSupplierDetail::where('stok_batch_id', $baris->id)
                        ->whereHas('retur', fn ($query) => $query->where('status', '!=', 'batal'))
                        ->exists();

                if ($terpakai) {
                    throw new InvalidArgumentException("Batch {$baris->nomor_bets} sudah dipakai oleh transaksi lain dan faktur tidak dapat dibatalkan.");
                }
            }

            foreach ($batch as $baris) {
                $this->stok->kurangi(
                    $baris->obat,
                    (string) $baris->jumlah_masuk,
                    'batal_penerimaan',
                    $baris->penerimaanDetail,
                    $oleh,
                    $baris,
                );
            }

            $terkunci->update([
                'status' => 'batal',
                'alasan_batal' => $alasan,
                'dibatalkan_pada' => now(),
                'dibatalkan_oleh' => $oleh->id,
            ]);

            LogAktivitas::catat($oleh, 'batal_penerimaan', 'apt_penerimaan', $terkunci->id, [
                'alasan' => $alasan,
            ]);

            return $terkunci->refresh();
        }, 3);
    }

    /**
     * @param  array<string, mixed>  $baris
     */
    private function normalisasiEd(array $baris, string $tanggalFaktur, Obat $obat): string
    {
        $mode = (string) ($baris['ed_mode'] ?? 'spesifik');

        $ed = match ($mode) {
            'bulan_tahun' => $this->edAkhirBulan($baris, $obat),
            'kosong' => Carbon::parse($tanggalFaktur)->addYears(5)->toDateString(),
            'spesifik' => (string) ($baris['tanggal_kedaluwarsa'] ?? ''),
            default => throw new InvalidArgumentException('Mode kedaluwarsa tidak dikenal.'),
        };

        if ($ed === '') {
            throw new InvalidArgumentException("Tanggal kedaluwarsa {$obat->nama} wajib diisi.");
        }

        if (Carbon::parse($ed)->lt(today())) {
            throw new InvalidArgumentException("Tanggal kedaluwarsa {$obat->nama} tidak boleh di masa lalu.");
        }

        return $ed;
    }

    /**
     * @param  array<string, mixed>  $baris
     */
    private function edAkhirBulan(array $baris, Obat $obat): string
    {
        $bulan = $baris['ed_bulan'] ?? null;
        $tahun = $baris['ed_tahun'] ?? null;

        if ($bulan === null || $bulan === '' || $tahun === null || $tahun === '') {
            throw new InvalidArgumentException("Bulan dan tahun kedaluwarsa obat {$obat->nama} wajib diisi.");
        }

        if ((int) $bulan < 1 || (int) $bulan > 12) {
            throw new InvalidArgumentException("Bulan kedaluwarsa obat {$obat->nama} tidak valid.");
        }

        return Carbon::create((int) $tahun, (int) $bulan, 1)->endOfMonth()->toDateString();
    }

    private function bulat(string $nilai): string
    {
        return bcadd($nilai, '0.005', 2);
    }

    private function nominalDiskon(string $mode, mixed $nilai, string $dasar): string
    {
        if (($mode === '' || $mode === null) && $nilai !== null && $nilai !== '') {
            throw new InvalidArgumentException('Mode diskon wajib dipilih bila nilai diskon diisi.');
        }

        if (($mode === 'persen' || $mode === 'rupiah') && ($nilai === null || $nilai === '')) {
            throw new InvalidArgumentException('Nilai diskon wajib diisi bila mode diskon dipilih.');
        }

        if ($mode === '' || $nilai === null || $nilai === '') {
            return '0.00';
        }

        if ($mode === 'persen') {
            return $this->bulat(bcmul($dasar, bcdiv((string) $nilai, '100', 6), 6));
        }

        if ($mode === 'rupiah') {
            return $this->bulat((string) $nilai);
        }

        throw new InvalidArgumentException('Mode diskon tidak dikenal.');
    }
}
