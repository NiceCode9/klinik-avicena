<?php

namespace App\Services\SatuSehat\Payload;

use App\Models\SatuSehat\Sinkronisasi;
use App\Services\SatuSehat\PayloadBuilder;
use App\Services\SatuSehat\PayloadTidakTersediaException;

class ObservationPayloadBuilder implements PayloadBuilder
{
    public function bangun(Sinkronisasi $baris): array
    {
        if ($baris->referensi_tabel === 'lab_hasil') {
            return app(ObservationLabPayloadBuilder::class)->bangun($baris);
        }

        if ($baris->referensi_tabel === 'reg_ttv') {
            return app(ObservationTtvPayloadBuilder::class)->bangun($baris);
        }

        throw new PayloadTidakTersediaException(
            "Payload Observation {$baris->referensi_tabel} belum diimplementasikan.",
        );
    }
}
