<?php

namespace App\Models\Rad;

use App\Models\Erm\RujukanRadiologi;
use App\Models\Master\Dokter;
use App\Models\ModelDasar;
use App\Models\Registrasi\Antrean;
use App\Models\Registrasi\Kunjungan;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class Permintaan extends ModelDasar
{
    use HasFactory;

    protected $table = 'rad_permintaan';

    protected function casts(): array
    {
        return [
            'dikunci' => 'boolean',
            'dikunci_pada' => 'datetime',
        ];
    }

    public function kunjungan(): BelongsTo
    {
        return $this->belongsTo(Kunjungan::class, 'kunjungan_id');
    }

    public function antrean(): BelongsTo
    {
        return $this->belongsTo(Antrean::class, 'antrean_id');
    }

    public function rujukanRadiologi(): BelongsTo
    {
        return $this->belongsTo(RujukanRadiologi::class, 'rujukan_radiologi_id');
    }

    public function dokter(): BelongsTo
    {
        return $this->belongsTo(Dokter::class, 'dokter_id');
    }

    public function petugas(): BelongsTo
    {
        return $this->belongsTo(User::class, 'petugas_id');
    }

    public function permintaanDetail(): HasMany
    {
        return $this->hasMany(PermintaanDetail::class, 'permintaan_id');
    }

    public function lampiran(): HasManyThrough
    {
        return $this->hasManyThrough(
            Lampiran::class,
            PermintaanDetail::class,
            'permintaan_id',
            'permintaan_detail_id',
            'id',
            'id',
        );
    }
}
