<?php

namespace App\Console\Commands;

use App\Services\SatuSehat\PemetaanSpesimenService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('lab:petakan-spesimen {--dry-run : hanya tampilkan laporan, tanpa menulis ke database}')]
#[Description('Petakan kode_spesimen SNOMED per panel lab berdasarkan bidang (tabel usulan di docs/superpowers/specs/2026-12-15-snomed-mapping-lab-design.md)')]
class PetakanSpesimen extends Command
{
    public function handle(PemetaanSpesimenService $service): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $laporan = $service->petakan($dryRun);

        $mode = $dryRun ? ' (dry-run, tidak ada data ditulis)' : '';
        $this->info('Pemetaan specimen lab'.$mode.': diperbarui '.$laporan['diperbarui'].', sudah sama '.$laporan['sama']);

        foreach ($laporan['rincian'] as $rincian) {
            $this->line('- '.$rincian['kode'].': '.($rincian['lama'] ?: '-').' -> '.$rincian['baru']);
        }

        if ($laporan['tanpa_peta'] !== []) {
            $this->warn('Panel tanpa peta (tidak diubah): '.implode(', ', $laporan['tanpa_peta']));
        }
        if ($laporan['konsep_hilang'] !== []) {
            $this->warn('Konsep SNOMED hilang dari database: '.implode(', ', $laporan['konsep_hilang']));
        }

        return self::SUCCESS;
    }
}
