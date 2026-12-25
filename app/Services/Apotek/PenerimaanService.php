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
                $siap[] = ['obat' => $obat, 'ed' => $ed, 'baris' => $baris];
            }

            $penerimaan = Penerimaan::create([
                'no_faktur' => $noFaktur,
                'supplier_id' => $supplierId,
                'tanggal_faktur' => $data['tanggal_faktur'],
                'tanggal_terima' => $data['tanggal_terima'],
                'ppn_persen' => $ppn,
                'catatan' => $data['catatan'] ?? null,
                'penerima_id' => $oleh->id,
                'total' => '0',
            ]);

            $subtotal = '0';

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
                ]);

                $this->stok->tambahBatch($detail, $oleh);

                $subtotal = bcadd(
                    $subtotal,
                    bcmul((string) $baris['jumlah'], (string) $baris['harga_beli'], 2),
                    2,
                );
            }

            $total = $ppn === null
                ? $subtotal
                : number_format(round((float) bcmul($subtotal, $this->faktor($ppn), 6), 2), 2, '.', '');

            $penerimaan->update(['total' => $total]);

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
                    || OpnameDetail::where('stok_batch_id', $baris->id)->exists()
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
            'bulan_tahun' => Carbon::create((int) $baris['ed_tahun'], (int) $baris['ed_bulan'], 1)->endOfMonth()->toDateString(),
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

    private function faktor(string $persen): string
    {
        return bcadd('1', bcdiv($persen, '100', 6), 6);
    }
}
