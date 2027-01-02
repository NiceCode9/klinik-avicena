<?php

namespace App\Http\Requests\Apotek;

use Illuminate\Foundation\Http\FormRequest;

class ImporStokAwalRequest extends FormRequest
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
            'berkas' => ['required', 'file', 'mimes:csv,txt', 'max:5120'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function messages(): array
    {
        return [
            'berkas.required' => 'File CSV wajib diisi.',
            'berkas.mimes' => 'File harus berformat CSV.',
            'berkas.max' => 'Ukuran file maksimal 5 MB.',
        ];
    }
}
