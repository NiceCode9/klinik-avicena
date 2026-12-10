<?php

namespace App\Listeners\SatuSehat;

use App\Events\TtvDisimpan;
use App\Jobs\SatuSehat\SatuSehatSyncJob;
use App\Services\SatuSehat\SinkronisasiService;
use Throwable;

class ObservationTtvListener
{
    public function __construct(private SinkronisasiService $sinkronisasi) {}

    public function handle(TtvDisimpan $event): void
    {
        try {
            $ttv = $event->ttv;

            if (! $ttv->kunjungan) {
                return;
            }

            $encounter = $this->sinkronisasi->pastikanEncounterArrived($ttv->kunjungan);
            $konfigurasi = config('satusehat.ttv', []);

            foreach ($konfigurasi as $subKunci => $item) {
                if (! is_array($item)) {
                    continue;
                }

                if ($subKunci === 'tekanan_darah') {
                    if (blank($ttv->tekanan_darah_sistolik) || blank($ttv->tekanan_darah_diastolik)) {
                        continue;
                    }
                } elseif (blank($ttv->{$item['field']})) {
                    continue;
                }

                $baris = $this->sinkronisasi->buat(
                    'Observation',
                    'POST',
                    $ttv,
                    $subKunci,
                    [$encounter],
                );

                if ($baris->status === 'menunggu') {
                    SatuSehatSyncJob::dispatch($baris);
                }
            }
        } catch (Throwable $e) {
            report($e);
            $this->sinkronisasi->catatKegagalanListener($e, $event->ttv, 'Observation');
        }
    }
}
