<?php

namespace App\Listeners\SatuSehat;

use App\Events\KunjunganSelesai;
use App\Jobs\SatuSehat\SatuSehatSyncJob;
use App\Services\SatuSehat\Payload\CompositionPayloadBuilder;
use App\Services\SatuSehat\SinkronisasiService;
use Throwable;

class CompositionListener
{
    public function __construct(
        private SinkronisasiService $sinkronisasi,
        private CompositionPayloadBuilder $pembuat,
    ) {}

    public function handle(KunjunganSelesai $event): void
    {
        try {
            $kunjungan = $event->kunjungan;

            if ($kunjungan->jenis_kunjungan !== 'poli') {
                return;
            }

            $finished = $this->sinkronisasi->cari('Encounter', 'PUT', $kunjungan, 'finished');

            if (! $finished) {
                return;
            }

            $induk = $this->pembuat->barisTerkait($kunjungan)->push($finished)->all();

            $baris = $this->sinkronisasi->buat('Composition', 'POST', $kunjungan, '', $induk);

            if ($baris->status === 'menunggu') {
                SatuSehatSyncJob::dispatch($baris);
            }
        } catch (Throwable $e) {
            report($e);
            $this->sinkronisasi->catatKegagalanListener($e, $event->kunjungan, 'Composition');
        }
    }
}
