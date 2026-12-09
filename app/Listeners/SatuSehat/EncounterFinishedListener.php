<?php

namespace App\Listeners\SatuSehat;

use App\Events\PemeriksaanSelesai;
use App\Jobs\SatuSehat\SatuSehatSyncJob;
use App\Models\SatuSehat\Sinkronisasi;
use App\Services\SatuSehat\SinkronisasiService;
use Throwable;

class EncounterFinishedListener
{
    public function __construct(private SinkronisasiService $sinkronisasi) {}

    public function handle(PemeriksaanSelesai $event): void
    {
        try {
            $kunjungan = $event->pemeriksaan->kunjungan;
            $induk = [];

            $inProgress = $this->sinkronisasi->cari('Encounter', 'PUT', $kunjungan, 'in-progress');

            if ($inProgress) {
                $induk[] = $inProgress;
            }

            $diagnosisIds = $event->pemeriksaan->diagnosis()->pluck('id');

            if ($diagnosisIds->isNotEmpty()) {
                $kondisi = Sinkronisasi::where('jenis_resource', 'Condition')
                    ->where('referensi_tabel', 'erm_diagnosis')
                    ->where('aksi', 'POST')
                    ->whereIn('referensi_id', $diagnosisIds)
                    ->get();

                $induk = array_merge($induk, $kondisi->all());
            }

            $baris = $this->sinkronisasi->buat('Encounter', 'PUT', $kunjungan, 'finished', $induk);

            if ($baris->status === 'menunggu') {
                SatuSehatSyncJob::dispatch($baris);
            }
        } catch (Throwable $e) {
            report($e);
        }
    }
}
