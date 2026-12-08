<?php

namespace App\Models\Master;

use App\Models\ModelDasar;
use Illuminate\Database\Eloquent\Builder;

class Terminologi extends ModelDasar
{
    protected $table = 'mtr_terminologi';

    /** Label pilihan kolom `sistem` (ENUM di DB). */
    public const SISTEM = [
        'kfa' => 'KFA',
        'loinc' => 'LOINC',
        'snomed' => 'SNOMED CT',
        'ucum' => 'UCUM',
    ];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'aktif' => 'boolean',
        ];
    }

    public function scopeAktif(Builder $query): Builder
    {
        return $query->where('aktif', true);
    }
}
