<?php

namespace App\Console\Commands;

use App\Services\Master\ImporMasterLabService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use RuntimeException;

#[Signature('lab:impor-master
    {layanan : path XLSX definisi layanan klinik}
    {harga? : path XLSX daftar harga}
    {--dry-run : hanya tampilkan laporan, tanpa menulis ke database}')]
#[Description('Impor master pemeriksaan lab + parameter dari XLSX klinik ke mtr_pemeriksaan_lab / mtr_parameter_lab')]
class ImporMasterLab extends Command
{
    public function handle(ImporMasterLabService $service): int
    {
        $layanan = (string) $this->argument('layanan');
        $harga = $this->argument('harga') ? (string) $this->argument('harga') : null;

        foreach (array_filter([$layanan, $harga]) as $berkas) {
            if (! is_file($berkas) || ! is_readable($berkas)) {
                $this->error("File tidak ditemukan atau tidak bisa dibaca: {$berkas}");

                return self::FAILURE;
            }
        }

        try {
            $laporan = $service->impor($layanan, $harga, (bool) $this->option('dry-run'));
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $mode = $this->option('dry-run') ? ' (dry-run, tidak ada data ditulis)' : '';
        $this->info('Impor master lab'.$mode.':');
        $this->info('- Panel: '.$laporan['panel'].' (baru '.$laporan['panel_baru'].')');
        $this->info('- Parameter: '.$laporan['parameter'].' (baru '.$laporan['parameter_baru'].')');
        $this->info('- Harga cocok: '.$laporan['harga_cocok'].'; panel tanpa tarif: '.$laporan['panel_tanpa_tarif']);
        $this->info('- Baris dilewati: '.$laporan['baris_dilewati']);

        if ($laporan['harga_tanpa_panel'] !== []) {
            $this->warn('Harga tanpa panel: '.implode(', ', $laporan['harga_tanpa_panel']));
        }
        if ($laporan['grup_dilewati'] !== []) {
            $this->warn('Grup tanpa header panel dilewati: '.implode(', ', $laporan['grup_dilewati']));
        }

        return self::SUCCESS;
    }
}
