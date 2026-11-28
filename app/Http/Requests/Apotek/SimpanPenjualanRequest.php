<?php

namespace App\Http\Requests\Apotek;

use Illuminate\Foundation\Http\FormRequest;

class SimpanPenjualanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'nama_pembeli' => trim((string) $this->input('nama_pembeli')) ?: null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'pasien_id' => ['nullable', 'integer', 'exists:mtr_pasien,id'],
            'nama_pembeli' => ['nullable', 'string', 'max:150', 'required_without:pasien_id'],
            'detail' => ['required', 'array', 'min:1'],
            'detail.*.obat_id' => ['required', 'integer', 'exists:mtr_obat,id'],
            'detail.*.jumlah' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
        ];
    }
}
