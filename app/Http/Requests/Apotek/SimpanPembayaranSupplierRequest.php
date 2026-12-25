<?php

namespace App\Http\Requests\Apotek;

use Illuminate\Foundation\Http\FormRequest;

class SimpanPembayaranSupplierRequest extends FormRequest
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
            'tanggal_bayar' => ['required', 'date'],
            'jumlah_bayar' => ['required', 'numeric', 'regex:/^\d+(\.\d{1,2})?$/', 'gt:0'],
            'metode_bayar_id' => ['required', 'integer', 'exists:mtr_metode_bayar,id'],
            'no_referensi' => ['nullable', 'string', 'max:100'],
            'catatan' => ['nullable', 'string', 'max:255'],
        ];
    }
}
