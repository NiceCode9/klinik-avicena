<?php

namespace App\Models\SatuSehat;

use App\Models\ModelDasar;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Sinkronisasi extends ModelDasar
{
    protected $table = 'sts_sinkronisasi';

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'respons' => 'array',
            'terkirim_pada' => 'datetime',
        ];
    }

    public function bergantungPada(): BelongsToMany
    {
        return $this->belongsToMany(
            self::class,
            'sts_sinkronisasi_dependen',
            'sinkronisasi_id',
            'bergantung_pada_id',
        )->withTimestamps();
    }

    public function dependen(): BelongsToMany
    {
        return $this->belongsToMany(
            self::class,
            'sts_sinkronisasi_dependen',
            'bergantung_pada_id',
            'sinkronisasi_id',
        )->withTimestamps();
    }
}
