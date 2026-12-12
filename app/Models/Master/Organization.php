<?php

namespace App\Models\Master;

use App\Models\ModelDasar;

class Organization extends ModelDasar
{
    protected $table = 'mtr_organization';

    protected function casts(): array
    {
        return [
            'aktif' => 'boolean',
        ];
    }
}
