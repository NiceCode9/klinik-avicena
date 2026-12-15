<?php

namespace App\Http\Requests\Master;

use App\Models\Master\ParameterLab;
use App\Models\Master\PemeriksaanLab;
use App\Rules\KodeTerminologi;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SimpanPemeriksaanLabRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        // Nilai specimen lama yang tidak berubah dilewati aturan specimen,
        // agar panel lama tetap bisa disimpan untuk perubahan lain.
        $panelRoute = $this->route('pemeriksaanLab');
        $spesimenLama = $panelRoute instanceof PemeriksaanLab ? (string) $panelRoute->kode_spesimen : '';
        $ruleSpesimen = ['nullable', 'string', 'max:30'];
        if ((string) $this->input('kode_spesimen', '') !== $spesimenLama) {
            $ruleSpesimen[] = new KodeTerminologi('specimen');
        }

        return [
            // Unik mengikuti constraint DB: kode milik baris soft-deleted tetap terpakai.
            'kode' => [
                'required',
                'string',
                'max:20',
                Rule::unique('mtr_pemeriksaan_lab', 'kode')->ignore($this->route('pemeriksaanLab')),
            ],
            'nama' => ['required', 'string', 'max:150'],
            'bidang' => ['nullable', 'string', 'max:50'],
            'kode_loinc' => ['nullable', 'string', 'max:20', new KodeTerminologi('loinc')],
            'nama_loinc' => ['nullable', 'string', 'max:255'],
            'kode_spesimen' => $ruleSpesimen,
            'nama_spesimen' => ['nullable', 'string', 'max:100'],
            'tarif' => ['required', 'numeric', 'min:0'],
            'aktif' => ['boolean'],
            'parameter' => ['array'],
            'parameter.*.id' => [
                'nullable',
                'integer',
                Rule::exists('mtr_parameter_lab', 'id')->whereNull('deleted_at'),
            ],
            'parameter.*.nama_parameter' => ['nullable', 'string', 'max:150'],
            'parameter.*.bidang' => ['nullable', 'string', 'max:50'],
            'parameter.*.kode_loinc' => ['nullable', 'string', 'max:20', new KodeTerminologi('loinc')],
            'parameter.*.nama_loinc' => ['nullable', 'string', 'max:255'],
            'parameter.*.satuan' => ['nullable', 'string', 'max:50'],
            'parameter.*.satuan_ucum' => ['nullable', 'string', 'max:30'],
            'parameter.*.jenis_nilai' => ['nullable', Rule::in(['numerik', 'kualitatif'])],
            'parameter.*.nilai_rujukan_min' => ['nullable', 'numeric'],
            'parameter.*.nilai_rujukan_max' => ['nullable', 'numeric'],
            'parameter.*.nilai_rujukan_min_perempuan' => ['nullable', 'numeric'],
            'parameter.*.nilai_rujukan_max_perempuan' => ['nullable', 'numeric'],
            'parameter.*.keterangan_rujukan' => ['nullable', 'string', 'max:255'],
            'parameter_ids' => ['nullable', 'array'],
            'parameter_ids.*' => [
                'integer',
                Rule::exists('mtr_parameter_lab', 'id')->whereNull('deleted_at'),
            ],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $nama = [];

            foreach ($this->barisParameter() as $posisi => $baris) {
                $namaBaris = trim((string) ($baris['nama_parameter'] ?? ''));
                if ($namaBaris !== '') {
                    $nama[] = $namaBaris;
                }

                $min = $baris['nilai_rujukan_min'] ?? null;
                $max = $baris['nilai_rujukan_max'] ?? null;

                if ($min !== null && $min !== '' && $max !== null && $max !== '' && (float) $max < (float) $min) {
                    $validator->errors()->add(
                        "parameter.{$posisi}.nilai_rujukan_max",
                        'Nilai rujukan maksimum tidak boleh lebih kecil dari minimum.',
                    );
                }

                $minP = $baris['nilai_rujukan_min_perempuan'] ?? null;
                $maxP = $baris['nilai_rujukan_max_perempuan'] ?? null;

                if ($minP !== null && $minP !== '' && $maxP !== null && $maxP !== '' && (float) $maxP < (float) $minP) {
                    $validator->errors()->add(
                        "parameter.{$posisi}.nilai_rujukan_max_perempuan",
                        'Nilai rujukan perempuan maksimum tidak boleh lebih kecil dari minimum.',
                    );
                }
            }

            $idTerpilih = array_filter((array) $this->input('parameter_ids', []));
            $namaTerpilih = $idTerpilih === []
                ? []
                : ParameterLab::whereIn('id', $idTerpilih)->pluck('nama_parameter')->all();
            $semuaNama = array_merge($nama, $namaTerpilih);

            if ($semuaNama === []) {
                $validator->errors()->add('parameter', 'Isi minimal satu parameter.');
            } elseif (count($semuaNama) !== count(array_unique($semuaNama))) {
                $validator->errors()->add('parameter', 'Nama parameter tidak boleh kembar dalam satu pemeriksaan.');
            }
        });
    }

    /**
     * @return array<int|string, mixed>
     */
    private function barisParameter(): array
    {
        $baris = $this->input('parameter', []);

        return is_array($baris) ? $baris : [];
    }
}
