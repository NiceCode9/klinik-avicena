<?php

namespace App\Jobs\SatuSehat;

use App\Models\Erm\Diagnosis;
use App\Models\Registrasi\Kunjungan;
use App\Models\SatuSehat\Sinkronisasi;
use App\Services\SatuSehat\HasilKirim;
use App\Services\SatuSehat\PayloadBuilderResolver;
use App\Services\SatuSehat\PayloadTidakTersediaException;
use App\Services\SatuSehat\PrasyaratBelumLengkapException;
use App\Services\SatuSehat\SatuSehatClient;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use RuntimeException;
use Throwable;

class SatuSehatSyncJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 4;

    /** @var array<int, int> */
    public array $backoff = [60, 300, 900];

    public int $uniqueFor = 3600;

    public function __construct(public Sinkronisasi $sinkronisasi)
    {
        $this->onQueue('satusehat');
    }

    public function uniqueId(): string
    {
        return (string) $this->sinkronisasi->getKey();
    }

    public function handle(SatuSehatClient $client, PayloadBuilderResolver $pembuat): void
    {
        $baris = $this->sinkronisasi->fresh();

        if (! $baris) {
            return;
        }

        if ($baris->status === 'berhasil') {
            $this->simpanIhsDomain($baris, $baris->ihs_id);
            $this->lepasAnak($baris);

            return;
        }

        if ($baris->status !== 'menunggu') {
            return;
        }

        $induk = $baris->bergantungPada()->get();
        $menunggu = $induk->where('status', 'menunggu');

        if ($menunggu->isNotEmpty()) {
            TungguIndukJob::dispatch($baris)->delay(now()->addMinute());

            return;
        }

        $gagal = $induk->where('status', 'gagal');
        $composition = $baris->jenis_resource === 'Composition';

        if ($gagal->isNotEmpty() && ! $composition) {
            $this->tandaiGagal($baris, 'Induk gagal: '.$this->daftarInduk($gagal).'.');

            return;
        }

        if ($baris->jenis_resource === 'Encounter' && $baris->aksi === 'PUT' && blank($baris->ihs_id)) {
            $baris->ihs_id = Kunjungan::whereKey($baris->referensi_id)->value('ihs_encounter_id');

            if (filled($baris->ihs_id)) {
                $baris->save();
            }
        }

        if ($baris->aksi === 'PUT' && blank($baris->ihs_id)) {
            $this->tandaiGagal($baris, 'IHS ID belum tersedia untuk PUT.');

            return;
        }

        // Baris yang pernah berhasil lalu di-Re-sync punya ihs_id: kirim PUT, jangan POST ulang.
        $perluUpdate = $baris->aksi === 'PUT' || filled($baris->ihs_id);

        try {
            $pembangun = $pembuat->untuk($baris->jenis_resource);
            $baris->increment('jumlah_percobaan');
            $baris->refresh();
            $payload = $pembangun->bangun($baris);
        } catch (PrasyaratBelumLengkapException $e) {
            if ($baris->jenis_resource === 'ServiceRequest' && str_contains($e->getMessage(), 'performer')) {
                // Dokter lab belum ditetapkan: tunda, jangan gagalkan permanen.
                $baris->pesan_galat = $e->getMessage();
                $baris->save();
                TungguIndukJob::dispatch($baris)->delay(now()->addMinute());

                return;
            }

            $this->tandaiGagal($baris, $e->getMessage());

            return;
        } catch (PayloadTidakTersediaException $e) {
            $this->tandaiGagal($baris, $e->getMessage());

            return;
        }

        if ($perluUpdate && ! isset($payload['id'])) {
            $payload['id'] = $baris->ihs_id;
        }

        $baris->payload = $payload;
        $baris->save();

        $path = $perluUpdate
            ? $baris->jenis_resource.'/'.$baris->ihs_id
            : $baris->jenis_resource;

        $hasil = $perluUpdate
            ? $client->put($path, $payload)
            : $client->post($path, $payload);

        $baris->respons = $hasil->body;

        if (! $hasil->berhasil) {
            $baris->pesan_galat = $hasil->pesan;
            $baris->save();

            if ($hasil->klasifikasi === HasilKirim::SEMENTARA) {
                throw new RuntimeException('Gagal sementara mengirim SATUSEHAT.');
            }

            $this->tandaiGagal($baris, $hasil->pesan ?? 'Gagal permanen mengirim SATUSEHAT.');

            return;
        }

        if (blank($hasil->ihsId) && blank($baris->ihs_id)) {
            $this->tandaiGagal($baris, 'Respons SATUSEHAT tidak memuat IHS ID.');

            return;
        }

        $baris->status = 'berhasil';
        $baris->ihs_id = $hasil->ihsId ?? $baris->ihs_id;
        $baris->terkirim_pada = now();
        $baris->pesan_galat = $composition && $gagal->isNotEmpty()
            ? 'Induk gagal: '.$this->daftarInduk($gagal).'.'
            : null;
        $baris->save();

        if (filled($hasil->ihsId)) {
            $this->simpanIhsDomain($baris, $hasil->ihsId);
        }

        $this->lepasAnak($baris);
    }

    private function simpanIhsDomain(Sinkronisasi $baris, ?string $ihsId): void
    {
        if (blank($ihsId)) {
            return;
        }

        if ($baris->jenis_resource === 'Encounter' && $baris->sub_kunci === 'arrived') {
            Kunjungan::whereKey($baris->referensi_id)->update(['ihs_encounter_id' => $ihsId]);

            $baris->dependen()
                ->where('jenis_resource', 'Encounter')
                ->whereNull('ihs_id')
                ->update(['ihs_id' => $ihsId]);
        }

        if ($baris->jenis_resource === 'Condition' && $baris->referensi_tabel === 'erm_diagnosis') {
            Diagnosis::whereKey($baris->referensi_id)->update(['ihs_condition_id' => $ihsId]);
        }
    }

    public function failed(?Throwable $e = null): void
    {
        $baris = $this->sinkronisasi->fresh();

        if (! $baris || $baris->status !== 'menunggu') {
            return;
        }

        if ($baris->jumlah_percobaan === 0 && $baris->bergantungPada()->exists()) {
            TungguIndukJob::dispatch($baris)->delay(now()->addMinute());

            return;
        }

        $this->tandaiGagal($baris, $baris->pesan_galat ?: 'Job SATUSEHAT gagal saat mengirim.');
    }

    private function lepasAnak(Sinkronisasi $baris): void
    {
        $baris->dependen()
            ->where('status', 'menunggu')
            ->get()
            ->each(fn (Sinkronisasi $anak) => self::dispatch($anak));
    }

    private function tandaiGagal(Sinkronisasi $baris, ?string $pesan): void
    {
        $baris->forceFill([
            'status' => 'gagal',
            'pesan_galat' => $pesan ?: 'Gagal memproses SATUSEHAT.',
        ])->save();
    }

    /**
     * @param  Collection<int, Sinkronisasi>  $induk
     */
    private function daftarInduk(Collection $induk): string
    {
        return $induk
            ->map(function (Sinkronisasi $baris) {
                $kunci = $baris->jenis_resource.'#'.$baris->referensi_id;

                return filled($baris->sub_kunci) ? $kunci.'/'.$baris->sub_kunci : $kunci;
            })
            ->implode(', ');
    }
}
