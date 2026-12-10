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

            $arrived = $this->sinkronisasi->cari('Encounter', 'POST', $kunjungan, 'arrived');

            if (! $arrived) {
                $arrived = $this->sinkronisasi->buat('Encounter', 'POST', $kunjungan, 'arrived');

                if ($arrived->status === 'menunggu') {
                    SatuSehatSyncJob::dispatch($arrived);
                }
            }

            $induk[] = $arrived;

            $inProgress = $this->sinkronisasi->cari('Encounter', 'PUT', $kunjungan, 'in-progress');

            if ($inProgress) {
                $induk[] = $inProgress;
            }

            $diagnosisIds = $event->pemeriksaan->diagnosis()->pluck('id');
            $kondisi = collect();

            if ($diagnosisIds->isNotEmpty()) {
                $kondisi = Sinkronisasi::where('jenis_resource', 'Condition')
                    ->where('referensi_tabel', 'erm_diagnosis')
                    ->where('aksi', 'POST')
                    ->whereIn('referensi_id', $diagnosisIds)
                    ->get();

                $induk = array_merge($induk, $kondisi->all());
            }

            $baris = $this->sinkronisasi->buat('Encounter', 'PUT', $kunjungan, 'finished', $induk);

            if ($baris->status === 'berhasil') {
                $baris->forceFill([
                    'status' => 'menunggu',
                    'pesan_galat' => null,
                ])->save();
            }

            $conditionLengkap = $diagnosisIds->isEmpty()
                || $kondisi->pluck('referensi_id')->unique()->count() >= $diagnosisIds->unique()->count();

            if ($conditionLengkap && $baris->status === 'menunggu') {
                SatuSehatSyncJob::dispatch($baris);
            }
        } catch (Throwable $e) {
            report($e);
            $this->sinkronisasi->catatKegagalanListener($e, $event->pemeriksaan->kunjungan, 'Encounter');
        }
    }
}
