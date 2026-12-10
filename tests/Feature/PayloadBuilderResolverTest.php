<?php

use App\Models\SatuSehat\Sinkronisasi;
use App\Services\SatuSehat\Payload\CompositionPayloadBuilder;
use App\Services\SatuSehat\Payload\ConditionPayloadBuilder;
use App\Services\SatuSehat\Payload\EncounterPayloadBuilder;
use App\Services\SatuSehat\Payload\ObservationPayloadBuilder;
use App\Services\SatuSehat\Payload\ServiceRequestPayloadBuilder;
use App\Services\SatuSehat\Payload\SpecimenPayloadBuilder;
use App\Services\SatuSehat\PayloadBuilderResolver;
use App\Services\SatuSehat\PayloadTidakTersediaException;
use App\Services\SatuSehat\PrasyaratBelumLengkapException;

test('resolver memilih builder bawaan per resource', function () {
    $resolver = PayloadBuilderResolver::bawaan();

    expect($resolver->untuk('Encounter'))->toBeInstanceOf(EncounterPayloadBuilder::class)
        ->and($resolver->untuk('Condition'))->toBeInstanceOf(ConditionPayloadBuilder::class)
        ->and($resolver->untuk('Observation'))->toBeInstanceOf(ObservationPayloadBuilder::class)
        ->and($resolver->untuk('ServiceRequest'))->toBeInstanceOf(ServiceRequestPayloadBuilder::class)
        ->and($resolver->untuk('Specimen'))->toBeInstanceOf(SpecimenPayloadBuilder::class)
        ->and($resolver->untuk('Composition'))->toBeInstanceOf(CompositionPayloadBuilder::class);
});

test('resource tanpa builder ditolak permanen', function () {
    $resolver = PayloadBuilderResolver::bawaan();

    expect(fn () => $resolver->untuk('Medication'))
        ->toThrow(PayloadTidakTersediaException::class, 'Payload Medication belum didukung.');
});

test('builder Composition menolak referensi selain kunjungan', function () {
    $baris = new Sinkronisasi(['jenis_resource' => 'Composition', 'referensi_tabel' => 'lab_hasil', 'referensi_id' => 1]);

    expect(fn () => (new CompositionPayloadBuilder)->bangun($baris))
        ->toThrow(PrasyaratBelumLengkapException::class, 'harus kunjungan');
});
