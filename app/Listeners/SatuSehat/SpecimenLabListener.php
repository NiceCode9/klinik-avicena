<?php

namespace App\Listeners\SatuSehat;

use App\Events\SpesimenDiambil;
use App\Jobs\SatuSehat\SatuSehatSyncJob;
use App\Services\SatuSehat\SinkronisasiService;
use Throwable;

class SpecimenLabListener
{
    public function __construct(private SinkronisasiService $sinkronisasi) {}

    public function handle(SpesimenDiambil $event): void
    {
        try {
            $spesimen = $event->spesimen;

            if (! $spesimen->permintaan || ! in_array($spesimen->status, ['diambil', 'diterima'], true)) {
                return;
            }

            $encounter = $this->sinkronisasi->pastikanEncounterArrived($spesimen->permintaan->kunjungan);
            $induk = [$encounter];

            foreach ($spesimen->permintaanDetail()->get() as $detail) {
                $serviceRequest = $this->sinkronisasi->cari(
                    'ServiceRequest',
                    'POST',
                    $detail,
                    'lab-'.$detail->pemeriksaan_lab_id,
                );

                if (! $serviceRequest) {
                    $serviceRequest = $this->sinkronisasi->buat(
                        'ServiceRequest',
                        'POST',
                        $detail,
                        'lab-'.$detail->pemeriksaan_lab_id,
                        [$encounter],
                    );

                    if ($serviceRequest->status === 'menunggu') {
                        SatuSehatSyncJob::dispatch($serviceRequest);
                    }
                }

                $induk[] = $serviceRequest;
            }

            $baris = $this->sinkronisasi->buat('Specimen', 'POST', $spesimen, '', $induk);

            if ($baris->status === 'menunggu') {
                SatuSehatSyncJob::dispatch($baris);
            }
        } catch (Throwable $e) {
            report($e);
            $this->sinkronisasi->catatKegagalanListener($e, $event->spesimen, 'Specimen');
        }
    }
}
