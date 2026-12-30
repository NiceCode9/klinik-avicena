<?php

namespace App\Http\Requests\Master;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

class SimpanPenunjangMandiriRequest extends FormRequest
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
            'dokter_lab_id' => ['nullable', 'required_with:pemeriksaan_lab_ids', 'integer', 'exists:mtr_dokter,id'],
            'pemeriksaan_lab_ids' => ['nullable', 'array'],
            'pemeriksaan_lab_ids.*' => ['distinct', 'integer', 'exists:mtr_pemeriksaan_lab,id'],
            'dokter_radiologi_id' => ['nullable', 'required_with:radiologi_ids', 'integer', 'exists:mtr_dokter,id'],
            'radiologi_ids' => ['nullable', 'array'],
            'radiologi_ids.*' => ['distinct', 'integer', 'exists:mtr_radiologi,id'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $labIds = array_filter((array) $this->input('pemeriksaan_lab_ids', []));
            $radiologiIds = array_filter((array) $this->input('radiologi_ids', []));

            if ($labIds === [] && $radiologiIds === []) {
                $validator->errors()->add('pemeriksaan_lab_ids', 'Pilih minimal satu pemeriksaan lab atau radiologi.');
            }
        });
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nik.regex' => 'NIK harus 16 digit angka.',
            'dokter_lab_id.required_with' => 'Dokter lab wajib dipilih bila pemeriksaan lab dipilih.',
            'dokter_radiologi_id.required_with' => 'Dokter radiologi wajib dipilih bila pemeriksaan radiologi dipilih.',
        ];
    }
}
