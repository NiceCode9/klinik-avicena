<?php

namespace App\Jobs\SatuSehat;

use App\Models\Master\Dokter;
use App\Models\Master\Lokasi;
use App\Models\Master\Nakes;
use App\Models\Master\Pasien;
use App\Models\Master\Poli;
use App\Services\SatuSehat\HasilKirim;
use App\Services\SatuSehat\IhsService;
use App\Services\SatuSehat\PemetaanService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Throwable;

class CariIhsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $backoff = 60;

    public function __construct(
        public string $kategori,
        public int $id,
        public int $penggunaId,
    ) {
        $this->onQueue('satusehat');
    }

    public function handle(PemetaanService $pemetaan, IhsService $ihs): void
    {
        try {
            $model = $pemetaan->model($this->kategori, $this->id);

            if ($model === null) {
                $this->simpanHasil(false, 'Data IHS tidak ditemukan.');

                return;
            }

            $hasil = match ($this->kategori) {
                'pasien' => $model instanceof Pasien ? $ihs->pasien($model) : null,
                'dokter' => $model instanceof Dokter ? $ihs->dokter($model) : null,
                'nakes' => $model instanceof Nakes ? $ihs->nakes($model) : null,
                'poli' => $model instanceof Poli ? $ihs->lokasi($model) : null,
                'lokasi' => $model instanceof Lokasi ? $ihs->lokasi($model) : null,
                default => null,
            };

            if (! $hasil instanceof HasilKirim) {
                $this->simpanHasil(false, 'Kategori IHS tidak dikenal.');

                return;
            }

            if (! $hasil->berhasil) {
                $this->simpanHasil(false, $hasil->pesan ?? 'Gagal memproses IHS.');

                return;
            }

            $pesan = in_array($this->kategori, ['poli', 'lokasi'], true)
                ? 'IHS Location berhasil diverifikasi.'
                : 'IHS berhasil disimpan.';

            $this->simpanHasil(true, $pesan);
        } finally {
            Cache::forget($this->kunciProses());
        }
    }

    public function failed(?Throwable $e): void
    {
        $this->simpanHasil(false, 'Pencarian IHS gagal diproses. Periksa log aplikasi.');
    }

    private function simpanHasil(bool $berhasil, string $pesan): void
    {
        Cache::put($this->kunciHasil(), [
            'berhasil' => $berhasil,
            'pesan' => $pesan,
        ], now()->addMinutes(10));
    }

    private function kunciHasil(): string
    {
        return 'ihs_hasil:'.$this->penggunaId;
    }

    private function kunciProses(): string
    {
        return 'ihs_proses:'.$this->penggunaId;
    }
}
