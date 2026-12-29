<?php

namespace App\Models\Master;

use App\Models\ModelDasar;
use Illuminate\Database\Eloquent\Factories\HasFactory;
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
}
