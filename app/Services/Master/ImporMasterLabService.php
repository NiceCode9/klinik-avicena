<?php

namespace App\Services\Master;

use App\Models\Master\ParameterLab;
use App\Models\Master\PemeriksaanLab;
use App\Services\SatuSehat\PembacaXlsx;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Mengimpor master lab dari XLSX klinik (sheet per bidang) + XLSX daftar harga.
 * Panel = baris Nama Pemeriksaan; parameter = baris Text Hasil menjorok.
 * Baris yatim (Nama null/kosong), label kosong/'0', dan grup tanpa header panel dilewati dan dilaporkan.
 */
class ImporMasterLabService
{
    /** Sub-header grup di dalam panel (bukan parameter). */
    private const LABEL_GRUP = [
        'HITUNG JENIS', 'MAKROSKOPIS', 'MIKROSKOPIS', 'SISA MAKANAN', 'LAIN-LAIN', 'LAIN- LAIN', 'WIDAL',
    ];

    /** Alias nama paket harga -> nama panel di data layanan (kunci dinormalisasi). */
    private const ALIAS_HARGA = [
        'faeces' => 'Faeces Lengkap',
        'guladarahsewaktu' => 'Sewaktu',
        'guladarahpuasa' => 'Glucosa Puasa',
        'tsh' => 'TSHS',
        'ana' => 'ANA TEST',
        'ft4' => 'FT-4 (Free T-4 )',
    ];

