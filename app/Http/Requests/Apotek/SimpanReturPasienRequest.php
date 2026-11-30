<?php

namespace App\Http\Requests\Apotek;

use Illuminate\Foundation\Http\FormRequest;

class SimpanReturPasienRequest extends FormRequest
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
            'pasien_id' => ['required', 'integer', 'exists:mtr_pasien,id'],
            'sumber_tipe' => ['required', 'in:resep,penjualan'],
            'sumber_id' => ['required', 'integer'],
            'alasan' => ['required', 'string', 'max:255'],
            'tanggal' => ['required', 'date'],
            'obat_utuh' => ['accepted'],
            'detail' => ['required', 'array', 'min:1'],
            'detail.*.stok_batch_id' => ['required', 'integer', 'exists:apt_stok_batch,id'],
            'detail.*.jumlah' => ['nullable', 'numeric', 'gt:0', 'decimal:0,2'],
        ];
    }
}
