<?php

namespace App\Http\Requests\Master;

use Illuminate\Foundation\Http\FormRequest;

class SimpanLampiranRadiologiRequest extends FormRequest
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
            'berkas' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,dcm', 'max:10240'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'berkas.required' => 'Berkas lampiran wajib dipilih.',
            'berkas.mimes' => 'Format berkas harus PDF, JPG, JPEG, PNG, atau DICOM.',
            'berkas.max' => 'Ukuran berkas maksimal 10 MB.',
        ];
    }
}
