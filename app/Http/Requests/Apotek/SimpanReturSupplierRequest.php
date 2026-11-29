<?php

namespace App\Http\Requests\Apotek;

use Illuminate\Foundation\Http\FormRequest;

class SimpanReturSupplierRequest extends FormRequest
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
            'penerimaan_id' => ['required', 'integer', 'exists:apt_penerimaan,id'],
            'alasan' => ['required', 'in:rusak,cacat,mendekati_kedaluwarsa,kedaluwarsa,lainnya'],
            'tanggal' => ['required', 'date'],
            'catatan' => ['nullable', 'string', 'max:255'],
            'detail' => ['required', 'array', 'min:1'],
            'detail.*.stok_batch_id' => ['required', 'integer', 'exists:apt_stok_batch,id'],
            'detail.*.jumlah' => ['nullable', 'numeric', 'gt:0', 'decimal:0,2'],
        ];
    }
}
