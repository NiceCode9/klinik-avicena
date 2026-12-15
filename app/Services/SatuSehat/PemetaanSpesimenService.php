<?php

namespace App\Services\SatuSehat;

use App\Models\Master\PemeriksaanLab;
use App\Models\Master\Snomed;
use Illuminate\Support\Facades\DB;

/**
 * Memetakan specimen SNOMED per bidang/override panel (tabel usulan di
 * docs/superpowers/specs/2026-12-15-snomed-mapping-lab-design.md).
 */
class PemetaanSpesimenService
{
    /** @var array<string, array{0: string, 1: string}> bidang => [concept_id, term acuan] */
    private const PETA_BIDANG = [
        'HEMATOLOGI' => ['119297000', 'Blood specimen'],
        'ELEKTROLIT' => ['119364003', 'Serum specimen'],
        'FAAL GINJAL' => ['119364003', 'Serum specimen'],
        'TEST FUNGSI HATI' => ['119364003', 'Serum specimen'],
        'GULA DARAH' => ['119364003', 'Serum specimen'],
        'ENDOKRINOLOGI / HORMON' => ['119364003', 'Serum specimen'],
        'IMUNO SEROLOGI' => ['119364003', 'Serum specimen'],
        'LEMAK' => ['119364003', 'Serum specimen'],
        'PENANDA TUMOR' => ['119364003', 'Serum specimen'],
        'FAECES' => ['119339001', 'Stool specimen'],
    ];

    /** @var array<string, array{0: string, 1: string}> nama panel ternormalisasi => [concept_id, term acuan] */
    private const OVERRIDE_PANEL = [
        'hapusandarah' => ['122551003', 'Peripheral blood specimen'],
        'hba1c' => ['119297000', 'Blood specimen'],
    ];

    /**
     * @return array{diperbarui: int, sama: int, tanpa_peta: array<int, string>, konsep_hilang: array<int, string>, rincian: array<int, array{kode: string, lama: ?string, baru: string}>}
     */
    public function petakan(bool $dryRun): array
    {
        $targetIds = collect(self::PETA_BIDANG)
            ->merge(collect(self::OVERRIDE_PANEL))
            ->map(fn ($target) => $target[0])
            ->unique()
            ->values()
            ->all();

        $terms = $this->termPilihan($targetIds);

        $diperbarui = 0;
        $sama = 0;
        $tanpaPeta = [];
        $konsepHilang = [];
        $rincian = [];
        $updates = [];

        $panels = PemeriksaanLab::query()
            ->orderBy('bidang')
            ->orderBy('nama')
            ->get(['id', 'kode', 'nama', 'bidang', 'kode_spesimen', 'nama_spesimen']);

        foreach ($panels as $panel) {
            $target = self::OVERRIDE_PANEL[$this->normKey($panel->nama)]
                ?? self::PETA_BIDANG[strtoupper(trim((string) $panel->bidang))]
                ?? null;

            if ($target === null) {
                $tanpaPeta[] = $panel->kode;

                continue;
            }

            [$conceptId, $termAcuan] = $target;
            if (! isset($terms[$conceptId])) {
                $konsepHilang[$conceptId] = true;

                continue;
            }

            $term = $terms[$conceptId];
            if ($panel->kode_spesimen === $conceptId && $panel->nama_spesimen === $term) {
                $sama++;

                continue;
            }

            $diperbarui++;
            $rincian[] = ['kode' => $panel->kode, 'lama' => $panel->kode_spesimen, 'baru' => $conceptId];
            $updates[] = ['id' => $panel->id, 'kode_spesimen' => $conceptId, 'nama_spesimen' => $term];
        }

        if (! $dryRun && $updates !== []) {
            DB::transaction(function () use ($updates) {
                foreach ($updates as $update) {
                    PemeriksaanLab::whereKey($update['id'])->update([
                        'kode_spesimen' => $update['kode_spesimen'],
                        'nama_spesimen' => $update['nama_spesimen'],
                    ]);
                }
            });
        }

        $konsepHilang = array_keys($konsepHilang);
        sort($konsepHilang);

        return [
            'diperbarui' => $diperbarui,
            'sama' => $sama,
            'tanpa_peta' => $tanpaPeta,
            'konsep_hilang' => $konsepHilang,
            'rincian' => $rincian,
        ];
    }

    /**
     * Term pilihan per concept_id: utamakan term acuan dari peta, fallback term pertama.
     *
     * @param  array<int, string>  $conceptIds
     * @return array<string, string>
     */
    private function termPilihan(array $conceptIds): array
    {
        $acuan = [];
        foreach (array_merge(self::PETA_BIDANG, self::OVERRIDE_PANEL) as [$conceptId, $term]) {
            $acuan[$conceptId] = $term;
        }

        $hasil = [];
        foreach (Snomed::whereIn('concept_id', $conceptIds)->orderBy('id')->get(['concept_id', 'term']) as $row) {
            if (! isset($hasil[$row->concept_id]) || $row->term === ($acuan[$row->concept_id] ?? null)) {
                $hasil[$row->concept_id] = $row->term;
            }
        }

        return $hasil;
    }

    private function normKey(string $nama): string
    {
        return (string) preg_replace('/[^a-z0-9]/', '', strtolower($nama));
    }
}
