<?php

namespace App\Http\Requests\Laporan;

use Illuminate\Foundation\Http\FormRequest;

class FilterLaporanRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'dari' => ['nullable', 'date'],
            'sampai' => ['nullable', 'date', 'after_or_equal:dari'],
            'shift_id' => ['nullable', 'integer', 'exists:bil_shift,id'],
        ];
    }
}
