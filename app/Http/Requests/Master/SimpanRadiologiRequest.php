<?php

namespace App\Http\Requests\Master;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SimpanRadiologiRequest extends FormRequest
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
            'kode' => [
                'required',
                'string',
                'max:20',
                Rule::unique('mtr_radiologi', 'kode')->ignore($this->route('radiologi')),
            ],
            'nama' => ['required', 'string', 'max:150'],
            'bidang' => ['nullable', 'string', 'max:50'],
            'harga_umum' => ['required', 'numeric', 'min:0'],
            'harga_bpjs' => ['nullable', 'numeric', 'min:0'],
            'aktif' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'kode.required' => 'Kode radiologi wajib diisi.',
            'kode.unique' => 'Kode radiologi sudah dipakai.',
            'nama.required' => 'Nama pemeriksaan wajib diisi.',
            'harga_umum.required' => 'Harga umum wajib diisi.',
        ];
    }
}
