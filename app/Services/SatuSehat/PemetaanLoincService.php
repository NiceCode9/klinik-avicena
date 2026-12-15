<?php

namespace App\Services\SatuSehat;

use App\Models\Master\LoincLab;
use App\Models\Master\ParameterLab;
use App\Models\Master\PemeriksaanLab;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Memetakan LOINC panel dan parameter secara otomatis dan konservatif:
 * hanya kandidat dengan skor tinggi dan margin jelas yang diterapkan;
 * sisanya dilaporkan sebagai ambigu/tanpa kandidat untuk keputusan manual.
 * Dictionary sinonim berisi kode yang diverifikasi ada di mtr_loinc_lab.
 */
class PemetaanLoincService
{
    /** @var array<string, string> nama panel ternormalisasi => kode LOINC */
    private const OVERRIDE_PANEL = [
        'darahlengkap' => '57021-8',
        'hapusandarah' => '34994-4',
        'kptt' => '3173-2',
        'ppt' => '5902-2',
        'waktupembekuanct' => '3183-1',
        'calcium' => '17861-6',
        'serumcreatinin' => '2160-0',
        'ureumbun' => '3094-0',
        'uricacid' => '3084-1',
        'billirubintotal' => '1975-2',
        'gammagt' => '2324-2',
        'proteintotal' => '2885-2',
        'sgot' => '1920-8',
        'sgpt' => '1742-6',
        'glucosa2jampp' => '1521-4',
        'glucosapuasa' => '2345-7',
        'sewaktu' => '2345-7',
        'hba1c' => '4548-4',
        'ft4freet4' => '3024-7',
        't3' => '3053-6',
        't4' => '3026-2',
        'tf3freet3' => '3051-0',
        'igmsalmonellatubextf' => '17566-1',
        'cholesterolhdl' => '2085-9',
        'cholesterolldl' => '2089-1',
        'cholesteroltotal' => '2093-3',
        'mca' => '12776-1',
        'psa' => '2857-1',
        'hb' => '718-7',
        'kalium' => '6298-4',
        'natrium' => '2947-0',
        'tshs' => '11579-0',
        'anatest' => '5047-6',
        'hbsag' => '5195-3',
        'afp' => '1834-1',
        'ca125' => '10334-1',
        'cea' => '2039-6',
        'lipidtotal' => '100898-6',
    ];

    /** @var array<string, string> nama dasar parameter ternormalisasi => kode LOINC */
    private const OVERRIDE_PARAM = [
        'hemoglobin' => '718-7',
        'lekosit' => '6690-2',
        'led' => '30341-2',
        'hct' => '4544-3',
        'trombosit' => '777-3',
        'eosinofil' => '713-8',
        'eosinofiil' => '713-8',
        'basofil' => '706-2',
        'neutrofil' => '770-8',
        'limfosit' => '736-9',
        'monosit' => '5905-5',
        'golongandarah' => '883-9',
        'kptt' => '3173-2',
        'ppt' => '5902-2',
        'waktupembekuanct' => '3183-1',
        'calcium' => '17861-6',
        'serumcreatinin' => '2160-0',
        'ureum' => '3094-0',
        'uricacid' => '3084-1',
        'billirubintotal' => '1975-2',
        'billirubindirect' => '1968-7',
        'billirubinindirect' => '1971-1',
        'gammagt' => '2324-2',
        'proteintotal' => '2885-2',
        'sgot' => '1920-8',
        'sgpt' => '1742-6',
        'glucosa2jampp' => '1521-4',
        'glucosapuasa' => '2345-7',
        'sewaktu' => '2345-7',
        'hba1c' => '4548-4',
        'ft4freet4' => '3024-7',
        't3' => '3053-6',
        't4' => '3026-2',
        'tf3freet3' => '3051-0',
        'hbsag' => '5195-3',
        'antihbsagtiter' => '32019-2',
        'igmsalmonellatubextf' => '17566-1',
        'hdlcholesterol' => '2085-9',
        'ldlcholesterol' => '2089-1',
        'cholesteroltotal' => '2093-3',
        'mca' => '12776-1',
        'psa' => '2857-1',
        'kalium' => '6298-4',
        'natrium' => '2947-0',
        'tshs' => '11579-0',
        'anatest' => '5047-6',
        'afp' => '1834-1',
        'ca125' => '10334-1',
        'cea' => '2039-6',
        'warna' => '9397-1',
    ];

