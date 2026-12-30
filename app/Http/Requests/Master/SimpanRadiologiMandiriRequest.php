<?php

namespace App\Http\Requests\Master;

use Illuminate\Foundation\Http\FormRequest;

class SimpanRadiologiMandiriRequest extends FormRequest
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
            'pasien_id' => ['nullable', 'integer', 'exists:mtr_pasien,id'],
            'nik' => ['required_without:pasien_id', 'nullable', 'string', 'regex:/^\d{16}$/'],
            'nama_lengkap' => ['required_without:pasien_id', 'nullable', 'string', 'max:150'],
            'tempat_lahir' => ['nullable', 'string', 'max:100'],
            'tanggal_lahir' => ['nullable', 'date'],
            'jenis_kelamin' => ['nullable', 'in:L,P'],
            'golongan_darah' => ['nullable', 'in:A,B,AB,O,-'],
            'alamat' => ['nullable', 'string'],
            'no_telepon' => ['nullable', 'string', 'max:20'],
            'nama_wali' => ['nullable', 'string', 'max:150'],
            'dokter_id' => ['required', 'integer', 'exists:mtr_dokter,id'],
            'radiologi_ids' => ['required', 'array', 'min:1'],
            'radiologi_ids.*' => ['distinct', 'integer', 'exists:mtr_radiologi,id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nik.regex' => 'NIK harus 16 digit angka.',
            'radiologi_ids.required' => 'Minimal satu pemeriksaan radiologi wajib dipilih.',
            'dokter_id.required' => 'Dokter radiologi wajib dipilih.',
        ];
    }
}
