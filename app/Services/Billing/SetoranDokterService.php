<?php

namespace App\Services\Billing;

use App\Models\Billing\SetoranDokter;
use App\Models\Billing\Shift;
use App\Models\Master\Dokter;
use App\Models\Sys\LogAktivitas;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class SetoranDokterService
{
    /**
     * @return Collection<int, array{dokter_id: int, nama: string, jumlah: string, tunai: string, transfer: string}>
     */
    public function rekap(Shift $shift): Collection
    {
        return $this->agregat($shift->id, null, null)
            ->map(fn (array $baris) => [
                'dokter_id' => $baris['dokter_id'],
                'nama' => $baris['nama'],
                'jumlah' => $baris['jumlah'],
                'tunai' => $baris['tunai'],
                'transfer' => $baris['transfer'],
            ])
            ->values();
    }

    /**
     * @return Collection<int, array{shift_id: int, dibuka: string, kasir: string, dokter_id: int, nama: string, jumlah: string, tunai: string, transfer: string}>
     */
    public function laporan(CarbonInterface $dari, CarbonInterface $sampai, ?int $shiftId = null): Collection
    {
        return $this->agregat($shiftId, $dari, $sampai);
    }

    public function catat(
        Shift $shift,
        Dokter $dokter,
        User $oleh,
        string $metode,
        ?string $noReferensi = null,
    ): SetoranDokter {
        return DB::transaction(function () use ($shift, $dokter, $oleh, $metode, $noReferensi) {
            $terkunci = Shift::whereKey($shift->id)->lockForUpdate()->firstOrFail();

            if (SetoranDokter::where('shift_id', $terkunci->id)->where('dokter_id', $dokter->id)->exists()) {
                throw new InvalidArgumentException('Setoran dokter untuk shift ini sudah dicatat.');
            }

            $rekap = $this->rekap($terkunci)->firstWhere('dokter_id', $dokter->id);

            if ($rekap === null || bccomp($rekap['jumlah'], '0', 2) <= 0) {
                throw new InvalidArgumentException('Tidak ada konsultasi dokter pada shift ini.');
            }

            if (! in_array($metode, ['tunai', 'transfer'], true)) {
                throw new InvalidArgumentException('Metode setoran tidak valid.');
            }

            $noReferensi = trim((string) $noReferensi);

            if ($metode === 'transfer' && $noReferensi === '') {
                throw new InvalidArgumentException('Referensi setoran transfer wajib diisi.');
            }

            $setoran = SetoranDokter::create([
                'shift_id' => $terkunci->id,
                'dokter_id' => $dokter->id,
                'metode' => $metode,
                'no_referensi' => $noReferensi === '' ? null : $noReferensi,
                'jumlah' => $rekap['jumlah'],
                'jumlah_tunai' => $rekap['tunai'],
                'jumlah_transfer' => $rekap['transfer'],
                'diserahkan_oleh' => $oleh->id,
            ]);

            LogAktivitas::catat($oleh, 'catat_setoran_dokter', 'bil_setoran_dokter', $setoran->id, [
                'shift_id' => $terkunci->id,
                'dokter_id' => $dokter->id,
                'jumlah' => $rekap['jumlah'],
            ]);

            return $setoran->refresh();
        }, 3);
    }

    /**
     * Konsultasi tagihan farmasi lunas, dihitung per dokter dan shift tempat pelunasannya terjadi.
     * Porsi tunai/transfer mengikuti pembayaran tagihan itu pada shift tersebut.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function agregat(?int $shiftId, ?CarbonInterface $dari, ?CarbonInterface $sampai): Collection
    {
        $filter = ['1 = 1'];
        $bindings = [];

        if ($shiftId !== null) {
            $filter[] = 'pl.shift_id = ?';
            $bindings[] = $shiftId;
        }

        if ($dari !== null && $sampai !== null) {
            $filter[] = 'pl.dibayar_pada BETWEEN ? AND ?';
            $bindings[] = Carbon::instance($dari)->startOfDay();
            $bindings[] = Carbon::instance($sampai)->endOfDay();
        }

        $baris = DB::select(
            "WITH kumulatif AS (
                SELECT p.id, p.tagihan_id, p.shift_id, p.metode_bayar_id, p.dibayar_pada, p.jumlah_bayar, p.kembalian,
                       SUM(p.jumlah_bayar) OVER (PARTITION BY p.tagihan_id ORDER BY p.dibayar_pada, p.id) AS kum
                FROM bil_pembayaran p
            ),
            pelunasan AS (
                SELECT tagihan_id, shift_id, metode_bayar_id, dibayar_pada
                FROM (
                    SELECT k.tagihan_id, k.shift_id, k.metode_bayar_id, k.dibayar_pada,
                           ROW_NUMBER() OVER (PARTITION BY k.tagihan_id ORDER BY k.dibayar_pada, k.id) AS rn
                    FROM kumulatif k
                    JOIN bil_tagihan t ON t.id = k.tagihan_id
                    WHERE t.jenis = 'farmasi' AND t.status = 'lunas' AND k.kum >= t.total
                ) x
                WHERE x.rn = 1
            ),
            konsultasi AS (
                SELECT d.tagihan_id, SUM(d.subtotal) AS jumlah, MIN(pm.dokter_id) AS dokter_id
                FROM bil_tagihan_detail d
                JOIN erm_pemeriksaan pm ON pm.id = d.referensi_id
                WHERE d.komponen = 'konsultasi' AND d.referensi_tipe = 'erm_pemeriksaan'
                GROUP BY d.tagihan_id
            ),
            bagian AS (
                SELECT k.tagihan_id, k.shift_id,
                       SUM(CASE WHEN m.nama LIKE '%transfer%' THEN 0 ELSE k.jumlah_bayar - k.kembalian END) AS tunai,
                       SUM(CASE WHEN m.nama LIKE '%transfer%' THEN k.jumlah_bayar - k.kembalian ELSE 0 END) AS transfer
                FROM kumulatif k
                LEFT JOIN mtr_metode_bayar m ON m.id = k.metode_bayar_id AND m.deleted_at IS NULL
                GROUP BY k.tagihan_id, k.shift_id
            ),
            per_tagihan AS (
                SELECT pl.shift_id, ks.jumlah, ks.dokter_id,
                       CASE
                           WHEN b.tunai + b.transfer > 0 THEN ROUND(ks.jumlah * b.tunai / (b.tunai + b.transfer), 2)
                           WHEN pmm.nama LIKE '%transfer%' THEN 0
                           ELSE ks.jumlah
                       END AS tunai
                FROM pelunasan pl
                JOIN bagian b ON b.tagihan_id = pl.tagihan_id AND b.shift_id = pl.shift_id
                JOIN konsultasi ks ON ks.tagihan_id = pl.tagihan_id
                LEFT JOIN mtr_metode_bayar pmm ON pmm.id = pl.metode_bayar_id AND pmm.deleted_at IS NULL
                WHERE ".implode(' AND ', $filter)."
            )
            SELECT pt.shift_id, s.dibuka_pada, COALESCE(su.nama, '-') AS kasir,
                   dk.id AS dokter_id, dk.nama,
                   SUM(pt.jumlah) AS jumlah, SUM(pt.tunai) AS tunai, SUM(pt.jumlah - pt.tunai) AS transfer
            FROM per_tagihan pt
            JOIN mtr_dokter dk ON dk.id = pt.dokter_id AND dk.deleted_at IS NULL
            JOIN bil_shift s ON s.id = pt.shift_id
            LEFT JOIN sys_pengguna su ON su.id = s.pengguna_id
            GROUP BY pt.shift_id, s.dibuka_pada, su.nama, dk.id, dk.nama
            ORDER BY s.dibuka_pada, dk.nama",
            $bindings,
        );

        return collect($baris)->map(fn (object $baris) => [
            'shift_id' => (int) $baris->shift_id,
            'dibuka' => Carbon::parse($baris->dibuka_pada)->format('d-m-Y H:i'),
            'kasir' => $baris->kasir,
            'dokter_id' => (int) $baris->dokter_id,
            'nama' => $baris->nama,
            'jumlah' => bcadd((string) $baris->jumlah, '0', 2),
            'tunai' => bcadd((string) $baris->tunai, '0', 2),
            'transfer' => bcadd((string) $baris->transfer, '0', 2),
        ]);
    }
}
