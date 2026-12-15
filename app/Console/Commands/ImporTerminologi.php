<?php

namespace App\Console\Commands;

use App\Models\Master\LoincAnswer;
use App\Models\Master\LoincLab;
use App\Models\Master\Snomed;
use App\Services\SatuSehat\PembacaXlsx;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('satusehat:impor-terminologi
    {jenis : loinc-lab|snomed}
    {berkas : path file CSV atau XLSX}')]
#[Description('Impor master LOINC lab / SNOMED dari CSV atau XLSX lokal ke mtr_loinc_lab / mtr_snomed (XLSX LOINC juga mengimpor Answer List)')]
class ImporTerminologi extends Command
{
    /** @var array<int, string> Kolom CSV smis_ss_laboratory.csv yang disimpan (selain id CSV). */
    private const KOLOM_LOINC = [
        'kategori', 'nama_pemeriksaan', 'permintaan_hasil', 'spesimen', 'tipe_hasil',
        'satuan', 'metode_analisis', 'code', 'display', 'component', 'property',
        'timing', 'system', 'scale', 'method', 'unit_of_measure', 'code_of_system',
        'version_first_released', 'version_last_released',
    ];

    /** @var array<int, string> Kolom yang boleh kosong di CSV; nilai kosong menjadi null. */
    private const KOLOM_LOINC_BOLEH_KOSONG = [
        'spesimen', 'tipe_hasil', 'satuan', 'metode_analisis', 'component',
        'property', 'system', 'scale', 'method', 'unit_of_measure',
    ];

    /** @var array<string, array<int, string>> Alias header XLSX terminologi resmi per kolom DB. */
    private const ALIAS_XLSX_LOINC = [
        'kategori' => ['kategori/kelompok pemeriksaan'],
        'nama_pemeriksaan' => ['nama pemeriksaan'],
        'permintaan_hasil' => ['permintaan/hasil'],
        'spesimen' => ['spesimen'],
        'tipe_hasil' => ['tipe hasil pemeriksaan'],
        'satuan' => ['satuan'],
        'metode_analisis' => ['metode analisis'],
        'code' => ['code'],
        'display' => ['display'],
        'component' => ['component'],
        'property' => ['property'],
        'timing' => ['timing'],
        'system' => ['system'],
        'scale' => ['scale'],
        'method' => ['method'],
        'unit_of_measure' => ['unit of measure'],
        'code_of_system' => ['code system'],
        'version_first_released' => ['version first released', 'dto version first released'],
        'version_last_released' => ['version last changed', 'dto version last changed'],
    ];

    public function handle(): int
    {
        $jenis = (string) $this->argument('jenis');
        $berkas = (string) $this->argument('berkas');

        if (! in_array($jenis, ['loinc-lab', 'snomed'], true)) {
            $this->error('Jenis harus loinc-lab atau snomed.');

            return self::FAILURE;
        }

        if (! is_file($berkas) || ! is_readable($berkas)) {
            $this->error("File tidak ditemukan atau tidak bisa dibaca: {$berkas}");

            return self::FAILURE;
        }

        if (strtolower(pathinfo($berkas, PATHINFO_EXTENSION)) === 'xlsx') {
            return $jenis === 'loinc-lab'
                ? $this->imporLoincXlsx($berkas)
                : $this->imporSnomedXlsx($berkas);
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

        try {
            return $jenis === 'loinc-lab'
                ? $this->imporLoinc($handle, $header)
                : $this->imporSnomed($handle, $header);
        } finally {
            fclose($handle);
        }
    }

    /**
     * Impor LOINC dari XLSX terminologi resmi: sheet Example (union antar-file
     * lewat upsert per code) dan sheet Answer bila ada.
     */
    private function imporLoincXlsx(string $berkas): int
    {
        $sheets = (new PembacaXlsx)->lembar($berkas);
        $example = $this->cariSheetExample($sheets);
        if ($example === null) {
            $this->error('Sheet Example LOINC tidak ditemukan di XLSX.');

            return self::FAILURE;
        }

        [$headerRow, $index] = $example;
        $required = ['code', 'display', 'kategori', 'nama_pemeriksaan', 'code_of_system', 'version_first_released', 'version_last_released'];
        foreach ($required as $kolom) {
            if (! isset($index[$kolom])) {
                $this->error("Kolom XLSX {$kolom} tidak ada.");

                return self::FAILURE;
            }
        }

        $sekarang = now()->toDateTimeString();
        $chunk = [];
        $seen = [];
        $dibaca = 0;
        $diimpor = 0;
        $tidakValid = [];
        $lookup = [];

        $flush = function () use (&$chunk, &$diimpor) {
            if ($chunk === []) {
                return;
            }
            LoincLab::upsert($chunk, ['code'], [...self::KOLOM_LOINC, 'updated_at']);
            $diimpor += count($chunk);
            $chunk = [];
        };

        foreach (array_slice($headerRow[1], $headerRow[0] + 1) as $data) {
            if (implode('', array_map(fn ($v) => trim((string) $v), $data)) === '') {
                continue;
            }
            $dibaca++;
            $baris = [];

            foreach (self::KOLOM_LOINC as $kolom) {
                $nilai = isset($index[$kolom]) ? trim((string) ($data[$index[$kolom]] ?? '')) : '';
                $baris[$kolom] = $nilai === '' && in_array($kolom, self::KOLOM_LOINC_BOLEH_KOSONG, true)
                    ? null
                    : $nilai;
            }

            if ($baris['code'] === '' || $baris['display'] === '' || $baris['kategori'] === ''
                || $baris['nama_pemeriksaan'] === ''
                || $baris['code_of_system'] === ''
                || $baris['version_first_released'] === '' || $baris['version_last_released'] === '') {
                if (count($tidakValid) < 10) {
                    $tidakValid[] = $dibaca + 1;
                }

                continue;
            }

            $baris['permintaan_hasil'] = $baris['permintaan_hasil'] === '' ? '-' : $baris['permintaan_hasil'];
            $baris['timing'] = $baris['timing'] === '' ? '-' : $baris['timing'];

            $lookup[$baris['code']] ??= [
                'nama_pemeriksaan' => $baris['nama_pemeriksaan'],
                'permintaan_hasil' => $baris['permintaan_hasil'],
                'tipe_hasil' => $baris['tipe_hasil'],
            ];

            if (isset($seen[$baris['code']])) {
                continue;
            }
            $seen[$baris['code']] = true;

            $baris['created_at'] = $sekarang;
            $baris['updated_at'] = $sekarang;
            $chunk[$baris['code']] = $baris;

            if (count($chunk) >= 1000) {
                $flush();
            }
        }

        $flush();

        $this->info('LOINC lab (XLSX): dibaca '.$dibaca.'; diimpor '.$diimpor.'; tidak valid: '.count($tidakValid));
        $this->warnBarisTidakValid($tidakValid);

        $this->imporAnswerXlsx($sheets, $lookup);

        return self::SUCCESS;
    }

    /**
     * Impor sheet Answer (kurasi Bagian 2 maupun mentah v1.1) ke mtr_loinc_answer.
     *
     * @param  array<string, array<int, array<int, string>>>  $sheets
     * @param  array<string, array<string, mixed>>  $lookup
     */
    private function imporAnswerXlsx(array $sheets, array $lookup): void
    {
        $chunk = [];
        $seen = [];
        $dibaca = 0;
        $diimpor = 0;
        $tidakValid = 0;
        $adaSheet = false;

        $flush = function () use (&$chunk, &$diimpor) {
            if ($chunk === []) {
                return;
            }
            LoincAnswer::upsert(
                array_values($chunk),
                ['kode_loinc', 'kode_jawaban'],
                ['teks_jawaban', 'nama_daftar', 'nama_pemeriksaan', 'permintaan_hasil', 'tipe_hasil', 'code_system', 'keterangan', 'updated_at'],
            );
            $diimpor += count($chunk);
            $chunk = [];
        };

        foreach ($sheets as $namaSheet => $rows) {
            if (stripos($namaSheet, 'answer') === false) {
                continue;
            }
            $adaSheet = true;

            $headerPos = null;
            $index = [];
            foreach ($rows as $i => $row) {
                $norm = array_map(fn ($v) => strtolower(trim((string) $v)), $row);
                if (in_array('loincnumber', $norm, true) || in_array('loinc code', $norm, true)) {
                    $headerPos = $i;
                    foreach ($norm as $idx => $nama) {
                        $index[$nama] = $idx;
                    }
                    break;
                }
            }
            if ($headerPos === null) {
                continue;
            }

            $raw = isset($index['loincnumber']);
            $ambil = function (array $data, string $kolom) use ($index): string {
                return isset($index[strtolower($kolom)]) ? trim((string) ($data[$index[strtolower($kolom)]] ?? '')) : '';
            };

            $terakhir = ['kode' => '', 'nama' => '', 'permintaan' => '', 'tipe' => ''];
            foreach (array_slice($rows, $headerPos + 1) as $data) {
                if (implode('', array_map(fn ($v) => trim((string) $v), $data)) === '') {
                    continue;
                }
                $dibaca++;
                $kodeLoinc = $raw ? $ambil($data, 'LoincNumber') : $ambil($data, 'LOINC Code');
                if (! $raw) {
                    // Baris lanjutan Answer List kurasi mewarisi kode dari baris di atasnya.
                    if ($kodeLoinc !== '') {
                        $terakhir = [
                            'kode' => $kodeLoinc,
                            'nama' => $ambil($data, 'Nama Pemeriksaan'),
                            'permintaan' => $ambil($data, 'Permintaan/Hasil'),
                            'tipe' => $ambil($data, 'Tipe hasil pemeriksaan'),
                        ];
                    } else {
                        $kodeLoinc = $terakhir['kode'];
                    }
                }
                $kodeJawaban = $raw ? $ambil($data, 'AnswerStringId') : $ambil($data, 'Code');
                $teks = $raw ? $ambil($data, 'DisplayText') : $ambil($data, 'Answer List');
                $sistem = $ambil($data, 'Code System') ?: 'http://loinc.org';

                if ($kodeLoinc === '' || $kodeJawaban === '' || $teks === '' || $sistem === '') {
                    $tidakValid++;

                    continue;
                }

                $ref = $lookup[$kodeLoinc] ?? [];
                $kunci = $kodeLoinc.'|'.$kodeJawaban;
                if (isset($seen[$kunci])) {
                    continue;
                }
                $seen[$kunci] = true;

                $chunk[$kunci] = [
                    'kode_loinc' => $kodeLoinc,
                    'kode_jawaban' => $kodeJawaban,
                    'teks_jawaban' => $teks,
                    'nama_daftar' => $raw ? ($ambil($data, 'AnswerListName') ?: null) : null,
                    'nama_pemeriksaan' => ($raw ? $ambil($data, 'LongCommonName') : $ambil($data, 'Nama Pemeriksaan')) ?: ($terakhir['nama'] ?: ($ref['nama_pemeriksaan'] ?? null)),
                    'permintaan_hasil' => ($raw ? '' : $ambil($data, 'Permintaan/Hasil')) ?: ($terakhir['permintaan'] ?: ($ref['permintaan_hasil'] ?? null)),
                    'tipe_hasil' => ($raw ? '' : $ambil($data, 'Tipe hasil pemeriksaan')) ?: ($terakhir['tipe'] ?: ($ref['tipe_hasil'] ?? null)),
                    'code_system' => $sistem,
                    'keterangan' => $raw ? ($ambil($data, 'AnswerListLinkType') ?: null) : ($ambil($data, 'Keterangan') ?: null),
                    'created_at' => now()->toDateTimeString(),
                    'updated_at' => now()->toDateTimeString(),
                ];

                if (count($chunk) >= 1000) {
                    $flush();
                }
            }
        }

        $flush();

        if ($adaSheet) {
            $this->info('LOINC Answer: dibaca '.$dibaca.'; diimpor '.$diimpor.'; tidak valid: '.$tidakValid);
        }
    }

    /**
     * @param  array<string, array<int, array<int, string>>>  $sheets
     * @return array{0: array{0: int, 1: array<int, array<int, string>>}, 1: array<string, int>}|null
     */
    private function cariSheetExample(array $sheets): ?array
    {
        foreach ($sheets as $nama => $rows) {
            if (stripos($nama, 'example') === false) {
                continue;
            }

            foreach ($rows as $i => $row) {
                $norm = array_map(fn ($v) => strtolower(trim((string) $v)), $row);
                if (! in_array('code', $norm, true) || ! in_array('display', $norm, true)) {
                    continue;
                }

                $index = [];
                foreach (self::ALIAS_XLSX_LOINC as $kolomDb => $alias) {
                    foreach ($alias as $namaAlias) {
                        $pos = array_search($namaAlias, $norm, true);
                        if ($pos !== false) {
                            $index[$kolomDb] = $pos;
                            break;
                        }
                    }
                }

                return [[$i, $rows], $index];
            }
        }

        return null;
    }

    private function imporSnomedXlsx(string $berkas): int
    {
        $sheets = (new PembacaXlsx)->lembar($berkas);
        $rows = reset($sheets) ?: [];
        $headerPos = null;
        $index = [];

        foreach ($rows as $i => $row) {
            $norm = array_map(fn ($v) => strtolower(trim((string) $v)), $row);
            if (in_array('concept_id', $norm, true) && in_array('term', $norm, true)) {
                $headerPos = $i;
                foreach (['id', 'concept_id', 'term', 'prop'] as $kolom) {
                    $pos = array_search($kolom, $norm, true);
                    if ($pos !== false) {
                        $index[$kolom] = $pos;
                    }
                }
                break;
            }
        }

        if ($headerPos === null || count($index) < 3) {
            $this->error('Header id/concept_id/term tidak ditemukan di XLSX.');

            return self::FAILURE;
        }

        return $this->imporSnomedBaris($index, array_slice($rows, $headerPos + 1));
    }

    /**
     * @param  resource  $handle
     * @param  array<int, string>  $header
     */
    private function imporLoinc($handle, array $header): int
    {
        $index = $this->indeksKolom($header, self::KOLOM_LOINC);
        if ($index === null) {
            return self::FAILURE;
        }

        $sekarang = now()->toDateTimeString();
        $chunk = [];
        $dibaca = 0;
        $diimpor = 0;
        $tidakValid = [];

        $flush = function () use (&$chunk, &$diimpor) {
            if ($chunk === []) {
                return;
            }

            LoincLab::upsert(
                $chunk,
                ['code'],
                [...self::KOLOM_LOINC, 'updated_at'],
            );
            $diimpor += count($chunk);
            $chunk = [];
        };

        while (($data = fgetcsv($handle)) !== false) {
            $dibaca++;
            $baris = [];

            foreach (self::KOLOM_LOINC as $kolom) {
                $nilai = trim((string) ($data[$index[$kolom]] ?? ''));
                $baris[$kolom] = $nilai === '' && in_array($kolom, self::KOLOM_LOINC_BOLEH_KOSONG, true)
                    ? null
                    : $nilai;
            }

            if ($baris['code'] === '' || $baris['display'] === '' || $baris['kategori'] === ''
                || $baris['nama_pemeriksaan'] === '' || $baris['permintaan_hasil'] === ''
                || $baris['timing'] === '' || $baris['code_of_system'] === ''
                || $baris['version_first_released'] === '' || $baris['version_last_released'] === '') {
                if (count($tidakValid) < 10) {
                    $tidakValid[] = $dibaca + 1;
                }

                continue;
            }

            $baris['created_at'] = $sekarang;
            $baris['updated_at'] = $sekarang;
            $chunk[] = $baris;

            if (count($chunk) >= 1000) {
                $flush();
            }
        }

        $flush();

        $this->info('LOINC lab: dibaca '.$dibaca.'; diimpor '.$diimpor.'; tidak valid: '.count($tidakValid));
        $this->warnBarisTidakValid($tidakValid);

        return self::SUCCESS;
    }

    /**
     * @param  resource  $handle
     * @param  array<int, string>  $header
     */
    private function imporSnomed($handle, array $header): int
    {
        $index = $this->indeksKolom($header, ['id', 'concept_id', 'term', 'prop']);
        if ($index === null) {
            return self::FAILURE;
        }

        $rows = (function () use ($handle) {
            while (($data = fgetcsv($handle)) !== false) {
                yield $data;
            }
        })();

        return $this->imporSnomedBaris($index, $rows);
    }

    /**
     * @param  array<string, int>  $index
     * @param  iterable<int, array<int, mixed>>  $rows
     */
    private function imporSnomedBaris(array $index, iterable $rows): int
    {
        $sekarang = now()->toDateTimeString();
        $chunk = [];
        $dibaca = 0;
        $diimpor = 0;
        $tidakValid = [];

        $flush = function () use (&$chunk, &$diimpor) {
            if ($chunk === []) {
                return;
            }

            Snomed::upsert($chunk, ['id'], ['concept_id', 'term', 'prop', 'updated_at']);
            $diimpor += count($chunk);
            $chunk = [];
        };

        foreach ($rows as $data) {
            $dibaca++;

            $id = trim((string) ($data[$index['id']] ?? ''));
            $conceptId = trim((string) ($data[$index['concept_id']] ?? ''));
            $term = trim((string) ($data[$index['term']] ?? ''));
            $prop = trim((string) ($data[$index['prop']] ?? ''));

            if ($id === '' || ! ctype_digit($id) || $conceptId === '' || $term === '') {
                if (count($tidakValid) < 10) {
                    $tidakValid[] = $dibaca + 1;
                }

                continue;
            }

            $chunk[] = [
                'id' => (int) $id,
                'concept_id' => $conceptId,
                'term' => $term,
                'prop' => $prop === '' ? null : $prop,
                'created_at' => $sekarang,
                'updated_at' => $sekarang,
            ];

            if (count($chunk) >= 1000) {
                $flush();
            }
        }

        $flush();

        $this->info('SNOMED: dibaca '.$dibaca.'; diimpor '.$diimpor.'; tidak valid: '.count($tidakValid));
        $this->warnBarisTidakValid($tidakValid);

        return self::SUCCESS;
    }

    /**
     * @param  array<int, string>  $header
     * @param  array<int, string>  $wajib
     * @return array<string, int>|null
     */
    private function indeksKolom(array $header, array $wajib): ?array
    {
        $index = [];
        foreach ($wajib as $kolom) {
            $posisi = array_search($kolom, $header, true);
            if ($posisi === false) {
                $this->error("Kolom {$kolom} tidak ada. Header: ".implode(', ', $header));

                return null;
            }
            $index[$kolom] = $posisi;
        }

        return $index;
    }

    /**
     * @param  array<int, int>  $tidakValid
     */
    private function warnBarisTidakValid(array $tidakValid): void
    {
        if ($tidakValid !== []) {
            $this->warn('Baris tidak valid (nomor baris): '.implode(', ', $tidakValid));
        }
    }
}
