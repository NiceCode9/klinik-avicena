<?php

namespace App\Http\Requests\Master;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SimpanRujukanRadiologiRequest extends FormRequest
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
        return [
            'pemeriksaan_id' => ['required', 'exists:erm_pemeriksaan,id'],
            'radiologi_ids' => ['required', 'array', 'min:1'],
            'radiologi_ids.*' => ['distinct', 'exists:mtr_radiologi,id'],
            'catatan' => ['nullable', 'string', 'max:1000'],
            'asal' => ['nullable', Rule::in(['erm'])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'pemeriksaan_id.required' => 'Pemeriksaan wajib dipilih.',
            'radiologi_ids.required' => 'Pilih minimal satu pemeriksaan radiologi.',
            'radiologi_ids.min' => 'Pilih minimal satu pemeriksaan radiologi.',
            'radiologi_ids.*.distinct' => 'Pemeriksaan tidak boleh dipilih dua kali.',
            'catatan.max' => 'Catatan dokter maksimal 1000 karakter.',
        ];
    }
}