    /**
     * @return array<string, mixed> laporan impor
     */
    public function impor(string $layanan, ?string $harga, bool $dryRun): array
    {
        $groups = $this->bacaLayanan($layanan);
        $prices = $harga ? $this->bacaHarga($harga) : [];

        $plan = $this->susunRencana($groups, $prices);

        if (! $dryRun) {
            $this->terapkan($plan);
        }

        return $plan['laporan'];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function bacaLayanan(string $berkas): array
    {
        $sheets = (new PembacaXlsx)->lembar($berkas);
        $groups = [];
        $order = [];
        $dilewati = 0;
        $grupDilewati = [];

        foreach ($sheets as $namaSheet => $rows) {
            $headerPos = null;
            $index = [];
            foreach ($rows as $i => $row) {
                $norm = array_map(fn ($v) => $this->normalFormulir((string) $v), $row);
                if (in_array('bidang', $norm, true) && in_array('nama pemeriksaan', $norm, true) && in_array('text hasil', $norm, true)) {
                    $headerPos = $i;
                    foreach (['bidang', 'nama pemeriksaan', 'text hasil', 'model hitung', 'normal laki', 'normal perempuan'] as $kolom) {
                        $pos = array_search($kolom, $norm, true);
                        if ($pos !== false) {
                            $index[$kolom] = $pos;
                        }
                    }
                    break;
                }
            }
            if ($headerPos === null) {
                continue;
            }

            foreach (array_slice($rows, $headerPos + 1) as $row) {
                $sel = fn (string $kolom): string => isset($index[$kolom]) ? (string) ($row[$index[$kolom]] ?? '') : '';
                $namaPanel = trim($sel('nama pemeriksaan'));
                $textMentah = $sel('text hasil');
                $text = trim($textMentah);

                if ($namaPanel === '' && $text === '') {
                    continue;
                }
                if ($namaPanel === '' || strtolower($namaPanel) === 'null' || $text === '' || $text === '0') {
                    $dilewati++;

                    continue;
                }

                $bidang = trim($sel('bidang')) ?: trim($namaSheet);
                $kunci = $bidang."\x1F".$namaPanel;
                if (! isset($groups[$kunci])) {
                    $groups[$kunci] = [
                        'bidang' => $bidang,
                        'nama' => $namaPanel,
                        'header_cetak' => null,
                        'rows' => [],
                    ];
                    $order[] = $kunci;
                }

                $groups[$kunci]['rows'][] = [
                    'teks' => $text,
                    'indent' => strlen($textMentah) - strlen(ltrim($textMentah)),
                    'model' => trim($sel('model hitung')),
                    'normal_laki' => trim($sel('normal laki')),
                    'normal_perempuan' => trim($sel('normal perempuan')),
                ];
            }
        }

        $valid = [];
        foreach ($order as $kunci) {
            $group = $groups[$kunci];
            foreach ($group['rows'] as $row) {
                if ($row['indent'] === 0 && strcasecmp($row['model'], 'Text') === 0) {
                    $group['header_cetak'] = $row['teks'];
                    break;
                }
            }
            if ($group['header_cetak'] === null) {
                $grupDilewati[] = $group['nama'];

                continue;
            }
            $group['parameters'] = $this->parameterDariGrup($group['rows']);
            unset($group['rows']);
            $valid[] = $group;
        }

        return [
            'groups' => $valid,
            'dilewati' => $dilewati,
            'grup_dilewati' => $grupDilewati,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, array<string, mixed>>
     */
    private function parameterDariGrup(array $rows): array
    {
        $params = [];
        $grupAktif = null;

        foreach ($rows as $row) {
            $isText = strcasecmp($row['model'], 'Text') === 0;
            if ($isText && $row['indent'] === 0) {
                continue;
            }

            $label = strtoupper((string) preg_replace('/\s+/', ' ', $row['teks']));
            if ($isText && in_array($label, self::LABEL_GRUP, true)) {
                $grupAktif = $row['teks'];

                continue;
            }

            $nama = $row['teks'];
            if (str_starts_with($nama, '- ')) {
                $nama = trim(substr($nama, 2));
            }
            if ($grupAktif !== null && strtoupper($grupAktif) !== strtoupper($nama)) {
                $nama = $grupAktif.' - '.$nama;
            }

            if ($isText) {
                $params[] = [
                    'nama_parameter' => $nama,
                    'jenis_nilai' => 'kualitatif',
                    'satuan' => null,
                    'satuan_ucum' => null,
                    'nilai_rujukan_min' => null,
                    'nilai_rujukan_max' => null,
                    'nilai_rujukan_min_perempuan' => null,
                    'nilai_rujukan_max_perempuan' => null,
                    'keterangan_rujukan' => $this->keterangan($row),
                ];

                continue;
            }

            [$min, $max, $satuan] = $this->rentang($row['normal_laki'] !== '' ? $row['normal_laki'] : $row['normal_perempuan']);
            [$minPerempuan, $maxPerempuan] = $this->rentang($row['normal_perempuan'] !== '' ? $row['normal_perempuan'] : $row['normal_laki']);
            $params[] = [
                'nama_parameter' => $nama,
                'jenis_nilai' => 'numerik',
                'satuan' => $satuan,
                'satuan_ucum' => null,
                'nilai_rujukan_min' => $min,
                'nilai_rujukan_max' => $max,
                'nilai_rujukan_min_perempuan' => $minPerempuan,
                'nilai_rujukan_max_perempuan' => $maxPerempuan,
                'keterangan_rujukan' => $this->keterangan($row),
            ];
        }

        return $params;
    }

    /**
     * @return array{0: float|null, 1: float|null, 2: string|null}
     */
    private function rentang(string $normal): array
    {
        $normal = trim($normal);
        if ($normal === '') {
            return [null, null, null];
        }

        $angka = fn (string $v): ?float => is_numeric(str_replace(',', '.', trim($v))) ? (float) str_replace(',', '.', trim($v)) : null;

        if (preg_match('/^<\s*([0-9][0-9.,]*)\s*(.*)$/', $normal, $m)) {
            return [null, $angka($m[1]), trim($m[2]) ?: null];
        }
        if (preg_match('/^>\s*([0-9][0-9.,]*)\s*(.*)$/', $normal, $m)) {
            return [$angka($m[1]), null, trim($m[2]) ?: null];
        }
        if (preg_match('/^([0-9][0-9.,]*)\s*-\s*([0-9][0-9.,]*)\s*(.*)$/', $normal, $m)) {
            return [$angka($m[1]), $angka($m[2]), trim($m[3]) ?: null];
        }

        return [null, null, null];
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function keterangan(array $row): ?string
    {
        $l = trim((string) $row['normal_laki']);
        $p = trim((string) $row['normal_perempuan']);
        if ($l !== '' && $p !== '') {
            return "L: {$l}; P: {$p}";
        }

        return $l !== '' ? $l : ($p !== '' ? $p : null);
    }

    /**
     * @return array<int, array{nama: string, harga: float}>
     */
    private function bacaHarga(string $berkas): array
    {
        $sheets = (new PembacaXlsx)->lembar($berkas);

        foreach ($sheets as $rows) {
            foreach ($rows as $i => $row) {
                $norm = array_map(fn ($v) => $this->normalFormulir((string) $v), $row);
                if (! in_array('jenis pemeriksaan', $norm, true)) {
                    continue;
                }

                $idxJenis = (int) array_search('jenis pemeriksaan', $norm, true);
                $idxHarga = null;
                foreach ($norm as $idx => $namaKolom) {
                    if (str_contains($namaKolom, 'harga') && str_contains($namaKolom, 'umum')) {
                        $idxHarga = $idx;
                        break;
                    }
                }
                if ($idxHarga === null) {
                    throw new RuntimeException('Kolom Harga Umum tidak ditemukan di file harga.');
                }

                $hasil = [];
                foreach (array_slice($rows, $i + 1) as $data) {
                    $nama = trim((string) ($data[$idxJenis] ?? ''));
                    if ($nama === '') {
                        continue;
                    }
                    $hasil[] = ['nama' => $nama, 'harga' => $this->angka($data[$idxHarga] ?? null) ?? 0.0];
                }

                return $hasil;
            }
        }

        throw new RuntimeException('Sheet daftar harga dengan header Jenis Pemeriksaan tidak ditemukan.');
    }

    /**
     * @param  array{groups: array<int, array<string, mixed>>, dilewati: int, grup_dilewati: array<int, string>}  $parsed
     * @param  array<int, array{nama: string, harga: float}>  $prices
     * @return array<string, mixed>
     */
    private function susunRencana(array $parsed, array $prices): array
    {
        $groups = $parsed['groups'];

        $panelByKey = [];
        foreach (PemeriksaanLab::withTrashed()->get(['id', 'kode', 'nama', 'bidang', 'tarif']) as $p) {
            $panelByKey[$this->kunciNama($p->nama, $p->bidang)] = $p;
        }

        $attachedNames = [];
        if ($panelByKey !== []) {
            $rows = DB::table('mtr_pemeriksaan_lab_parameter as x')
                ->join('mtr_parameter_lab as pr', 'pr.id', '=', 'x.parameter_lab_id')
                ->select('x.pemeriksaan_lab_id', 'pr.nama_parameter')
                ->get();
            foreach ($rows as $r) {
                $attachedNames[$r->pemeriksaan_lab_id][$r->nama_parameter] = true;
            }
        }

        $priceByPanel = [];
        $unmatchedPrices = [];
        $groupKeys = [];
        foreach ($groups as $g) {
            $groupKeys[$this->normKey($g['nama'])] = true;
        }
        foreach ($prices as $price) {
            $target = self::ALIAS_HARGA[$this->normKey($price['nama'])] ?? $price['nama'];
            $key = $this->normKey($target);
            if (isset($groupKeys[$key])) {
                $priceByPanel[$key] = $price['harga'];
            } else {
                $unmatchedPrices[] = $price['nama'];
            }
        }

        $planPanels = [];
        $panelBaru = 0;
        $paramBaru = 0;
        $paramTotal = 0;
        $tanpaTarif = 0;
        $usedKodes = [];
        foreach (PemeriksaanLab::withTrashed()->pluck('kode') as $kode) {
            $usedKodes[$kode] = true;
        }

        foreach ($groups as $g) {
            $existing = $panelByKey[$this->kunciNama($g['nama'], $g['bidang'])] ?? null;
            $kode = $existing?->kode ?? $this->kodeBaru($g['nama'], $usedKodes);
            $usedKodes[$kode] = true;

            $harga = $priceByPanel[$this->normKey($g['nama'])] ?? null;
            $tarif = $harga ?? (float) ($existing?->tarif ?? 0);
            if ($tarif == 0.0) {
                $tanpaTarif++;
            }
            if (! $existing) {
                $panelBaru++;
            }

            $existingNames = $existing ? ($attachedNames[$existing->id] ?? []) : [];
            foreach ($g['parameters'] as $param) {
                $paramTotal++;
                if (! isset($existingNames[$param['nama_parameter']])) {
                    $paramBaru++;
                }
            }

            $planPanels[] = $g + [
                'kode' => $kode,
                'existing_id' => $existing?->id,
                'tarif' => $tarif,
                'harga_cocok' => $harga !== null,
            ];
        }

        return [
            'panels' => $planPanels,
            'laporan' => [
                'panel' => count($planPanels),
                'panel_baru' => $panelBaru,
                'parameter' => $paramTotal,
                'parameter_baru' => $paramBaru,
                'harga_cocok' => count($prices) - count($unmatchedPrices),
                'harga_tanpa_panel' => $unmatchedPrices,
                'panel_tanpa_tarif' => $tanpaTarif,
                'baris_dilewati' => $parsed['dilewati'],
                'grup_dilewati' => array_values(array_unique($parsed['grup_dilewati'])),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $plan
     */
    private function terapkan(array $plan): void
    {
        DB::transaction(function () use ($plan) {
            foreach ($plan['panels'] as $g) {
                $panel = $g['existing_id']
                    ? PemeriksaanLab::withTrashed()->findOrFail($g['existing_id'])
                    : new PemeriksaanLab;

                $panel->forceFill([
                    'kode' => $g['kode'],
                    'nama' => $g['nama'],
                    'bidang' => $g['bidang'],
                    'tarif' => $g['harga_cocok'] || ! $g['existing_id'] ? $g['tarif'] : $panel->tarif,
                    'aktif' => true,
                    'deleted_at' => null,
                ])->save();

                $attached = $panel->parameterLab()->get()->keyBy('nama_parameter');
                $idDipakai = [];
                $urutan = 1;

                foreach ($g['parameters'] as $param) {
                    $parameter = $attached->get($param['nama_parameter']);
                    if ($parameter) {
                        $parameter->update($param + ['bidang' => $g['bidang']]);
                    } else {
                        $parameter = ParameterLab::create($param + ['bidang' => $g['bidang']]);
                    }

                    $panel->parameterLab()->syncWithoutDetaching([
                        $parameter->id => ['urutan' => $urutan],
                    ]);
                    $idDipakai[] = $parameter->id;
                    $urutan++;
                }

                $dibuang = array_values(array_diff(
                    $panel->parameterLab()->pluck('mtr_parameter_lab.id')->all(),
                    $idDipakai,
                ));
                if ($dibuang !== []) {
                    $panel->parameterLab()->detach($dibuang);
                }
            }
        });
    }

    private function kunciNama(?string $nama, ?string $bidang): string
    {
        return $this->normKey((string) $nama).'|'.strtolower(trim((string) $bidang));
    }

    private function normKey(string $nama): string
    {
        return (string) preg_replace('/[^a-z0-9]/', '', strtolower($nama));
    }

    private function normalFormulir(string $teks): string
    {
        return (string) preg_replace('/\s+/', ' ', strtolower(trim($teks)));
    }

    /**
     * @param  array<string, bool>  $usedKodes
     */
    private function kodeBaru(string $nama, array $usedKodes): string
    {
        $kode = strtoupper((string) preg_replace('/[^A-Za-z0-9]+/', '-', $nama));
        $kode = trim($kode, '-');
        $kode = $kode !== '' ? substr($kode, 0, 30) : 'LAB';
        $asli = $kode;
        $n = 2;

        while (isset($usedKodes[$kode])) {
            $suffix = '-'.$n;
            $kode = substr($asli, 0, 30 - strlen($suffix)).$suffix;
            $n++;
        }

        return $kode;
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
