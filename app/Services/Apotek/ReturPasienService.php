<?php

namespace App\Services\Apotek;

use App\Events\ReturPasienDisetujui;
use App\Models\Apotek\PengeluaranResep;
use App\Models\Apotek\PenjualanUmum;
use App\Models\Apotek\PenjualanUmumDetail;
use App\Models\Apotek\ReturPasien;
use App\Models\Apotek\ReturPasienDetail;
use App\Models\Apotek\StokBatch;
use App\Models\Billing\Tagihan;
use App\Models\Erm\Resep;
use App\Models\Master\Obat;
use App\Models\Master\Pasien;
use App\Models\Sys\LogAktivitas;
use App\Models\Sys\Pengaturan;
use App\Models\User;
use App\Services\Billing\TagihanService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ReturPasienService
{
    public function __construct(
        private StokService $stok,
        private TagihanService $tagihan,
    ) {}

    /**
     * @param  array{pasien_id: int, sumber_tipe: string, sumber_id: int, alasan: string, tanggal: string, obat_utuh: bool, detail: array<int, array{stok_batch_id: int, jumlah: string}>}  $data
     */
    public function simpan(array $data, User $oleh): ReturPasien
    {
        return DB::transaction(function () use ($data, $oleh) {
            $this->pastikanDiizinkan();

            if (empty($data['obat_utuh'])) {
                throw new InvalidArgumentException('Retur hanya untuk obat yang belum dibuka atau tidak rusak.');
            }

            $pasien = Pasien::findOrFail($data['pasien_id']);
            $hasil = $this->sumber($pasien, (string) $data['sumber_tipe'], (int) $data['sumber_id']);
            $sumber = $hasil['sumber'];
            $barisSumber = $hasil['baris']->keyBy('stok_batch_id');

            $this->pastikanTagihanBelumLunas($sumber);

            $detail = collect($data['detail'] ?? [])
                ->filter(fn ($item) => isset($item['jumlah'])
                    && $item['jumlah'] !== ''
                    && bccomp((string) $item['jumlah'], '0', 2) > 0)
                ->values();

            if ($detail->isEmpty()) {
                throw new InvalidArgumentException('Pilih minimal satu batch dengan jumlah lebih dari nol.');
            }

            if ($detail->pluck('stok_batch_id')->duplicates()->isNotEmpty()) {
                throw new InvalidArgumentException('Batch yang sama tidak boleh muncul lebih dari sekali dalam satu retur.');
            }

            foreach ($detail as $item) {
                $baris = $barisSumber->get((int) $item['stok_batch_id']);

                if ($baris === null) {
                    throw new InvalidArgumentException('Batch bukan bagian dari sumber retur.');
                }

                if (bccomp((string) $item['jumlah'], (string) $baris['tersedia'], 2) > 0) {
                    throw new InvalidArgumentException("Jumlah retur {$baris['obat']->nama} melebihi jumlah yang dapat diretur.");
                }
            }

            $retur = ReturPasien::create([
                'no_retur' => $this->nomorRetur(),
                'pasien_id' => $pasien->id,
                'resep_id' => $sumber instanceof Resep ? $sumber->id : null,
                'penjualan_id' => $sumber instanceof PenjualanUmum ? $sumber->id : null,
                'alasan' => $data['alasan'],
                'tanggal' => $data['tanggal'],
                'total_pengembalian' => '0',
                'disetujui_oleh' => null,
            ]);

            $total = '0';

            foreach ($detail as $item) {
                $baris = $barisSumber->get((int) $item['stok_batch_id']);
                $nilai = number_format(round((float) bcmul((string) $item['jumlah'], (string) $baris['harga_satuan'], 6), 2), 2, '.', '');

                ReturPasienDetail::create([
                    'retur_id' => $retur->id,
                    'obat_id' => $baris['obat']->id,
                    'stok_batch_id' => $baris['batch']->id,
                    'jumlah' => (string) $item['jumlah'],
                    'nilai_kembali' => $nilai,
                ]);

                $total = bcadd($total, $nilai, 2);
            }

            $retur->update(['total_pengembalian' => $total]);

            LogAktivitas::catat($oleh, 'tambah_retur_pasien', 'apt_retur_pasien', $retur->id, [
                'no_retur' => $retur->no_retur,
                'total_pengembalian' => $total,
                'obat_utuh' => true,
            ]);

            return $retur->refresh();
        });
    }

    public function setujui(ReturPasien $retur, User $oleh): ReturPasien
    {
        return DB::transaction(function () use ($retur, $oleh) {
            $terkunci = ReturPasien::whereKey($retur->id)->lockForUpdate()->firstOrFail();

            if ($terkunci->disetujui_oleh !== null) {
                throw new InvalidArgumentException('Retur pasien sudah disetujui.');
            }

            $this->pastikanDiizinkan();

            if ($terkunci->resep_id !== null) {
                $sumber = Resep::with('pemeriksaan.kunjungan')
                    ->whereKey($terkunci->resep_id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($sumber->status !== 'diserahkan') {
                    throw new InvalidArgumentException('Resep sumber tidak lagi berstatus diserahkan.');
                }
            } elseif ($terkunci->penjualan_id !== null) {
                $sumber = PenjualanUmum::whereKey($terkunci->penjualan_id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if (! in_array($sumber->status, ['menunggu_bayar', 'lunas'], true)) {
                    throw new InvalidArgumentException('Penjualan sumber tidak dapat diretur.');
                }
            } else {
                throw new InvalidArgumentException('Sumber retur tidak ditemukan.');
            }

            $this->pastikanTagihanBelumLunas($sumber);

            $barisSumber = $this->barisSumber($sumber, true)->keyBy('stok_batch_id');
            $detail = $terkunci->returPasienDetail()->get();

            if ($detail->isEmpty()) {
                throw new InvalidArgumentException('Retur tidak memiliki rincian batch.');
            }

            foreach ($detail as $baris) {
                $sumberBaris = $barisSumber->get((int) $baris->stok_batch_id);

                if ($sumberBaris === null) {
                    throw new InvalidArgumentException('Batch bukan bagian dari sumber retur.');
                }

                if (bccomp((string) $baris->jumlah, (string) $sumberBaris['tersedia'], 2) > 0) {
                    throw new InvalidArgumentException("Jumlah retur {$sumberBaris['obat']->nama} melebihi jumlah yang dapat diretur.");
                }
            }

            foreach ($detail as $baris) {
                $sumberBaris = $barisSumber->get((int) $baris->stok_batch_id);

                $this->stok->kembalikan(
                    $sumberBaris['batch'],
                    (string) $baris->jumlah,
                    'retur_pasien',
                    $terkunci,
                    $oleh,
                );
            }

            $terkunci->update(['disetujui_oleh' => $oleh->id]);
            $this->sesuaikanTagihan($terkunci->refresh());

            LogAktivitas::catat($oleh, 'setujui_retur_pasien', 'apt_retur_pasien', $terkunci->id, [
                'no_retur' => $terkunci->no_retur,
                'obat_utuh' => true,
            ]);

            ReturPasienDisetujui::dispatch($terkunci->refresh());

            return $terkunci->refresh();
        });
    }

    public function sesuaikanTagihan(ReturPasien $retur): void
    {
        DB::transaction(function () use ($retur) {
            $terkunci = ReturPasien::whereKey($retur->id)->lockForUpdate()->firstOrFail();

            if ($terkunci->disetujui_oleh === null) {
                throw new InvalidArgumentException('Retur pasien belum disetujui.');
            }

            $sumber = $this->sumberRetur($terkunci);
            $this->pastikanTagihanBelumLunas($sumber);
            $tagihan = $this->tagihanSumber($sumber);

            if ($tagihan === null) {
                return;
            }

            foreach ($terkunci->returPasienDetail()->with('obat')->get() as $baris) {
                $this->tagihan->tambahDetail($tagihan, [
                    'komponen' => 'obat',
                    'referensi_tipe' => 'apt_retur_pasien_detail',
                    'referensi_id' => $baris->id,
                    'deskripsi' => 'Retur '.($baris->obat?->nama ?? 'obat'),
                    'jumlah' => '1',
                    'harga_satuan' => bcsub('0', (string) $baris->nilai_kembali, 2),
                ]);
            }

            $tagihan->refresh();

            if (bccomp((string) $tagihan->total, '0', 2) < 0) {
                throw new InvalidArgumentException('Nilai retur melebihi sisa tagihan setelah diskon. Kurangi jumlah retur atau sesuaikan diskon.');
            }
        });
    }

    private function sumberRetur(ReturPasien $retur): Resep|PenjualanUmum
    {
        if ($retur->resep_id !== null) {
            return Resep::with('pemeriksaan.kunjungan')
                ->whereKey($retur->resep_id)
                ->lockForUpdate()
                ->firstOrFail();
        }

        if ($retur->penjualan_id !== null) {
            return PenjualanUmum::whereKey($retur->penjualan_id)
                ->lockForUpdate()
                ->firstOrFail();
        }

        throw new InvalidArgumentException('Sumber retur tidak ditemukan.');
    }

    private function tagihanSumber(Resep|PenjualanUmum $sumber): ?Tagihan
    {
        return $sumber instanceof Resep
            ? Tagihan::where('kunjungan_id', $sumber->pemeriksaan->kunjungan_id)->where('jenis', 'farmasi')->first()
            : Tagihan::where('penjualan_umum_id', $sumber->id)->where('jenis', 'farmasi')->first();
    }

    /**
     * @return array{sumber: Resep|PenjualanUmum, baris: Collection<int, array{stok_batch_id: int, obat: Obat, batch: StokBatch, jumlah_sumber: string, sudah_retur: string, tersedia: string, harga_satuan: string}>}
     */
    public function sumber(Pasien $pasien, string $tipe, int $id): array
    {
        if ($tipe === 'resep') {
            $sumber = Resep::with('pemeriksaan.kunjungan')
                ->whereKey($id)
                ->where('status', 'diserahkan')
                ->whereHas('pemeriksaan.kunjungan', fn ($query) => $query->where('pasien_id', $pasien->id))
                ->first();

            if ($sumber === null) {
                throw new InvalidArgumentException('Resep tidak ditemukan untuk pasien ini atau belum diserahkan.');
            }
        } elseif ($tipe === 'penjualan') {
            $sumber = PenjualanUmum::whereKey($id)
                ->where('pasien_id', $pasien->id)
                ->whereIn('status', ['menunggu_bayar', 'lunas'])
                ->first();

            if ($sumber === null) {
                throw new InvalidArgumentException('Penjualan tidak ditemukan untuk pasien ini.');
            }
        } else {
            throw new InvalidArgumentException('Jenis sumber retur tidak dikenal.');
        }

        return ['sumber' => $sumber, 'baris' => $this->barisSumber($sumber)];
    }

    /**
     * @return Collection<int, array{stok_batch_id: int, obat: Obat, batch: StokBatch, jumlah_sumber: string, sudah_retur: string, tersedia: string, harga_satuan: string}>
     */
    private function barisSumber(Resep|PenjualanUmum $sumber, bool $locking = false): Collection
    {
        $grup = $sumber instanceof Resep
            ? PengeluaranResep::whereHas('resepItem', fn ($query) => $query->where('resep_id', $sumber->id))
                ->with(['obat' => fn ($query) => $query->withTrashed(), 'stokBatch'])
                ->get()
                ->groupBy('stok_batch_id')
            : PenjualanUmumDetail::where('penjualan_id', $sumber->id)
                ->with(['obat' => fn ($query) => $query->withTrashed(), 'stokBatch'])
                ->get()
                ->groupBy('stok_batch_id');

        $idBatch = $grup->keys();

        $sudahReturPerBatch = $this->sudahReturPerBatch($sumber, $idBatch, $locking);

        return $grup->map(function (Collection $baris) use ($sumber, $sudahReturPerBatch) {
            $pertama = $baris->first();
            $jumlahSumber = '0';
            $nilaiSumber = '0';

            foreach ($baris as $item) {
                $jumlahSumber = bcadd($jumlahSumber, (string) $item->jumlah, 2);
                $harga = $sumber instanceof Resep ? (string) $item->harga_jual_satuan : (string) $item->harga_satuan;
                $nilaiSumber = bcadd($nilaiSumber, bcmul((string) $item->jumlah, $harga, 6), 6);
            }

            $hargaSatuan = bccomp($jumlahSumber, '0', 2) > 0
                ? number_format(round((float) bcdiv($nilaiSumber, $jumlahSumber, 6), 2), 2, '.', '')
                : '0.00';

            $sudahRetur = bcadd((string) ($sudahReturPerBatch->get($pertama->stok_batch_id) ?? '0'), '0', 2);

            $tersedia = bcsub($jumlahSumber, $sudahRetur, 2);

            if (bccomp($tersedia, '0', 2) < 0) {
                $tersedia = '0.00';
            }

            return [
                'stok_batch_id' => (int) $pertama->stok_batch_id,
                'obat' => $pertama->obat,
                'batch' => $pertama->stokBatch,
                'jumlah_sumber' => $jumlahSumber,
                'sudah_retur' => $sudahRetur,
                'tersedia' => $tersedia,
                'harga_satuan' => $hargaSatuan,
            ];
        })->values();
    }

    /**
     * @param  Collection<int, int|string>  $idBatch
     * @return Collection<int|string, int|float|string>
     */
    private function sudahReturPerBatch(Resep|PenjualanUmum $sumber, Collection $idBatch, bool $locking): Collection
    {
        if (! $locking) {
            return ReturPasienDetail::query()
                ->whereIn('stok_batch_id', $idBatch)
                ->whereHas('retur', function ($query) use ($sumber) {
                    $query->whereNotNull('disetujui_oleh');

                    if ($sumber instanceof Resep) {
                        $query->where('resep_id', $sumber->id);
                    } else {
                        $query->where('penjualan_id', $sumber->id);
                    }
                })
                ->groupBy('stok_batch_id')
                ->selectRaw('stok_batch_id, SUM(jumlah) as total')
                ->pluck('total', 'stok_batch_id');
        }

        $headerIds = ReturPasien::query()
            ->whereNotNull('disetujui_oleh')
            ->when(
                $sumber instanceof Resep,
                fn ($query) => $query->where('resep_id', $sumber->id),
                fn ($query) => $query->where('penjualan_id', $sumber->id),
            )
            ->lockForUpdate()
            ->pluck('id');

        if ($headerIds->isEmpty()) {
            return collect();
        }

        return ReturPasienDetail::query()
            ->whereIn('retur_id', $headerIds)
            ->whereIn('stok_batch_id', $idBatch)
            ->lockForUpdate()
            ->get(['stok_batch_id', 'jumlah'])
            ->groupBy('stok_batch_id')
            ->map(fn (Collection $baris) => $baris->sum('jumlah'));
    }

    private function pastikanDiizinkan(): void
    {
        if (Pengaturan::where('kunci', 'retur_pasien_diizinkan')->value('nilai') !== '1') {
            throw new InvalidArgumentException('Retur obat dari pasien tidak diizinkan.');
        }
    }

    private function pastikanTagihanBelumLunas(Resep|PenjualanUmum $sumber): void
    {
        $tagihan = $this->tagihanSumber($sumber);

        if ($tagihan === null) {
            return;
        }

        if ($tagihan->status === 'batal') {
            throw new InvalidArgumentException('Tagihan sumber sudah dibatalkan. Retur pasien tidak diizinkan.');
        }

        if ($tagihan->status === 'lunas' || $tagihan->pembayaran()->exists()) {
            throw new InvalidArgumentException('Tagihan sumber sudah lunas. Retur pasien tidak diizinkan (Q4).');
        }
    }

    private function nomorRetur(): string
    {
        $sekarang = now();
        $tanggal = $sekarang->format('Ymd');

        Pengaturan::insertOrIgnore([
            'kunci' => 'no_retur_pasien_terakhir',
            'nilai' => '0',
            'keterangan' => 'Nomor retur pasien terakhir (otomatis)',
            'created_at' => $sekarang,
            'updated_at' => $sekarang,
        ]);

        $penghitung = Pengaturan::where('kunci', 'no_retur_pasien_terakhir')
            ->lockForUpdate()
            ->firstOrFail();

        [$tanggalTerakhir, $nomorTerakhir] = array_pad(
            explode(':', (string) $penghitung->nilai, 2),
            2,
            '0',
        );

        $nomor = $tanggalTerakhir === $tanggal ? ((int) $nomorTerakhir) + 1 : 1;

        $penghitung->update(['nilai' => "{$tanggal}:{$nomor}"]);

        return sprintf('RP-%s-%04d', $tanggal, $nomor);
    }
}
