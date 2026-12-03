<?php

namespace App\Http\Requests\Billing;

use Illuminate\Foundation\Http\FormRequest;

class BatalkanTagihanRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'alasan' => ['required', 'string', 'max:255'],
        ];
    }
}
