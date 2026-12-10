<?php

namespace App\Listeners\SatuSehat;

use App\Events\KunjunganDidaftarkan;
use App\Jobs\SatuSehat\SatuSehatSyncJob;
use App\Services\SatuSehat\SinkronisasiService;
use Throwable;

class EncounterArrivedListener
{
    public function __construct(private SinkronisasiService $sinkronisasi) {}

    public function handle(KunjunganDidaftarkan $event): void
    {
        try {
            $baris = $this->sinkronisasi->buat('Encounter', 'POST', $event->kunjungan, 'arrived');

            if ($baris->status === 'menunggu') {
                SatuSehatSyncJob::dispatch($baris);
            }
        } catch (Throwable $e) {
            report($e);
            $this->sinkronisasi->catatKegagalanListener($e, $event->kunjungan, 'Encounter');
        }
    }
}
