<?php

namespace App\Models\Rad;

use App\Models\ModelDasar;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Lampiran extends ModelDasar
{
    protected $table = 'rad_lampiran';

    protected function casts(): array
    {
        return [
            'ukuran' => 'integer',
        ];
    }

    public function permintaanDetail(): BelongsTo
    {
        return $this->belongsTo(PermintaanDetail::class, 'permintaan_detail_id');
    }

    public function pengunggah(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diunggah_oleh');
    }
}
