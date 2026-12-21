<?php

namespace App\Services\SatuSehat;

use App\Jobs\SatuSehat\SatuSehatSyncJob;
use App\Models\Lab\Permintaan;
use App\Models\Registrasi\Kunjungan;
use App\Models\SatuSehat\Sinkronisasi;
use App\Models\Sys\LogAktivitas;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Throwable;

class SinkronisasiService
{
    /**
     * Pastikan baris Encounter arrived ada dan job-nya terjadwal.
     */
    public function pastikanEncounterArrived(Kunjungan $kunjungan): Sinkronisasi
    {
        $baris = $this->cari('Encounter', 'POST', $kunjungan, 'arrived');

        if ($baris) {
            return $baris;
        }

        $baris = $this->buat('Encounter', 'POST', $kunjungan, 'arrived');

        if ($baris->status === 'menunggu') {
            SatuSehatSyncJob::dispatch($baris);
        }

        return $baris;
    }

    /**
     * Cari baris sinkronisasi yang sudah ada.
     */
    public function cari(
        string $jenisResource,
        string $aksi,
        Model $referensi,
        string $subKunci = '',
    ): ?Sinkronisasi {
        return Sinkronisasi::query()->where([
            'jenis_resource' => $jenisResource,
            'aksi' => strtoupper($aksi),
            'referensi_tabel' => $referensi->getTable(),
            'referensi_id' => (int) $referensi->getKey(),
            'sub_kunci' => $subKunci,
        ])->first();
    }

    /**
     * Buat atau ambil baris sinkronisasi, lalu catat seluruh induknya.
     *
     * @param  array<int, Sinkronisasi|int>  $induk
     */
    public function buat(
        string $jenisResource,
        string $aksi,
        Model $referensi,
        string $subKunci = '',
        array $induk = [],
    ): Sinkronisasi {
        return DB::transaction(function () use ($jenisResource, $aksi, $referensi, $subKunci, $induk) {
            $baris = Sinkronisasi::query()->createOrFirst(
                [
                    'jenis_resource' => $jenisResource,
                    'aksi' => strtoupper($aksi),
                    'referensi_tabel' => $referensi->getTable(),
                    'referensi_id' => (int) $referensi->getKey(),
                    'sub_kunci' => $subKunci,
                ],
                ['status' => 'menunggu'],
            );

            $idInduk = collect($induk)
                ->map(fn (Sinkronisasi|int $item) => $item instanceof Sinkronisasi ? $item->getKey() : $item)
                ->filter(fn (?int $id) => $id !== null && $id !== $baris->getKey())
                ->unique()
                ->values()
                ->all();

            if ($idInduk !== []) {
                $waktu = now();

                DB::table($baris->bergantungPada()->getTable())->insertOrIgnore(
                    array_map(fn (int $id) => [
                        'sinkronisasi_id' => $baris->getKey(),
                        'bergantung_pada_id' => $id,
                        'created_at' => $waktu,
                        'updated_at' => $waktu,
                    ], $idInduk),
                );
            }

            return $baris;
        });
    }

    /**
     * Jadwalkan PUT pembaruan ServiceRequest bila sudah pernah terkirim,
     * agar performer (dokter lab) terbaru ikut terkirim.
     */
    public function jadwalkanPembaruanServiceRequest(Permintaan $permintaan): void
    {
        foreach ($permintaan->permintaanDetail()->get() as $detail) {
            $baris = $this->cari('ServiceRequest', 'PUT', $detail, 'lab-'.$detail->pemeriksaan_lab_id);
            if (! $baris) {
                $baris = $this->buat('ServiceRequest', 'PUT', $detail, 'lab-'.$detail->pemeriksaan_lab_id);
            }

            if ($baris->status === 'menunggu') {
                SatuSehatSyncJob::dispatch($baris);
            }
        }
    }

    /**
     * Catat kegagalan listener agar terlihat di Monitor tanpa menyimpan pesan sensitif.
     */
    public function catatKegagalanListener(Throwable $galat, ?Model $referensi = null, string $jenisResource = 'Listener'): void
    {
        try {
            LogAktivitas::catat(null, 'gagal_listener_satusehat', $referensi?->getTable(), $referensi?->getKey(), [
                'jenis_resource' => $jenisResource,
                'kelas_galat' => $galat::class,
            ]);
        } catch (Throwable $galatCatat) {
            report($galatCatat);
        }
    }
}
