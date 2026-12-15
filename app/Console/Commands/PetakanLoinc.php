<?php

namespace App\Console\Commands;

use App\Services\SatuSehat\PemetaanLoincService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('lab:petakan-loinc {--dry-run : hanya tampilkan laporan, tanpa menulis ke database}')]
#[Description('Petakan kode_loinc panel dan parameter secara otomatis dari mtr_loinc_lab (hanya kandidat yakin yang diterapkan)')]
class PetakanLoinc extends Command
{
    public function handle(PemetaanLoincService $service): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $laporan = $service->petakan($dryRun);

        $mode = $dryRun ? ' (dry-run, tidak ada data ditulis)' : '';
        $this->info('Pemetaan LOINC lab'.$mode.':');
        $this->info('- Panel: diperbarui '.$laporan['panel']['diperbarui'].', sudah sama '.$laporan['panel']['sama']);
        $this->info('- Parameter: diperbarui '.$laporan['parameter']['diperbarui'].', sudah sama '.$laporan['parameter']['sama']);

        foreach ($laporan['rincian'] as $rincian) {
            $this->line('- ['.$rincian['scope'].'] '.$rincian['target'].': '.($rincian['lama'] ?: '-').' -> '.$rincian['baru']);
        }

        foreach ($laporan['ambigu'] as $ambigu) {
            $this->warn('AMBIGU '.$ambigu['target'].': kandidat '.implode(', ', $ambigu['kandidat']));
        }

        if ($laporan['tanpa_kandidat'] !== []) {
            $this->warn('Tanpa kandidat: '.implode(', ', $laporan['tanpa_kandidat']));
        }

        return self::SUCCESS;
    }
}
