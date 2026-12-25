<?php

namespace App\Http\Requests\Apotek;

use Illuminate\Foundation\Http\FormRequest;

class SimpanPenerimaanRequest extends FormRequest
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
            'no_faktur' => ['required', 'string', 'max:50'],
            'supplier_id' => ['required', 'integer', 'exists:mtr_supplier,id'],
            'tanggal_faktur' => ['required', 'date'],
            'tanggal_terima' => ['required', 'date', 'after_or_equal:tanggal_faktur'],
            'ppn_persen' => ['nullable', 'numeric', 'between:0,100', 'regex:/^\d+(\.\d{1,2})?$/'],
            'tanggal_jatuh_tempo' => ['nullable', 'date'],
            'no_po_sp' => ['nullable', 'string', 'max:50'],
            'diskon_faktur_mode' => ['nullable', 'in:persen,rupiah'],
            'diskon_faktur_value' => ['nullable', 'numeric', 'regex:/^\d+(\.\d{1,2})?$/', 'min:0'],
            'materai' => ['nullable', 'numeric', 'regex:/^\d+(\.\d{1,2})?$/', 'min:0'],
            'koreksi' => ['nullable', 'numeric', 'regex:/^-?\d+(\.\d{1,2})?$/'],
            'catatan' => ['nullable', 'string', 'max:255'],
            'detail' => ['required', 'array', 'min:1'],
            'detail.*.obat_id' => ['required', 'integer', 'exists:mtr_obat,id'],
            'detail.*.nomor_bets' => ['required', 'string', 'max:50'],
            'detail.*.ed_mode' => ['nullable', 'in:spesifik,bulan_tahun,kosong'],
            'detail.*.tanggal_kedaluwarsa' => ['nullable', 'date'],
            'detail.*.ed_bulan' => ['nullable', 'integer', 'between:1,12'],
            'detail.*.ed_tahun' => ['nullable', 'integer', 'digits:4'],
            'detail.*.jumlah' => ['required', 'numeric', 'regex:/^\d+(\.\d{1,3})?$/', 'gt:0', 'max:999999999.999'],
            'detail.*.harga_beli' => ['required', 'numeric', 'regex:/^\d+(\.\d{1,2})?$/', 'min:0', 'max:9999999999999.99'],
            'detail.*.diskon_mode' => ['nullable', 'in:persen,rupiah'],
            'detail.*.diskon_value' => ['nullable', 'numeric', 'regex:/^\d+(\.\d{1,2})?$/', 'min:0'],
        ];
    }
}
