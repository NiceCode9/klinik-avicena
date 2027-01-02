<?php

namespace App\Services\Apotek;

use App\Models\Apotek\MutasiStok;
use App\Models\Apotek\PenerimaanDetail;
use App\Models\Apotek\StokBatch;
use App\Models\Master\Obat;
use App\Models\Sys\Pengaturan;
use App\Models\User;
use App\Services\Apotek\Exceptions\StokTidakCukupException;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Satu-satunya tempat perubahan apt_stok_batch.jumlah_sisa (business-rules §8.1).
 */
class StokService
{
    private const JENIS_KELUAR = ['resep', 'racikan', 'penjualan_umum', 'retur_supplier', 'batal_penerimaan'];

    private const JENIS_KEMBALI = ['retur_pasien', 'retur_supplier'];

    public function tambahBatch(PenerimaanDetail $detail, ?User $oleh = null): StokBatch
    {
        $jumlah = $this->angka($detail->jumlah);

        if (bccomp($jumlah, '0', 3) <= 0) {
            throw new InvalidArgumentException('Jumlah batch harus lebih dari nol.');
        }

        return DB::transaction(function () use ($detail, $oleh, $jumlah) {
            $batch = StokBatch::create([
                'obat_id' => $detail->obat_id,
                'penerimaan_detail_id' => $detail->id,
                'nomor_bets' => $detail->nomor_bets,
                'tanggal_kedaluwarsa' => $detail->tanggal_kedaluwarsa,
                'harga_beli' => $detail->harga_beli,
                'jumlah_masuk' => $jumlah,
                'jumlah_sisa' => $jumlah,
            ]);

            $this->catat($batch, 'penerimaan', $jumlah, $jumlah, $detail, $oleh);

            return $batch;
        });
    }

    /**
     * Batch stok awal migrasi dari sistem lama, tanpa penerimaan.
     * Mutasi tercatat sebagai stok_awal agar asal batch bisa diaudit.
     */
    public function batchAwal(
        Obat $obat,
        string $nomorBatch,
        CarbonInterface $kedaluwarsa,
        string $qty,
        string $hargaBeli,
        ?User $oleh = null,
    ): StokBatch {
        $jumlah = $this->angka($qty);

        if (bccomp($jumlah, '0', 3) <= 0) {
            throw new InvalidArgumentException('Jumlah batch harus lebih dari nol.');
        }

        if (bccomp($this->angka($hargaBeli), '0', 3) < 0) {
            throw new InvalidArgumentException('Harga beli tidak boleh negatif.');
        }

        if ($kedaluwarsa->toDateString() < today()->toDateString()) {
            throw new InvalidArgumentException('Tanggal kedaluwarsa sudah lampau.');
        }

        return DB::transaction(function () use ($obat, $nomorBatch, $kedaluwarsa, $jumlah, $hargaBeli, $oleh) {
            $batch = StokBatch::create([
                'obat_id' => $obat->id,
                'penerimaan_detail_id' => null,
                'nomor_bets' => $nomorBatch,
                'tanggal_kedaluwarsa' => $kedaluwarsa->toDateString(),
                'harga_beli' => $hargaBeli,
                'jumlah_masuk' => $jumlah,
                'jumlah_sisa' => $jumlah,
            ]);

            $this->catat($batch, 'stok_awal', $jumlah, $jumlah, $batch, $oleh);

            return $batch;
        });
    }

