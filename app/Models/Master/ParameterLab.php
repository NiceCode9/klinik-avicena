<?php

namespace App\Models\Master;

use App\Models\Lab\Hasil;
use App\Models\ModelDasar;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ParameterLab extends ModelDasar
{
    use SoftDeletes;

    protected $table = 'mtr_parameter_lab';

    protected function casts(): array
    {
        return [
            'nilai_rujukan_min' => 'decimal:3',
            'nilai_rujukan_max' => 'decimal:3',
            'nilai_rujukan_min_perempuan' => 'decimal:3',
            'nilai_rujukan_max_perempuan' => 'decimal:3',
        ];
    }

    public function pemeriksaanLab(): BelongsToMany
    {
        return $this->belongsToMany(
            PemeriksaanLab::class,
            'mtr_pemeriksaan_lab_parameter',
            'parameter_lab_id',
            'pemeriksaan_lab_id',
        )->withPivot('urutan')->withTimestamps();
    }

    public function hasil(): HasMany
    {
        return $this->hasMany(Hasil::class, 'parameter_lab_id');
    }
}
