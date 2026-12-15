<?php

namespace App\Services\Master;

use App\Models\Master\ParameterLab;
use Illuminate\Support\Arr;
use InvalidArgumentException;

class ParameterLabService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function buat(array $data): ParameterLab
    {
        return ParameterLab::create($this->atribut($data));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function perbarui(ParameterLab $parameter, array $data): void
    {
        $parameter->update($this->atribut($data));
    }

    /**
     * Parameter yang masih terpasang di panel atau sudah punya hasil
     * tidak boleh dihapus agar riwayat tidak putus.
     */
    public function hapus(ParameterLab $parameter): void
    {
        if ($parameter->pemeriksaanLab()->exists() || $parameter->hasil()->exists()) {
            throw new InvalidArgumentException(
                'Parameter masih dipakai panel atau sudah punya hasil pemeriksaan; lepas dari panel terlebih dahulu.'
            );
        }

        $parameter->delete();
    }

    /**
     * @return array<string, mixed>
     */
    private function atribut(array $data): array
    {
        $atribut = Arr::only($data, [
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
}
