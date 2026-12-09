<?php

namespace App\Services\SatuSehat;

use App\Services\SatuSehat\Payload\CompositionPayloadBuilder;
use App\Services\SatuSehat\Payload\ConditionPayloadBuilder;
use App\Services\SatuSehat\Payload\EncounterPayloadBuilder;
use App\Services\SatuSehat\Payload\ObservationPayloadBuilder;
use App\Services\SatuSehat\Payload\ServiceRequestPayloadBuilder;
use App\Services\SatuSehat\Payload\SpecimenPayloadBuilder;

class PayloadBuilderResolver
{
    /**
     * @param  array<string, PayloadBuilder>  $pembuat
     */
    public function __construct(private array $pembuat = []) {}

    public static function bawaan(): self
    {
        return new self([
            'Encounter' => app(EncounterPayloadBuilder::class),
            'Condition' => app(ConditionPayloadBuilder::class),
            'Observation' => app(ObservationPayloadBuilder::class),
            'ServiceRequest' => app(ServiceRequestPayloadBuilder::class),
            'Specimen' => app(SpecimenPayloadBuilder::class),
            'Composition' => app(CompositionPayloadBuilder::class),
        ]);
    }

    public function untuk(string $jenisResource): PayloadBuilder
    {
        return $this->pembuat[$jenisResource]
            ?? throw new PayloadTidakTersediaException("Payload {$jenisResource} belum didukung.");
    }
}