    /**
     * @return array<int, string> batch_id => jumlah terpakai
     */
    public function kurangi(
        Obat $obat,
        string $jumlah,
        string $jenisMutasi,
        Model $sumber,
        ?User $oleh = null,
        ?StokBatch $batchTertentu = null,
    ): array {
        $jumlah = $this->angka($jumlah);
        $this->pastikanJenis($jenisMutasi, self::JENIS_KELUAR);

        if (bccomp($jumlah, '0', 3) <= 0) {
            throw new InvalidArgumentException('Jumlah pengeluaran harus lebih dari nol.');
        }

        if ($batchTertentu !== null && (int) $batchTertentu->obat_id !== (int) $obat->id) {
            throw new InvalidArgumentException('Batch yang dipilih bukan milik obat ini.');
        }

        return DB::transaction(function () use ($obat, $jumlah, $jenisMutasi, $sumber, $oleh, $batchTertentu) {
            // Retur supplier menunjuk batch tertentu dan boleh memakai batch kedaluwarsa (5.7).
            $daftar = $batchTertentu !== null
                ? StokBatch::whereKey($batchTertentu->id)->lockForUpdate()->get()
                : StokBatch::where('obat_id', $obat->id)
                    ->where('jumlah_sisa', '>', 0)
                    ->whereDate('tanggal_kedaluwarsa', '>=', today())
                    ->orderBy('tanggal_kedaluwarsa')
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

            $tersedia = '0';

            foreach ($daftar as $baris) {
                $tersedia = bcadd($tersedia, (string) $baris->jumlah_sisa, 3);
            }

            if (bccomp($tersedia, $jumlah, 3) < 0) {
                throw new StokTidakCukupException(
                    "Stok {$obat->nama} tidak mencukupi: diminta {$jumlah}, tersedia {$tersedia}."
                );
            }

            $sisa = $jumlah;
            $dipakai = [];

            foreach ($daftar as $baris) {
                if (bccomp($sisa, '0', 3) <= 0) {
                    break;
                }

                $saldo = (string) $baris->jumlah_sisa;
                $ambil = bccomp($sisa, $saldo, 3) < 0 ? $sisa : $saldo;
                $saldoBaru = bcsub($saldo, $ambil, 3);

                $baris->update(['jumlah_sisa' => $saldoBaru]);
                $this->catat($baris, $jenisMutasi, bcsub('0', $ambil, 3), $saldoBaru, $sumber, $oleh);

                $dipakai[$baris->id] = $ambil;
                $sisa = bcsub($sisa, $ambil, 3);
            }

            return $dipakai;
        });
    }

    public function kembalikan(
        StokBatch $batch,
        string $jumlah,
        string $jenisMutasi,
        Model $sumber,
        ?User $oleh = null,
    ): MutasiStok {
        $jumlah = $this->angka($jumlah);
        $this->pastikanJenis($jenisMutasi, self::JENIS_KEMBALI);

        if (bccomp($jumlah, '0', 3) <= 0) {
            throw new InvalidArgumentException('Jumlah pengembalian harus lebih dari nol.');
        }

        return DB::transaction(function () use ($batch, $jumlah, $jenisMutasi, $sumber, $oleh) {
            $terkunci = StokBatch::whereKey($batch->id)->lockForUpdate()->firstOrFail();
            $saldoBaru = bcadd((string) $terkunci->jumlah_sisa, $jumlah, 3);

            $terkunci->update(['jumlah_sisa' => $saldoBaru]);

            return $this->catat($terkunci, $jenisMutasi, $jumlah, $saldoBaru, $sumber, $oleh);
        });
    }

    public function sesuaikan(
        StokBatch $batch,
        string $stokFisik,
        Model $sumber,
        ?User $oleh = null,
    ): ?MutasiStok {
        $stokFisik = $this->angka($stokFisik);

        if (bccomp($stokFisik, '0', 3) < 0) {
            throw new InvalidArgumentException('Stok fisik tidak boleh negatif.');
        }

        return DB::transaction(function () use ($batch, $stokFisik, $sumber, $oleh) {
            $terkunci = StokBatch::whereKey($batch->id)->lockForUpdate()->firstOrFail();
            $selisih = bcsub($stokFisik, (string) $terkunci->jumlah_sisa, 3);

            if (bccomp($selisih, '0', 3) === 0) {
                return null;
            }

            $terkunci->update(['jumlah_sisa' => $stokFisik]);

            return $this->catat(
                $terkunci,
                bccomp($selisih, '0', 3) > 0 ? 'opname_plus' : 'opname_minus',
                $selisih,
                $stokFisik,
                $sumber,
                $oleh,
            );
        });
    }

