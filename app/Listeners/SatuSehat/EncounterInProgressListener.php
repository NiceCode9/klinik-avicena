<?php

namespace App\Listeners\SatuSehat;

use App\Events\PemeriksaanDimulai;
use App\Jobs\SatuSehat\SatuSehatSyncJob;
use App\Services\SatuSehat\SinkronisasiService;
use Throwable;

class EncounterInProgressListener
{
    public function __construct(private SinkronisasiService $sinkronisasi) {}

    public function handle(PemeriksaanDimulai $event): void
    {
        try {
            $kunjungan = $event->pemeriksaan->kunjungan;
            $arrived = $this->sinkronisasi->cari('Encounter', 'POST', $kunjungan, 'arrived');

            if (! $arrived) {
                $arrived = $this->sinkronisasi->buat('Encounter', 'POST', $kunjungan, 'arrived');

                if ($arrived->status === 'menunggu') {
                    SatuSehatSyncJob::dispatch($arrived);
                }
            }

            $baris = $this->sinkronisasi->buat(
                'Encounter',
                'PUT',
                $kunjungan,
                'in-progress',
                [$arrived],
            );

            if ($baris->status === 'menunggu') {
                SatuSehatSyncJob::dispatch($baris);
            }
        } catch (Throwable $e) {
            report($e);
            $this->sinkronisasi->catatKegagalanListener($e, $event->pemeriksaan->kunjungan, 'Encounter');
        }
    }
}
