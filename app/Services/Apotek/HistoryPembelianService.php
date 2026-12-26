<?php

namespace App\Services\Apotek;

use App\Models\Apotek\Penerimaan;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class HistoryPembelianService
{
    /**
     * @param  array{cari: ?string, supplier_id: ?int, dari: ?string, sampai: ?string, status_pembayaran: string}  $filter
     */
    public function queryDasar(array $filter): Builder
    {
        return Penerimaan::with(['supplier' => fn ($query) => $query->withTrashed()])
            ->when(! empty($filter['cari'] ?? null), fn ($query) => $query->where('apt_penerimaan.no_faktur', 'like', '%'.$filter['cari'].'%'))
            ->when(! empty($filter['supplier_id'] ?? null), fn ($query) => $query->where('supplier_id', (int) $filter['supplier_id']))
            ->when(! empty($filter['dari'] ?? null), fn ($query) => $query->whereDate('tanggal_faktur', '>=', $filter['dari']))
            ->when(! empty($filter['sampai'] ?? null), fn ($query) => $query->whereDate('tanggal_faktur', '<=', $filter['sampai']))
            ->orderByDesc('tanggal_faktur')
            ->orderByDesc('id');
    }

    /**
     * Tempel atribut turunan tagihan dari helper model yang sama dengan kartu tagihan.
     *
     * @param  Collection<int, Penerimaan>  $penerimaan
     * @return Collection<int, Penerimaan>
     */
    public function tempelAtribut(Collection $penerimaan): Collection
    {
        return $penerimaan->map(function (Penerimaan $item) {
            $item->setAttribute('sisa_bayar', $item->status === 'batal' ? '0.00' : $item->sisaBayar());
            $item->setAttribute('status_bayar', $item->statusBayar());
            $item->setAttribute('lewat_jatuh_tempo', $item->jatuhTempoLewat());

            return $item;
        });
    }

    /**
     * @param  array{cari: ?string, supplier_id: ?int, dari: ?string, sampai: ?string, status_pembayaran: string}  $filter
     * @return Collection<int, Penerimaan>
     */
    public function daftar(array $filter): Collection
    {
        $status = (string) ($filter['status_pembayaran'] ?? 'semua') ?: 'semua';

        $hasil = $this->tempelAtribut($this->queryDasar($filter)->get());

        if ($status === 'semua') {
            return $hasil->values();
        }

        return $hasil->filter(function (Penerimaan $penerimaan) use ($status) {
            if ($penerimaan->status === 'batal') {
                return false;
            }

            if ($status === 'lewat') {
                return $penerimaan->lewat_jatuh_tempo;
            }

            if ($penerimaan->lewat_jatuh_tempo) {
                return false;
            }

            return $penerimaan->status_bayar === $status;
        })->values();
    }
}
