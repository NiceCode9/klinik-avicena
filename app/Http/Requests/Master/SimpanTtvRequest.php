<?php

namespace App\Http\Requests\Master;

use Illuminate\Foundation\Http\FormRequest;

class SimpanTtvRequest extends FormRequest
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
            'tekanan_darah_sistolik' => ['required', 'integer', 'between:50,300'],
            'tekanan_darah_diastolik' => ['required', 'integer', 'between:20,200'],
            'nadi' => ['required', 'integer', 'between:20,300'],
            'frekuensi_napas' => ['required', 'integer', 'between:1,100'],
            'suhu' => ['required', 'numeric', 'between:25,45'],
            'berat_badan' => ['required', 'numeric', 'between:0.1,500'],
            'tinggi_badan' => ['required', 'numeric', 'between:20,300'],
            'saturasi_oksigen' => ['required', 'integer', 'between:0,100'],
            'gula_darah' => ['required', 'numeric', 'between:20,600'],
            'skala_nyeri' => ['required', 'integer', 'between:0,10'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'required' => 'Kolom :attribute wajib diisi.',
            'integer' => 'Kolom :attribute harus berupa angka bulat.',
            'numeric' => 'Kolom :attribute harus berupa angka.',
            'between' => 'Kolom :attribute harus antara :min dan :max.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'tekanan_darah_sistolik' => 'tekanan darah sistolik',
            'tekanan_darah_diastolik' => 'tekanan darah diastolik',
            'nadi' => 'nadi',
            'frekuensi_napas' => 'frekuensi napas',
            'suhu' => 'suhu',
            'berat_badan' => 'berat badan',
            'tinggi_badan' => 'tinggi badan',
            'saturasi_oksigen' => 'saturasi oksigen',
            'gula_darah' => 'gula darah',
            'skala_nyeri' => 'skala nyeri',
        ];
    }
}