    /** Total stok dari batch yang belum kedaluwarsa. */
    public function saldo(Obat $obat): string
    {
        $total = StokBatch::where('obat_id', $obat->id)
            ->whereDate('tanggal_kedaluwarsa', '>=', today())
            ->sum('jumlah_sisa');

        return $this->angka((string) $total);
    }

    /**
     * Daftar obat dengan kolom stok_tersedia dan kedaluwarsa_terdekat dari batch belum kedaluwarsa.
     *
     * @return Builder<Obat>
     */
    public function queryDaftarStok(): Builder
    {
        $stok = StokBatch::query()
            ->selectRaw('obat_id, SUM(jumlah_sisa) as stok_tersedia, MIN(tanggal_kedaluwarsa) as kedaluwarsa_terdekat')
            ->where('jumlah_sisa', '>', 0)
            ->whereDate('tanggal_kedaluwarsa', '>=', today())
            ->groupBy('obat_id');

        return Obat::query()
            ->leftJoinSub($stok, 'stok', 'stok.obat_id', '=', 'mtr_obat.id')
            ->select('mtr_obat.*')
            ->selectRaw('COALESCE(stok.stok_tersedia, 0) as stok_tersedia, stok.kedaluwarsa_terdekat');
    }

    public function batasPeringatanKedaluwarsaHari(): int
    {
        $nilai = Pengaturan::where('kunci', 'batas_peringatan_kedaluwarsa_hari')->value('nilai');

        return $nilai === null ? 90 : (int) $nilai;
    }

    /**
     * @return array{menipis: int, kedaluwarsa: int, batas_hari: int}
     */
    public function ringkasanPeringatan(?int $batasHari = null): array
    {
        $batasHari ??= $this->batasPeringatanKedaluwarsaHari();

        $menipis = $this->queryDaftarStok()
            ->whereRaw('COALESCE(stok.stok_tersedia, 0) < mtr_obat.stok_minimum')
            ->count();

        $kedaluwarsa = StokBatch::query()
            ->where('jumlah_sisa', '>', 0)
            ->whereDate('tanggal_kedaluwarsa', '>=', today())
            ->whereDate('tanggal_kedaluwarsa', '<=', today()->addDays($batasHari))
            ->count();

        return ['menipis' => $menipis, 'kedaluwarsa' => $kedaluwarsa, 'batas_hari' => $batasHari];
    }

    private function catat(
        StokBatch $batch,
        string $jenisMutasi,
        string $jumlah,
        string $saldoSetelah,
        Model $sumber,
        ?User $oleh,
    ): MutasiStok {
        return MutasiStok::create([
            'stok_batch_id' => $batch->id,
            'obat_id' => $batch->obat_id,
            'jenis_mutasi' => $jenisMutasi,
            'jumlah' => $jumlah,
            'saldo_setelah' => $saldoSetelah,
            'referensi_tipe' => $sumber->getTable(),
            'referensi_id' => $sumber->getKey(),
            'dibuat_oleh' => $oleh?->id,
        ]);
    }

    /** @param  array<int, string>  $diizinkan */
    private function pastikanJenis(string $jenisMutasi, array $diizinkan): void
    {
        if (! in_array($jenisMutasi, $diizinkan, true)) {
            throw new InvalidArgumentException("Jenis mutasi {$jenisMutasi} tidak dapat dipakai di method ini.");
        }
    }

    private function angka(string $nilai): string
    {
        // shortcut: kuantitas obat 3 desimal mengikuti DECIMAL(12,3) (D57); uang tetap 2 desimal di service pemanggil.
        return bcadd($nilai, '0', 3);
    }
}
