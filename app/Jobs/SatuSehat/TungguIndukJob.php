<?php

namespace App\Jobs\SatuSehat;

use App\Models\SatuSehat\Sinkronisasi;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Penjadwal tunggu: tidak mengirim apa pun, hanya memasukkan ulang job
 * sinkronisasi setelah jeda. Dipakai agar menunggu induk tidak menghabiskan
 * jatah percobaan queue SatuSehatSyncJob dan tidak membuat failed_jobs palsu.
 */
class TungguIndukJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $uniqueFor = 3600;

    public function __construct(public Sinkronisasi $sinkronisasi)
    {
        $this->onQueue('satusehat');
    }

    public function uniqueId(): string
    {
        return (string) $this->sinkronisasi->getKey();
    }

    public function handle(): void
    {
        $baris = $this->sinkronisasi->fresh();

        if ($baris && $baris->status === 'menunggu') {
            SatuSehatSyncJob::dispatch($baris);
        }
    }
}
