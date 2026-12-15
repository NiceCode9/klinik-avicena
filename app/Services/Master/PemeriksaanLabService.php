<?php

namespace App\Services\Master;

use App\Models\Master\ParameterLab;
use App\Models\Master\PemeriksaanLab;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class PemeriksaanLabService
{
    public function buat(array $data): PemeriksaanLab
    {
        return DB::transaction(function () use ($data) {
            $pemeriksaan = PemeriksaanLab::create($this->atribut($data));
            $this->sinkronParameter($pemeriksaan, $data['parameter'] ?? [], $data['parameter_ids'] ?? []);

            return $pemeriksaan;
        });
    }

    public function perbarui(PemeriksaanLab $pemeriksaan, array $data): void
    {
        DB::transaction(function () use ($pemeriksaan, $data) {
            $pemeriksaan->update($this->atribut($data));
            $this->sinkronParameter($pemeriksaan, $data['parameter'] ?? [], $data['parameter_ids'] ?? []);
        });
    }

    public function hapus(PemeriksaanLab $pemeriksaan): void
    {
        DB::transaction(function () use ($pemeriksaan) {
            $pemeriksaan->parameterLab()->detach();
            $pemeriksaan->delete();
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function atribut(array $data): array
    {
        return Arr::only($data, [
            'kode',
            'nama',
            'bidang',
            'kode_loinc',
            'nama_loinc',
            'kode_spesimen',
            'nama_spesimen',
            'tarif',
            'aktif',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function atributParameter(array $baris): array
    {
        $atribut = Arr::only($baris, [
            'nama_parameter',
            'bidang',
            'kode_loinc',
            'nama_loinc',
            'satuan',
            'satuan_ucum',
            'jenis_nilai',
            'nilai_rujukan_min',
            'nilai_rujukan_max',
            'nilai_rujukan_min_perempuan',
            'nilai_rujukan_max_perempuan',
            'keterangan_rujukan',
        ]);

        $atribut['jenis_nilai'] = ($atribut['jenis_nilai'] ?? null) ?: 'numerik';

        return $atribut;
    }

    /**
     * Baris tanpa nama parameter (sisa baris template) diabaikan.
     *
     * @return array<int, array<string, mixed>>
     */
    private function barisBernama(array $baris): array
    {
        return array_values(array_filter(
            $baris,
            fn ($item) => trim((string) ($item['nama_parameter'] ?? '')) !== '',
        ));
    }

    /**
     * Parameter baru dibuat di katalog; parameter lama dipakai ulang lewat id.
     * Parameter yang dibuang hanya dilepas dari panel, tidak dihapus dari katalog.
     */
    private function sinkronParameter(PemeriksaanLab $pemeriksaan, array $baris, array $idTerpilih): void
    {
        $idDipakai = [];
        $urutan = 1;

        foreach ($this->barisBernama($baris) as $item) {
            $id = $item['id'] ?? null;
            $atribut = $this->atributParameter($item);
            $atribut['bidang'] = ($atribut['bidang'] ?? null) ?: $pemeriksaan->bidang;

            if ($id) {
                $parameter = ParameterLab::find($id);
                if (! $parameter) {
                    continue;
                }
                $parameter->update($atribut);
            } else {
                $parameter = ParameterLab::create($atribut);
            }

            $pemeriksaan->parameterLab()->syncWithoutDetaching([
                $parameter->id => ['urutan' => $urutan],
            ]);

            $idDipakai[] = $parameter->id;
            $urutan++;
        }

        foreach (array_filter((array) $idTerpilih) as $id) {
            $parameter = ParameterLab::find($id);
            if (! $parameter || in_array($parameter->id, $idDipakai, true)) {
                continue;
            }

            $pemeriksaan->parameterLab()->syncWithoutDetaching([
                $parameter->id => ['urutan' => $urutan],
            ]);

            $idDipakai[] = $parameter->id;
            $urutan++;
        }

        $pemeriksaan->parameterLab()->detach(
            $pemeriksaan->parameterLab()
                ->pluck('mtr_parameter_lab.id')
                ->diff($idDipakai)
                ->all(),
        );
    }
}
