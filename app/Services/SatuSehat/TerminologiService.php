<?php

namespace App\Services\SatuSehat;

use App\Models\Master\LoincLab;
use App\Models\Master\Snomed;
use Illuminate\Database\Eloquent\Builder;

class TerminologiService
{
    public const SISTEM = ['loinc', 'snomed', 'specimen'];

    /**
     * Query dasar tabel modal terminologi untuk Yajra DataTables server-side.
     * LOINC hanya baris code_of_system LOINC; specimen hanya konsep SNOMED
     * berterm "specimen"; urutan awal kode/konsep menaik.
     */
    public function query(string $sistem): Builder
    {
        if ($sistem === 'loinc') {
            return LoincLab::query()->loinc()->orderBy('code');
        }

        $query = Snomed::query()->orderBy('concept_id')->orderBy('term');

        return $sistem === 'specimen'
            ? $query->where('term', 'like', '%specimen%')
            : $query;
    }
}
