<?php

namespace App\Services\Master;

use App\Models\Master\ParameterLab;
use Illuminate\Support\Facades\DB;

/**
 * Memetakan satuan tampil parameter numerik ke kode UCUM sesuai usulan di
 * docs/satusehat-usulan-ucum.md. Parameter yang satuannya ditunda/diperdebatkan
 * (Lekosit, hitung per lapang pandang faeces) dilewati dan dilaporkan.
 */
class PemetaanUcumService
{
    /** @var array<string, string> satuan tampil => kode UCUM */
    private const DICTIONARY = [
        'g/dL' => 'g/dL',
        'mg/dL' => 'mg/dL',
        'mg/dl' => 'mg/dL',
        '/mm3' => '10*3/uL',
        '%' => '%',
        'mEq/L' => 'mEq/L',
        'U/L' => 'U/L',
        'mIU/L' => 'mIU/L',
        'mMol/L' => 'mmol/L',
        'ng/dl' => 'ng/dL',
        'ng/ml' => 'ng/mL',
        'U/ml' => 'U/mL',
        'mikrogram/dl' => 'ug/dL',
        'UNITS' => 'IU/mL',
    ];

    /** @var array<string, array{satuan: ?string, ucum: ?string}> nama ternormalisasi => koreksi (null = lewati) */
    private const OVERRIDE_NAMA = [
        'lekosit' => ['satuan' => null, 'ucum' => null],
        'globulin' => ['satuan' => 'g/dL', 'ucum' => 'g/dL'],
        'proteintotal' => ['satuan' => 'g/dL', 'ucum' => 'g/dL'],
        'led' => ['satuan' => 'mm/jam', 'ucum' => 'mm/h'],
        'eosinofiil' => ['satuan' => '10*3/uL', 'ucum' => '10*3/uL'],
    ];

    /**
     * @return array{diperbarui: int, sama: int, dilewati: array<int, string>, rincian: array<int, array{nama: string, satuan_lama: ?string, satuan_baru: ?string, ucum: string}>}
     */
    public function petakan(bool $dryRun): array
    {
        $diperbarui = 0;
        $sama = 0;
        $dilewati = [];
        $rincian = [];
        $updates = [];

        $parameters = ParameterLab::query()
            ->where('jenis_nilai', 'numerik')
            ->orderBy('nama_parameter')
            ->get(['id', 'nama_parameter', 'satuan', 'satuan_ucum']);

        foreach ($parameters as $parameter) {
            $override = self::OVERRIDE_NAMA[$this->normKey($parameter->nama_parameter)] ?? null;

            if ($override !== null) {
                if ($override['ucum'] === null) {
                    $dilewati[] = $parameter->nama_parameter;

                    continue;
                }
                $satuanBaru = $override['satuan'];
                $ucum = $override['ucum'];
            } else {
                $ucum = self::DICTIONARY[(string) $parameter->satuan] ?? null;
                if ($ucum === null) {
                    $dilewati[] = $parameter->nama_parameter;

                    continue;
                }
                $satuanBaru = $parameter->satuan;
            }

            if ($parameter->satuan === $satuanBaru && $parameter->satuan_ucum === $ucum) {
                $sama++;

                continue;
            }

            $diperbarui++;
            $rincian[] = [
                'nama' => $parameter->nama_parameter,
                'satuan_lama' => $parameter->satuan,
                'satuan_baru' => $satuanBaru,
                'ucum' => $ucum,
            ];
            $updates[] = ['id' => $parameter->id, 'satuan' => $satuanBaru, 'satuan_ucum' => $ucum];
        }

        if (! $dryRun && $updates !== []) {
            DB::transaction(function () use ($updates) {
                foreach ($updates as $update) {
                    ParameterLab::whereKey($update['id'])->update([
                        'satuan' => $update['satuan'],
                        'satuan_ucum' => $update['satuan_ucum'],
                    ]);
                }
            });
        }

        return [
            'diperbarui' => $diperbarui,
            'sama' => $sama,
            'dilewati' => $dilewati,
            'rincian' => $rincian,
        ];
    }

    private function normKey(string $nama): string
    {
        return (string) preg_replace('/[^a-z0-9]/', '', strtolower($nama));
    }
}
