<?php

namespace App\Services\SatuSehat\Payload;

use App\Models\SatuSehat\Sinkronisasi;
use App\Services\SatuSehat\PayloadBuilder;
use App\Services\SatuSehat\PayloadTidakTersediaException;

class ConditionPayloadBuilder implements PayloadBuilder
{
    public function bangun(Sinkronisasi $baris): array
    {
        throw new PayloadTidakTersediaException('Payload Condition belum diimplementasikan.');
    }
}
