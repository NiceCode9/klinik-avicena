<?php

namespace App\Http\Requests\Apotek;

use Illuminate\Foundation\Http\FormRequest;

class SimpanPenerimaanRequest extends FormRequest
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
            'no_faktur' => ['required', 'string', 'max:50'],
            'supplier_id' => ['required', 'integer', 'exists:mtr_supplier,id'],
            'tanggal_faktur' => ['required', 'date'],
            'tanggal_terima' => ['required', 'date'],
            'ppn_persen' => ['nullable', 'numeric', 'between:0,100'],
            'catatan' => ['nullable', 'string', 'max:255'],
            'detail' => ['required', 'array', 'min:1'],
            'detail.*.obat_id' => ['required', 'integer', 'exists:mtr_obat,id'],
            'detail.*.nomor_bets' => ['required', 'string', 'max:50'],
            'detail.*.tanggal_kedaluwarsa' => ['required', 'date'],
            'detail.*.jumlah' => ['required', 'numeric', 'gt:0'],
            'detail.*.harga_beli' => ['required', 'numeric', 'min:0'],
        ];
    }
}
