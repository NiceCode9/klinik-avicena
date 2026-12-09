<?php

namespace App\Console\Commands;

use App\Models\Master\Dokter;
use App\Services\NikHasher;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('dokter:hash-ulang-nik')]
#[Description('Hitung ulang nik_hash dokter dengan NIK_HMAC_KEY saat ini')]
class HashUlangNikDokter extends Command
{
    public function handle(): int
    {
        $jumlah = 0;

        DB::transaction(function () use (&$jumlah) {
            Dokter::withTrashed()
                ->whereNotNull('nik')
                ->chunkById(100, function ($daftar) use (&$jumlah) {
                    foreach ($daftar as $dokter) {
                        $hash = NikHasher::hash($dokter->nik);

                        if ($hash === $dokter->nik_hash) {
                            continue;
                        }

                        $dokter->forceFill(['nik_hash' => $hash])->saveQuietly();
                        $jumlah++;
                    }
                });
        });

        $this->info("nik_hash diperbarui: {$jumlah} baris.");

        return self::SUCCESS;
    }
}
