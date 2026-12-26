<?php

namespace App\Http\Requests\Apotek;

use Illuminate\Foundation\Http\FormRequest;

class FilterHistoryPembelianRequest extends FormRequest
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
            'cari' => ['nullable', 'string', 'max:50'],
            'supplier_id' => ['nullable', 'integer', 'exists:mtr_supplier,id'],
            'dari' => ['nullable', 'date'],
            'sampai' => ['nullable', 'date', 'after_or_equal:dari'],
            'status_pembayaran' => ['nullable', 'in:semua,belum_bayar,sebagian,lunas,lewat'],
        ];
    }
}