    /**
     * @return array<string, mixed>
     */
    public function petakan(bool $dryRun): array
    {
        $kandidat = $this->poolKandidat();

        $laporan = [
            'panel' => ['diperbarui' => 0, 'sama' => 0],
            'parameter' => ['diperbarui' => 0, 'sama' => 0],
            'ambigu' => [],
            'tanpa_kandidat' => [],
            'rincian' => [],
        ];
        $updates = [];

        foreach (PemeriksaanLab::query()->orderBy('bidang')->orderBy('nama')->get(['id', 'kode', 'nama', 'kode_loinc', 'nama_loinc']) as $panel) {
            $hasil = $this->pilih($panel->nama, $panel->nama, 'panel', null, $kandidat);
            $this->prosesHasil($hasil, 'panel', $panel->kode, $panel, $laporan, $updates);
        }

        foreach (ParameterLab::query()->orderBy('nama_parameter')->get(['id', 'nama_parameter', 'satuan', 'satuan_ucum', 'jenis_nilai', 'kode_loinc', 'nama_loinc']) as $param) {
            $hasil = $this->pilih($param->nama_parameter, $this->namaDasar($param->nama_parameter), 'parameter', $param, $kandidat);
            $this->prosesHasil($hasil, 'parameter', $param->nama_parameter, $param, $laporan, $updates);
        }

        if (! $dryRun && $updates !== []) {
            DB::transaction(function () use ($updates) {
                foreach ($updates as $update) {
                    $model = $update['model'];
                    $model::whereKey($update['id'])->update([
                        'kode_loinc' => $update['kode_loinc'],
                        'nama_loinc' => $update['nama_loinc'],
                    ]);
                }
            });
        }

        $laporan['ambigu'] = array_values($laporan['ambigu']);
        $laporan['tanpa_kandidat'] = array_values(array_unique($laporan['tanpa_kandidat']));

        return $laporan;
    }

    /**
     * @return Collection<int, LoincLab>
     */
    private function poolKandidat(): Collection
    {
        return LoincLab::query()->loinc()->get([
            'code', 'nama_pemeriksaan', 'display', 'component', 'permintaan_hasil', 'satuan', 'unit_of_measure', 'scale',
        ]);
    }

    /**
     * @param  Collection<int, LoincLab>  $pool
     * @return array{tindakan: string, kode: ?string, nama: ?string, kandidat: array<int, string>}
     */
    private function pilih(string $namaPenuh, string $namaDasar, string $scope, ?ParameterLab $param, Collection $pool): array
    {
        $overrideCode = $scope === 'panel'
            ? (self::OVERRIDE_PANEL[$this->normKey($namaDasar)] ?? null)
            : (self::OVERRIDE_PARAM[$this->normKey($namaDasar)] ?? null);

        if ($overrideCode !== null) {
            $target = $pool->firstWhere('code', $overrideCode);
            if ($target !== null && $this->cocokScope((string) $target->permintaan_hasil, $scope)) {
                return ['tindakan' => 'pilih', 'kode' => $overrideCode, 'nama' => $target->nama_pemeriksaan, 'kandidat' => [$overrideCode]];
            }
        }

        $bernilai = [];
        foreach ($pool as $cand) {
            if (! $this->cocokScope((string) $cand->permintaan_hasil, $scope)) {
                continue;
            }
            $skor = $this->skor($namaPenuh, $namaDasar, $cand, $param);
            if ($skor > 0) {
                $bernilai[] = ['skor' => $skor, 'cand' => $cand];
            }
        }
        usort($bernilai, fn ($a, $b) => $b['skor'] <=> $a['skor']);

        if ($bernilai === []) {
            return ['tindakan' => 'tanpa', 'kode' => null, 'nama' => null, 'kandidat' => []];
        }

        $teratas = $bernilai[0];
        $kedua = $bernilai[1]['skor'] ?? 0;
        if ($teratas['skor'] >= 90 && $teratas['skor'] - $kedua >= 10) {
            return [
                'tindakan' => 'pilih',
                'kode' => $teratas['cand']->code,
                'nama' => $teratas['cand']->nama_pemeriksaan,
                'kandidat' => [$teratas['cand']->code],
            ];
        }

        return [
            'tindakan' => 'ambigu',
            'kode' => null,
            'nama' => null,
            'kandidat' => array_map(fn ($item) => $item['cand']->code, array_slice($bernilai, 0, 3)),
        ];
    }

