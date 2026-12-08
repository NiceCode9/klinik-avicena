<?php

namespace App\Console\Commands;

use App\Models\Master\Terminologi;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('satusehat:impor-terminologi
    {sistem : kfa|loinc|snomed|ucum}
    {berkas : path file CSV}
    {--kolom-kode=kode : nama kolom kode di CSV}
    {--kolom-display=display : nama kolom display di CSV}
    {--kolom-filter= : nama kolom filter (opsional)}
    {--nilai-filter= : nilai yang dipertahankan pada kolom filter}
    {--sumber= : catatan sumber data}
    {--versi= : versi data}')]
#[Description('Impor referensi terminologi (LOINC/SNOMED/UCUM/KFA) dari CSV lokal')]
class ImporTerminologi extends Command
{
    public function handle(): int
    {
        $sistem = (string) $this->argument('sistem');
        $berkas = (string) $this->argument('berkas');

        if (! array_key_exists($sistem, Terminologi::SISTEM)) {
            $this->error('Sistem tidak dikenal. Pilih: '.implode(', ', array_keys(Terminologi::SISTEM)));

            return self::FAILURE;
        }

        if (! is_file($berkas) || ! is_readable($berkas)) {
            $this->error("File tidak ditemukan atau tidak bisa dibaca: {$berkas}");

            return self::FAILURE;
        }

        $handle = fopen($berkas, 'rb');
        if ($handle === false) {
            $this->error("Gagal membuka file: {$berkas}");

            return self::FAILURE;
        }

        $header = fgetcsv($handle);
        if ($header === false) {
            fclose($handle);
            $this->error('File CSV kosong atau header tidak terbaca.');

            return self::FAILURE;
        }

        $header = array_map(fn ($kolom) => trim((string) $kolom), $header);
        $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', $header[0]);

        $kolomKode = (string) $this->option('kolom-kode');
        $kolomDisplay = (string) $this->option('kolom-display');
        $kolomFilter = (string) ($this->option('kolom-filter') ?? '');
        $nilaiFilter = (string) ($this->option('nilai-filter') ?? '');

        $indexKode = array_search($kolomKode, $header, true);
        $indexDisplay = array_search($kolomDisplay, $header, true);

        if ($indexKode === false || $indexDisplay === false) {
            fclose($handle);
            $this->error("Kolom {$kolomKode}/{$kolomDisplay} tidak ada. Header: ".implode(', ', $header));

            return self::FAILURE;
        }

        $indexFilter = null;
        if ($kolomFilter !== '' || $nilaiFilter !== '') {
            if ($kolomFilter === '' || $nilaiFilter === '') {
                fclose($handle);
                $this->error('--kolom-filter dan --nilai-filter harus diisi bersamaan.');

                return self::FAILURE;
            }

            $indexFilter = array_search($kolomFilter, $header, true);
            if ($indexFilter === false) {
                fclose($handle);
                $this->error("Kolom filter {$kolomFilter} tidak ada. Header: ".implode(', ', $header));

                return self::FAILURE;
            }
        }

        $metadata = json_encode(array_filter([
            'sumber' => $this->option('sumber') ?: basename($berkas),
            'versi' => $this->option('versi') ?: null,
            'tanggal_unduh' => now()->toDateString(),
        ]), JSON_UNESCAPED_UNICODE);

        $sekarang = now()->toDateTimeString();
        $baris = [];
        $dibaca = 0;
        $dilewati = 0;
        $tidakValid = [];

        while (($data = fgetcsv($handle)) !== false) {
            $dibaca++;

            if ($indexFilter !== null && trim((string) ($data[$indexFilter] ?? '')) !== $nilaiFilter) {
                $dilewati++;

                continue;
            }

            $kode = trim((string) ($data[$indexKode] ?? ''));
            $display = trim((string) ($data[$indexDisplay] ?? ''));

            if ($kode === '' || $display === '' || mb_strlen($kode) > 50) {
                if (count($tidakValid) < 10) {
                    $tidakValid[] = $dibaca + 1;
                }

                continue;
            }

            if (isset($baris[$kode])) {
                $dilewati++;

                continue;
            }

            $baris[$kode] = [
                'sistem' => $sistem,
                'kode' => $kode,
                'display' => mb_substr($display, 0, 500),
                'metadata' => $metadata,
                'aktif' => true,
                'created_at' => $sekarang,
                'updated_at' => $sekarang,
            ];
        }

        fclose($handle);

        foreach (array_chunk(array_values($baris), 1000) as $potongan) {
            Terminologi::upsert($potongan, ['sistem', 'kode'], ['display', 'metadata', 'aktif', 'updated_at']);
        }

        $this->info('Sistem: '.Terminologi::SISTEM[$sistem]);
        $this->info('Dibaca: '.$dibaca.'; diimpor: '.count($baris).'; dilewati: '.$dilewati.'; tidak valid: '.count($tidakValid));

        if ($tidakValid !== []) {
            $this->warn('Baris tidak valid (nomor baris): '.implode(', ', $tidakValid));
        }

        return self::SUCCESS;
    }
}
