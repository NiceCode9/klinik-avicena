<?php

namespace App\Http\Requests\Master;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SimpanKunjunganRequest extends FormRequest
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
            'pasien_id' => ['required', 'exists:mtr_pasien,id'],
            'poli_id' => ['required', 'exists:mtr_poli,id'],
            'dokter_id' => [
                'required',
                Rule::exists('mtr_dokter', 'id')
                    ->where('poli_id', $this->input('poli_id')),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'pasien_id.required' => 'Pasien wajib dipilih.',
            'pasien_id.exists' => 'Pasien tidak ditemukan.',
            'poli_id.required' => 'Poli wajib dipilih.',
            'poli_id.exists' => 'Poli tidak ditemukan.',
            'dokter_id.required' => 'Dokter wajib dipilih.',
            'dokter_id.exists' => 'Dokter tidak ditemukan atau tidak bertugas di poli yang dipilih.',
        ];
    }
}
