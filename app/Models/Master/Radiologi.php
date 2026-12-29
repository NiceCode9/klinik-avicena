<?php

namespace App\Models\Master;

use App\Models\ModelDasar;
use App\Models\Rad\PermintaanDetail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Radiologi extends ModelDasar
{
    use HasFactory, SoftDeletes;

    protected $table = 'mtr_radiologi';

    protected function casts(): array
    {
        return [
            'harga_umum' => 'decimal:2',
            'harga_bpjs' => 'decimal:2',
            'aktif' => 'boolean',
        ];
    }

    public function permintaanDetail(): HasMany
    {
        return $this->hasMany(PermintaanDetail::class, 'radiologi_id');
    }
}
