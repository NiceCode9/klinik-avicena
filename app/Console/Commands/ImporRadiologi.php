<?php

namespace App\Console\Commands;

use App\Models\Master\Radiologi;
use App\Services\SatuSehat\PembacaXlsx;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('radiologi:impor {berkas : path XLSX daftar harga (sheet Radiologi) atau CSV setara}')]
#[Description('Impor master radiologi dari sheet Radiologi file daftar harga ke mtr_radiologi')]
class ImporRadiologi extends Command
{
    public function handle(): int
    {
        $berkas = (string) $this->argument('berkas');

        if (! is_file($berkas) || ! is_readable($berkas)) {
            $this->error("File tidak ditemukan atau tidak bisa dibaca: {$berkas}");

            return self::FAILURE;
        }

        $rows = strtolower(pathinfo($berkas, PATHINFO_EXTENSION)) === 'xlsx'
            ? $this->barisXlsx($berkas)
            : $this->barisCsv($berkas);

        if ($rows === null) {
            return self::FAILURE;
        }

        [$headerPos, $index, $dataRows] = $rows;
        unset($headerPos);

        $sekarang = now()->toDateTimeString();
        $chunk = [];
        $dibaca = 0;
        $diimpor = 0;

        $flush = function () use (&$chunk, &$diimpor) {
            if ($chunk === []) {
                return;
            }
            Radiologi::upsert(
                $chunk,
                ['kode'],
                ['nama', 'bidang', 'harga_umum', 'harga_bpjs', 'updated_at'],
            );
            $diimpor += count($chunk);
            $chunk = [];
        };

        foreach ($dataRows as $data) {
            $dibaca++;
            $nama = trim((string) ($data[$index['nama_pemeriksaan']] ?? ''));
            if ($nama === '') {
                continue;
            }

            $kode = $this->kodeDariNama($nama);
            if (isset($chunk[$kode])) {
                continue;
            }

            $chunk[$kode] = [
                'kode' => $kode,
                'nama' => $nama,
                'bidang' => trim((string) ($data[$index['bidang']] ?? '')) ?: 'RADIOLOGI',
                'harga_umum' => $this->angka($data[$index['harga_umum']] ?? null),
                'harga_bpjs' => $this->angka($data[$index['harga_bpjs']] ?? null),
                'aktif' => true,
                'created_at' => $sekarang,
                'updated_at' => $sekarang,
            ];

            if (count($chunk) >= 500) {
                $flush();
            }
        }

        $flush();

        $this->info('Radiologi: dibaca '.$dibaca.'; diimpor '.$diimpor);

        return self::SUCCESS;
    }

    /**
     * @return array{0: int, 1: array<string, int>, 2: array<int, array<int, mixed>>}|null
     */
    private function barisXlsx(string $berkas): ?array
    {
        $sheets = (new PembacaXlsx)->lembar($berkas);

        foreach ($sheets as $namaSheet => $rows) {
            if (stripos($namaSheet, 'radiologi') === false) {
                continue;
            }

            return $this->petakanHeader($rows);
        }

        $this->error('Sheet Radiologi tidak ditemukan di XLSX.');

        return null;
    }

    /**
     * @return array{0: int, 1: array<string, int>, 2: array<int, array<int, mixed>>}|null
     */
    private function barisCsv(string $berkas): ?array
    {
        $rows = [];
        $handle = fopen($berkas, 'rb');
        if ($handle === false) {
            $this->error("Gagal membuka file: {$berkas}");

            return null;
        }

        while (($data = fgetcsv($handle)) !== false) {
            $rows[] = $data;
        }
        fclose($handle);

        return $this->petakanHeader($rows);
    }

    /**
     * @param  array<int, array<int, mixed>>  $rows
     * @return array{0: int, 1: array<string, int>, 2: array<int, array<int, mixed>>}|null
     */
    private function petakanHeader(array $rows): ?array
    {
        $alias = [
            'bidang' => ['bidang'],
            'nama_pemeriksaan' => ['nama pemeriksaan'],
            'harga_umum' => ['harga umum'],
            'harga_bpjs' => ['harga bpjs'],
        ];

        foreach ($rows as $i => $row) {
            $norm = array_map(
                fn ($v) => preg_replace('/\s+/', ' ', strtolower(trim((string) $v))),
                $row,
            );
            if (! in_array('nama pemeriksaan', $norm, true)) {
                continue;
            }

            $index = [];
            foreach ($alias as $kolom => $namaKolom) {
                $pos = array_search($namaKolom[0], $norm, true);
                if ($pos !== false) {
                    $index[$kolom] = $pos;
                }
            }
            if (! isset($index['harga_umum'])) {
                $this->error('Kolom Harga Umum tidak ditemukan.');

                return null;
            }
            $index['bidang'] ??= -1;
            $index['harga_bpjs'] ??= -1;

            return [$i, $index, array_slice($rows, $i + 1)];
        }

        $this->error('Header Nama Pemeriksaan tidak ditemukan.');

        return null;
    }

    private function kodeDariNama(string $nama): string
    {
        $kode = strtoupper((string) preg_replace('/[^A-Za-z0-9]+/', '-', $nama));
        $kode = trim($kode, '-');

        return $kode !== '' ? substr($kode, 0, 30) : 'RAD';
    }

    private function angka(mixed $nilai): ?float
    {
        if ($nilai === null || trim((string) $nilai) === '') {
            return null;
        }

        $teks = str_replace(' ', '', (string) $nilai);
        if (preg_match('/^-?\d{1,3}(\.\d{3})+(,\d+)?$/', $teks)) {
            $teks = str_replace(['.', ','], ['', '.'], $teks);
        } else {
            $teks = str_replace(',', '.', $teks);
        }

        return (float) $teks;
    }
}
