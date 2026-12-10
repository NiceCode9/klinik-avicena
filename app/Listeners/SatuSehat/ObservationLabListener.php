<?php

namespace App\Listeners\SatuSehat;

use App\Events\LabDikunci;
use App\Jobs\SatuSehat\SatuSehatSyncJob;
use App\Services\SatuSehat\SinkronisasiService;
use Throwable;

class ObservationLabListener
{
    public function __construct(private SinkronisasiService $sinkronisasi) {}

    public function handle(LabDikunci $event): void
    {
        try {
            $permintaan = $event->permintaan;
            $encounter = $this->sinkronisasi->pastikanEncounterArrived($permintaan->kunjungan);

            foreach ($permintaan->permintaanDetail()->with(['hasil', 'spesimen'])->get() as $detail) {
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

                $induk = [$serviceRequest];
                $spesimenModel = $detail->spesimen;

                if ($spesimenModel) {
                    $specimen = $this->sinkronisasi->cari('Specimen', 'POST', $spesimenModel);

                    if (! $specimen) {
                        $specimen = $this->sinkronisasi->buat(
                            'Specimen',
                            'POST',
                            $spesimenModel,
                            '',
                            [$encounter, $serviceRequest],
                        );

                        if ($specimen->status === 'menunggu') {
                            SatuSehatSyncJob::dispatch($specimen);
                        }
                    }

                    $induk[] = $specimen;
                }

                foreach ($detail->hasil as $hasil) {
                    $baris = $this->sinkronisasi->buat(
                        'Observation',
                        'POST',
                        $hasil,
                        (string) $hasil->id,
                        $induk,
                    );

                    if ($baris->status === 'menunggu') {
                        SatuSehatSyncJob::dispatch($baris);
                    }
                }
            }
        } catch (Throwable $e) {
            report($e);
            $this->sinkronisasi->catatKegagalanListener($e, $event->permintaan, 'Observation');
        }
    }
}
