<?php

namespace App\Services\Apotek;

use App\Models\Apotek\MutasiStok;
use App\Models\Master\Obat;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class KartuStokService
{
    /**
     * @return array{saldo_awal: string, mutasi: Collection<int, MutasiStok>, total_masuk: string, total_keluar: string, saldo_akhir: string}
     */
    public function kartu(Obat $obat, string $dari, string $sampai): array
    {
        $awal = Carbon::parse($dari)->startOfDay();
        $akhir = Carbon::parse($sampai)->endOfDay();

        $saldoAwalRaw = MutasiStok::where('obat_id', $obat->id)
            ->where('created_at', '<', $awal)
            ->sum('jumlah');

        $saldo = bcadd((string) ($saldoAwalRaw ?: '0'), '0', 3);
        $saldoAwal = $saldo;

        $mutasi = MutasiStok::with(['stokBatch', 'pembuat'])
            ->where('obat_id', $obat->id)
            ->whereBetween('created_at', [$awal, $akhir])
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        $totalMasuk = '0.000';
        $totalKeluar = '0.000';

        foreach ($mutasi as $item) {
            $jumlah = bcadd((string) $item->jumlah, '0', 3);
            $saldo = bcadd($saldo, $jumlah, 3);
            $item->setAttribute('saldo_berjalan', $saldo);

            if (bccomp($jumlah, '0', 3) > 0) {
                $totalMasuk = bcadd($totalMasuk, $jumlah, 3);
            } elseif (bccomp($jumlah, '0', 3) < 0) {
                $totalKeluar = bcadd($totalKeluar, bcsub('0', $jumlah, 3), 3);
            }
        }

        return [
            'saldo_awal' => $saldoAwal,
            'mutasi' => $mutasi,
            'total_masuk' => $totalMasuk,
            'total_keluar' => $totalKeluar,
            'saldo_akhir' => $saldo,
        ];
    }
}
