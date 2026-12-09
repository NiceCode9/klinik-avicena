<?php

namespace App\Services\SatuSehat;

use App\Models\SatuSehat\Sinkronisasi;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class SinkronisasiService
{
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
            $baris = Sinkronisasi::query()->firstOrCreate(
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
}
