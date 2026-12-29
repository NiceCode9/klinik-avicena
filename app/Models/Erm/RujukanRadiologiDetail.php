<?php

namespace App\Models\Erm;

use App\Models\Master\Radiologi;
use App\Models\ModelDasar;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RujukanRadiologiDetail extends ModelDasar
{
    protected $table = 'erm_rujukan_radiologi_detail';

    public function rujukanRadiologi(): BelongsTo
    {
        return $this->belongsTo(RujukanRadiologi::class, 'rujukan_radiologi_id');
    }

    public function radiologi(): BelongsTo
    {
        return $this->belongsTo(Radiologi::class, 'radiologi_id');
    }
}
