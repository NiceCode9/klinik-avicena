<?php

namespace App\Listeners\SatuSehat;

use App\Events\PemeriksaanSelesai;
use App\Jobs\SatuSehat\SatuSehatSyncJob;
use App\Services\SatuSehat\SinkronisasiService;
use Throwable;

class ConditionDiagnosisListener
{
    public function __construct(private SinkronisasiService $sinkronisasi) {}

    public function handle(PemeriksaanSelesai $event): void
    {
        try {
            $kunjungan = $event->pemeriksaan->kunjungan;
            $encounter = $this->sinkronisasi->cari('Encounter', 'POST', $kunjungan, 'arrived');

            if (! $encounter) {
                $encounter = $this->sinkronisasi->buat('Encounter', 'POST', $kunjungan, 'arrived');

                if ($encounter->status === 'menunggu') {
                    SatuSehatSyncJob::dispatch($encounter);
                }
            }

            foreach ($event->pemeriksaan->diagnosis()->get() as $diagnosis) {
                $baris = $this->sinkronisasi->buat(
                    'Condition',
                    'POST',
                    $diagnosis,
                    'diag-'.$diagnosis->id,
                    [$encounter],
                );

                if ($baris->status === 'menunggu') {
                    SatuSehatSyncJob::dispatch($baris);
                }
            }
        } catch (Throwable $e) {
            report($e);
            $this->sinkronisasi->catatKegagalanListener($e, $event->pemeriksaan, 'Condition');
        }
    }
}
