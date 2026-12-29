<?php

namespace App\Models\Rad;

use App\Models\Master\Radiologi;
use App\Models\ModelDasar;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class PermintaanDetail extends ModelDasar
{
    protected $table = 'rad_permintaan_detail';

    protected function casts(): array
    {
        return [
            'tarif' => 'decimal:2',
        ];
    }

    public function permintaan(): BelongsTo
    {
        return $this->belongsTo(Permintaan::class, 'permintaan_id');
    }

    public function radiologi(): BelongsTo
    {
        return $this->belongsTo(Radiologi::class, 'radiologi_id');
    }

    public function hasil(): HasOne
    {
        return $this->hasOne(Hasil::class, 'permintaan_detail_id');
    }

    public function lampiran(): HasMany
    {
        return $this->hasMany(Lampiran::class, 'permintaan_detail_id');
    }
}
