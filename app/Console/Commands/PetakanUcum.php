<?php

namespace App\Console\Commands;

use App\Services\Master\PemetaanUcumService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('lab:petakan-ucum {--dry-run : hanya tampilkan laporan, tanpa menulis ke database}')]
#[Description('Petakan satuan_ucum parameter numerik dari usulan di docs/satusehat-usulan-ucum.md')]
class PetakanUcum extends Command
{
    public function handle(PemetaanUcumService $service): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $laporan = $service->petakan($dryRun);

        $mode = $dryRun ? ' (dry-run, tidak ada data ditulis)' : '';
        $this->info('Pemetaan UCUM lab'.$mode.': diperbarui '.$laporan['diperbarui'].', sudah sama '.$laporan['sama']);

        foreach ($laporan['rincian'] as $rincian) {
            $baris = '- '.$rincian['nama'].': '.($rincian['satuan_lama'] ?: '-').' -> '.$rincian['ucum'];
            if (($rincian['satuan_baru'] ?? null) !== null && $rincian['satuan_baru'] !== $rincian['satuan_lama']) {
                $baris .= ' (satuan tampil -> '.$rincian['satuan_baru'].')';
            }
            $this->line($baris);
        }

        if ($laporan['dilewati'] !== []) {
            $this->warn('Parameter dilewati (belum ada UCUM): '.implode(', ', $laporan['dilewati']));
        }

        return self::SUCCESS;
    }
}
