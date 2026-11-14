<?php

namespace App\Http\Requests\Master;

use App\Services\Erm\ResepService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SimpanResepRequest extends FormRequest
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
            'pemeriksaan_id' => ['required', 'exists:erm_pemeriksaan,id'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.jenis' => ['required', Rule::in(['reguler', 'racikan'])],
            'items.*.jumlah' => ['required', 'numeric', 'gt:0'],
            'items.*.dosis' => ['required', 'numeric', 'gt:0'],
            'items.*.satuan_dosis' => ['required', 'string', 'max:30'],
            'items.*.frekuensi' => ['required', 'integer', 'min:1', 'max:65535'],
            'items.*.periode' => ['required', 'integer', 'min:1', 'max:65535'],
            'items.*.satuan_periode' => ['required', Rule::in(['jam', 'hari', 'minggu'])],
            'items.*.kode_rute' => ['required', Rule::in(array_keys(ResepService::RUTE))],
            'items.*.lama_hari' => ['required', 'integer', 'min:1', 'max:65535'],
            'items.*.aturan_tambahan' => ['nullable', 'string', 'max:255'],
            'items.*.obat_id' => ['nullable', Rule::exists('mtr_obat', 'id')->whereNull('deleted_at')],
            'items.*.nama_racikan' => ['nullable', 'string', 'max:150'],
            'items.*.bahan' => ['nullable', 'array'],
            'items.*.bahan.*.obat_id' => ['required', Rule::exists('mtr_obat', 'id')->whereNull('deleted_at')],
            'items.*.bahan.*.jumlah_bahan' => ['required', 'numeric', 'gt:0'],
            'items.*.bahan.*.satuan_id' => ['required', Rule::exists('mtr_satuan', 'id')->whereNull('deleted_at')],
            'items.*.harga_satuan' => ['prohibited'],
            'items.*.biaya_jasa_racik' => ['prohibited'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            foreach ((array) $this->input('items', []) as $index => $item) {
                if (! is_array($item)) {
                    continue;
                }

                $jenis = $item['jenis'] ?? null;

                if ($jenis === 'reguler' && empty($item['obat_id'])) {
                    $validator->errors()->add("items.{$index}.obat_id", 'Obat wajib dipilih.');
                }

                if ($jenis === 'racikan') {
                    $bahan = $item['bahan'] ?? [];
                    if (! is_array($bahan)) {
                        continue;
                    }
                    if (empty($bahan)) {
                        $validator->errors()->add("items.{$index}.bahan", 'Racikan wajib memiliki minimal satu bahan.');
                    } elseif (count($bahan) !== count(array_unique(array_column($bahan, 'obat_id')))) {
                        $validator->errors()->add("items.{$index}.bahan", 'Obat yang sama tidak boleh dobel dalam satu racikan.');
                    }
                }
            }
        });
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'pemeriksaan_id.required' => 'Pemeriksaan wajib dipilih.',
            'pemeriksaan_id.exists' => 'Pemeriksaan tidak ditemukan.',
            'items.required' => 'Tambahkan minimal satu item.',
            'items.min' => 'Tambahkan minimal satu item.',
            'items.*.jumlah.required' => 'Jumlah wajib diisi.',
            'items.*.jumlah.gt' => 'Jumlah harus lebih dari 0.',
            'items.*.dosis.required' => 'Dosis wajib diisi.',
            'items.*.satuan_dosis.required' => 'Satuan dosis wajib diisi.',
            'items.*.frekuensi.required' => 'Frekuensi wajib diisi.',
            'items.*.periode.required' => 'Periode wajib diisi.',
            'items.*.satuan_periode.required' => 'Satuan periode wajib diisi.',
            'items.*.kode_rute.required' => 'Rute pemberian wajib dipilih.',
            'items.*.lama_hari.required' => 'Lama pemberian wajib diisi.',
            'items.*.obat_id.exists' => 'Obat tidak tersedia.',
            'items.*.bahan.*.obat_id.exists' => 'Obat bahan racikan tidak tersedia.',
            'items.*.bahan.*.satuan_id.exists' => 'Satuan bahan racikan tidak tersedia.',
            'items.*.harga_satuan.prohibited' => 'Harga obat diisi oleh apoteker.',
            'items.*.biaya_jasa_racik.prohibited' => 'Biaya jasa racik diisi oleh apoteker.',
        ];
    }
}
