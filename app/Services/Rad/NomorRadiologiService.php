<?php

namespace App\Services\Rad;

use App\Models\Sys\Pengaturan;
use Illuminate\Support\Facades\DB;

class NomorRadiologiService
{
    /**
     * Nomor permintaan radiologi berikutnya (RD-YYYYMMDD-####), reset harian.
     * Penghitung di-lock per baris; aman dipanggil dari dalam transaksi pemanggil.
     */
    public function berikut(): string
    {
        return DB::transaction(function () {
            $tanggal = now()->format('Ymd');

            Pengaturan::firstOrCreate(
                ['kunci' => 'no_permintaan_rad_terakhir'],
                ['nilai' => '0', 'keterangan' => 'Nomor permintaan radiologi terakhir', 'created_at' => now(), 'updated_at' => now()],
            );

            $penghitung = Pengaturan::where('kunci', 'no_permintaan_rad_terakhir')->lockForUpdate()->firstOrFail();
            [$tanggalTerakhir, $nomorTerakhir] = array_pad(explode(':', (string) $penghitung->nilai, 2), 2, '0');
            $nomor = $tanggalTerakhir === $tanggal ? ((int) $nomorTerakhir) + 1 : 1;
            $penghitung->update(['nilai' => "{$tanggal}:{$nomor}"]);

            return sprintf('RD-%s-%04d', $tanggal, $nomor);
        });
    }
}
