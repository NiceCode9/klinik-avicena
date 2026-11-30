<?php

namespace App\Http\Requests\Apotek;

use Illuminate\Foundation\Http\FormRequest;

class PerbaruiOpnameRequest extends FormRequest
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
            'detail' => ['required', 'array', 'min:1'],
            'detail.*.opname_detail_id' => ['required', 'integer', 'exists:apt_opname_detail,id'],
            'detail.*.stok_fisik' => ['required', 'numeric', 'min:0', 'decimal:0,2'],
            'detail.*.keterangan' => ['nullable', 'string', 'max:255'],
        ];
    }
}
