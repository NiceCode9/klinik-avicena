<?php

namespace App\Listeners\SatuSehat;

use App\Events\LabDiminta;
use App\Jobs\SatuSehat\SatuSehatSyncJob;
use App\Models\Erm\RujukanLab;
use App\Models\Lab\Permintaan;
use App\Services\SatuSehat\SinkronisasiService;
use Illuminate\Database\Eloquent\Model;
use Throwable;

class ServiceRequestLabListener
{
    public function __construct(private SinkronisasiService $sinkronisasi) {}

    public function handle(LabDiminta $event): void
    {
        try {
            $permintaan = $this->permintaan($event->sumber);

            if (! $permintaan) {
                return;
            }

            $encounter = $this->sinkronisasi->pastikanEncounterArrived($permintaan->kunjungan);

            foreach ($permintaan->permintaanDetail()->get() as $detail) {
                $baris = $this->sinkronisasi->buat(
                    'ServiceRequest',
                    'POST',
                    $detail,
                    'lab-'.$detail->pemeriksaan_lab_id,
                    [$encounter],
                );

                if ($baris->status === 'menunggu') {
                    SatuSehatSyncJob::dispatch($baris);
                }
            }
        } catch (Throwable $e) {
            report($e);
            $this->sinkronisasi->catatKegagalanListener(
                $e,
                $event->sumber instanceof Model ? $event->sumber : null,
                'ServiceRequest',
            );
        }
    }

    private function permintaan(mixed $sumber): ?Permintaan
    {
        if ($sumber instanceof Permintaan) {
            return $sumber;
        }

        if ($sumber instanceof RujukanLab) {
            return $sumber->permintaan()->latest('id')->first();
        }

        return null;
    }
}
