<?php

namespace App\Services\Billing;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class LaporanService
{
    public function __construct(
        private SetoranDokterService $setoran,
    ) {}

    /**
     * @return Collection<int, array{shift_id: int, kasir: string, metode: string, dibuka_pada: string, ditutup_pada: ?string, jumlah: string}>
     */
    public function rekapShift(CarbonInterface $dari, CarbonInterface $sampai, ?int $shiftId = null): Collection
    {
        $awal = Carbon::instance($dari)->startOfDay();
        $akhir = Carbon::instance($sampai)->endOfDay();

        return DB::table('bil_pembayaran as p')
            ->join('bil_shift as s', 's.id', '=', 'p.shift_id')
            ->leftJoin('sys_pengguna as u', 'u.id', '=', 'p.kasir_id')
            ->leftJoin('mtr_metode_bayar as m', 'm.id', '=', 'p.metode_bayar_id')
            ->whereBetween('p.dibayar_pada', [$awal, $akhir])
            ->when($shiftId !== null, fn ($query) => $query->where('p.shift_id', $shiftId))
            ->groupBy('p.shift_id', 'u.nama', 'm.nama', 's.dibuka_pada', 's.ditutup_pada')
            ->orderBy('s.dibuka_pada')
            ->orderBy('m.nama')
            ->selectRaw("p.shift_id, COALESCE(u.nama, '-') as kasir, COALESCE(m.nama, '-') as metode, s.dibuka_pada, s.ditutup_pada, SUM(p.jumlah_bayar - p.kembalian) as jumlah")
            ->get()
            ->map(fn (object $baris) => (array) $baris);
    }
}
