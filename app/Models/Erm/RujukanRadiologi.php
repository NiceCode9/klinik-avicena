<?php

namespace App\Models\Erm;

use App\Models\Master\Dokter;
use App\Models\ModelDasar;
use App\Models\Rad\Permintaan;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RujukanRadiologi extends ModelDasar
{
    protected $table = 'erm_rujukan_radiologi';

    public function pemeriksaan(): BelongsTo
    {
        return $this->belongsTo(Pemeriksaan::class, 'pemeriksaan_id');
    }

    public function dokter(): BelongsTo
    {
        return $this->belongsTo(Dokter::class, 'dokter_id');
    }

    public function rujukanRadiologiDetail(): HasMany
    {
        return $this->hasMany(RujukanRadiologiDetail::class, 'rujukan_radiologi_id');
    }

    public function permintaan(): HasMany
    {
        return $this->hasMany(Permintaan::class, 'rujukan_radiologi_id');
    }
}
