<?php

namespace App\Http\Requests\Master;

use App\Models\Master\Dokter;
use App\Services\NikHasher;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SimpanDokterRequest extends FormRequest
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
        $dokter = $this->route('dokter');
        $dokterId = $dokter instanceof Dokter ? $dokter->id : null;

        return [
            'nama' => ['required', 'string', 'max:150'],
            'spesialisasi' => ['nullable', 'string', 'max:100'],
            'poli_id' => ['nullable', 'exists:mtr_poli,id'],
            'no_sip' => ['nullable', 'string', 'max:50'],
            'nik' => [
                'nullable',
                'digits:16',
                function (string $attribute, mixed $value, Closure $fail) use ($dokterId) {
                    $hash = NikHasher::hash($value);

                    $duplikat = $hash !== null && Dokter::withTrashed()
                        ->where('nik_hash', $hash)
                        ->when($dokterId, fn ($query) => $query->whereKeyNot($dokterId))
                        ->exists();

                    if ($duplikat) {
                        $fail('NIK sudah terdaftar pada dokter lain.');
                    }
                },
            ],
            'ihs_practitioner_id' => [
                'nullable',
                'string',
                'max:64',
                Rule::unique('mtr_dokter', 'ihs_practitioner_id')->ignore($dokterId),
            ],
            'tarif_konsultasi' => ['required', 'numeric', 'min:0'],
            'aktif' => ['boolean'],
        ];
    }
}