    private function skor(string $namaPenuh, string $namaDasar, LoincLab $cand, ?ParameterLab $param): int
    {
        $tF = $this->normKey($namaPenuh);
        $tB = $this->normKey($namaDasar);
        $nNama = $this->normKey((string) $cand->nama_pemeriksaan);
        $nDisplay = $this->normKey((string) $cand->display);
        $nComp = $this->normKey((string) $cand->component);

        $skor = 0;
        if ($tF !== '' && ($tF === $nNama || $tB === $nNama)) {
            $skor = max($skor, 100);
        }
        if ($tF !== '' && ($tF === $nDisplay || $tB === $nDisplay)) {
            $skor = max($skor, 92);
        }
        if ($tF !== '' && ($tF === $nComp || $tB === $nComp)) {
            $skor = max($skor, 88);
        }
        if ($this->tokenSet($namaDasar) === $this->tokenSet((string) $cand->nama_pemeriksaan) && $this->tokenSet($namaDasar) !== []) {
            $skor = max($skor, 85);
        }
        foreach (array_unique([$tF, $tB]) as $t) {
            if (strlen($t) >= 4 && str_contains($nNama, $t)) {
                $skor = max($skor, 78);
            }
            if (strlen($t) >= 4 && str_contains($nDisplay, $t)) {
                $skor = max($skor, 70);
            }
            if (strlen($t) >= 4 && str_contains($nComp, $t)) {
                $skor = max($skor, 65);
            }
            if (strlen($nNama) >= 5 && str_contains($t, $nNama)) {
                $skor = max($skor, 72);
            }
        }

        $tokensTarget = $this->tokenSet($namaDasar);
        if (count($tokensTarget) >= 2) {
            $tokensCand = $this->tokenSet((string) $cand->nama_pemeriksaan.' '.(string) $cand->display.' '.(string) $cand->component);
            if (array_diff($tokensTarget, $tokensCand) === []) {
                $skor = max($skor, 62);
            }
        }

        if ($param !== null && $param->jenis_nilai === 'numerik') {
            $nilaiParam = $this->nilaiSatuanParam($param);
            if (in_array(strtolower(trim((string) $cand->satuan)), $nilaiParam, true)
                || in_array(strtolower(trim((string) $cand->unit_of_measure)), $nilaiParam, true)) {
                $skor += 10;
            }
            if (in_array($cand->scale, ['Qn', 'OrdQn'], true)) {
                $skor += 3;
            }
        }

        if ($param !== null && $param->jenis_nilai === 'kualitatif' && in_array($cand->scale, ['Nom', 'Ord'], true)) {
            $skor += 3;
        }

        return $skor;
    }

    /**
     * @return array<int, string>
     */
    private function nilaiSatuanParam(ParameterLab $param): array
    {
        return array_values(array_filter([
            strtolower(trim((string) $param->satuan_ucum)),
            strtolower(trim((string) $param->satuan)),
        ], fn ($v) => $v !== ''));
    }

    /**
     * @return array<int, string>
     */
    private function tokenSet(string $teks): array
    {
        $tokens = preg_split('/[^a-z0-9]+/', strtolower($teks)) ?: [];

        return array_values(array_unique(array_filter($tokens, fn ($t) => $t !== '')));
    }

    private function cocokScope(string $permintaanHasil, string $scope): bool
    {
        $ph = strtolower($permintaanHasil);

        return $scope === 'panel'
            ? str_contains($ph, 'permintaan')
            : str_contains($ph, 'hasil');
    }

    private function namaDasar(string $nama): string
    {
        $pos = strpos($nama, ' - ');
        if ($pos === false) {
            return $nama;
        }

        $grup = strtoupper((string) preg_replace('/\s+/', ' ', trim(substr($nama, 0, $pos))));
        $labelGrup = ['HITUNG JENIS', 'MAKROSKOPIS', 'MIKROSKOPIS', 'SISA MAKANAN', 'LAIN-LAIN', 'LAIN- LAIN', 'WIDAL'];

        return in_array($grup, $labelGrup, true) ? trim(substr($nama, $pos + 3)) : $nama;
    }

    private function normKey(string $nama): string
    {
        return (string) preg_replace('/[^a-z0-9]/', '', strtolower($nama));
    }

    /**
     * @param  array{tindakan: string, kode: ?string, nama: ?string, kandidat: array<int, string>}  $hasil
     * @param  array<string, mixed>  $laporan
     * @param  array<int, array<string, mixed>>  $updates
     */
    private function prosesHasil(array $hasil, string $scope, string $label, mixed $model, array &$laporan, array &$updates): void
    {
        if ($hasil['tindakan'] === 'tanpa') {
            $laporan['tanpa_kandidat'][] = $label;

            return;
        }

        if ($hasil['tindakan'] === 'ambigu') {
            $laporan['ambigu'][] = ['target' => $label, 'kandidat' => $hasil['kandidat']];

            return;
        }

        if ($model->kode_loinc === $hasil['kode'] && $model->nama_loinc === $hasil['nama']) {
            $laporan[$scope]['sama']++;

            return;
        }

        $laporan[$scope]['diperbarui']++;
        $laporan['rincian'][] = [
            'scope' => $scope,
            'target' => $label,
            'lama' => $model->kode_loinc,
            'baru' => $hasil['kode'],
        ];
        $updates[] = [
            'model' => $model::class,
            'id' => $model->getKey(),
            'kode_loinc' => $hasil['kode'],
            'nama_loinc' => $hasil['nama'],
        ];
    }
}
