<?php

namespace App\Http\Requests\Master;

use App\Rules\KodeTerminologi;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

class SimpanParameterLabRequest extends FormRequest
{
    /**
     * Izin dicek lewat middleware `izin:master.parameter_lab,<aksi>`.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'nama_parameter' => ['required', 'string', 'max:150'],
            'bidang' => ['nullable', 'string', 'max:50'],
            'kode_loinc' => ['nullable', 'string', 'max:20', new KodeTerminologi('loinc')],
            'nama_loinc' => ['nullable', 'string', 'max:255'],
            'satuan' => ['nullable', 'string', 'max:50'],
            'satuan_ucum' => ['nullable', 'string', 'max:30'],
            'jenis_nilai' => ['nullable', 'in:numerik,kualitatif'],
            'nilai_rujukan_min' => ['nullable', 'numeric'],
            'nilai_rujukan_max' => ['nullable', 'numeric'],
            'nilai_rujukan_min_perempuan' => ['nullable', 'numeric'],
            'nilai_rujukan_max_perempuan' => ['nullable', 'numeric'],
            'keterangan_rujukan' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $min = $this->input('nilai_rujukan_min');
            $max = $this->input('nilai_rujukan_max');

            if ($min !== null && $min !== '' && $max !== null && $max !== '' && (float) $max < (float) $min) {
                $validator->errors()->add(
                    'nilai_rujukan_max',
                    'Nilai rujukan maksimum tidak boleh lebih kecil dari minimum.',
                );
            }

            $minP = $this->input('nilai_rujukan_min_perempuan');
            $maxP = $this->input('nilai_rujukan_max_perempuan');
            if ($minP !== null && $minP !== '' && $maxP !== null && $maxP !== '' && (float) $maxP < (float) $minP) {
                $validator->errors()->add(
                    'nilai_rujukan_max_perempuan',
                    'Nilai rujukan perempuan maksimum tidak boleh lebih kecil dari minimum.',
                );
            }
        });
    }
}
