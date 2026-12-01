<?php

namespace App\Http\Requests\Billing;

use Illuminate\Foundation\Http\FormRequest;

class BayarTagihanRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'metode_bayar_id' => ['required', 'integer', 'exists:mtr_metode_bayar,id'],
            'jumlah' => ['required', 'numeric', 'min:0.01', 'decimal:0,2'],
            'nama_bank' => ['nullable', 'string', 'max:100'],
            'nama_pengirim' => ['nullable', 'string', 'max:100'],
            'no_referensi' => ['nullable', 'string', 'max:100'],
        ];
    }
}
