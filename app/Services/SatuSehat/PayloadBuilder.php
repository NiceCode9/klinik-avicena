<?php

namespace App\Services\SatuSehat;

use App\Models\SatuSehat\Sinkronisasi;

interface PayloadBuilder
{
    /**
     * @return array<string, mixed>
     */
    public function bangun(Sinkronisasi $baris): array;
}
