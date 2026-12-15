<?php

namespace App\Models\Master;

use App\Models\ModelDasar;
use Illuminate\Database\Eloquent\Builder;

class LoincLab extends ModelDasar
{
    protected $table = 'mtr_loinc_lab';

    /** code_of_system resmi LOINC; baris lain di tabel ini adalah examination Kemkes. */
    public const CODE_SYSTEM_LOINC = 'http://loinc.org';

    public function scopeLoinc(Builder $query): Builder
    {
        return $query->where('code_of_system', self::CODE_SYSTEM_LOINC);
    }
}
