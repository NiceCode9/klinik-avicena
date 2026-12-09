<?php

namespace App\Services\SatuSehat\Payload;

use App\Models\SatuSehat\Sinkronisasi;
use App\Services\SatuSehat\PayloadBuilder;
use App\Services\SatuSehat\PayloadTidakTersediaException;

class SpecimenPayloadBuilder implements PayloadBuilder
{
    public function bangun(Sinkronisasi $baris): array
    {
        throw new PayloadTidakTersediaException('Payload Specimen belum diimplementasikan.');
    }
}
