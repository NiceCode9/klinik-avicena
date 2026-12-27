<?php

namespace App\Services\Apotek;

use App\Models\Apotek\MutasiStok;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;

class MutasiService
{
    public function __construct(private KartuStokService $kartuStok) {}

    /**
     * @param  array{dari: string, sampai: string, cari: ?string, jenis_mutasi: ?string, petugas_id: ?int}  $filter
     */
    public function daftar(array $filter): LengthAwarePaginator
    {
        $awal = Carbon::parse($filter['dari'])->startOfDay();
        $akhir = Carbon::parse($filter['sampai'])->endOfDay();

        $data = MutasiStok::with([
            'obat' => fn ($query) => $query->withTrashed(),
            'stokBatch.penerimaanDetail.penerimaan.supplier',
            'pembuat' => fn ($query) => $query->withTrashed(),
        ])
            ->whereBetween('created_at', [$awal, $akhir])
            ->when(($filter['cari'] ?? null) !== null && $filter['cari'] !== '', fn ($query) => $query->whereHas(
                'obat',
                fn ($query) => $query->withTrashed()->where('nama', 'like', '%'.addcslashes((string) $filter['cari'], '%_\\').'%'),
            ))
            ->when(! empty($filter['jenis_mutasi'] ?? null), fn ($query) => $query->where('jenis_mutasi', $filter['jenis_mutasi']))
            ->when(! empty($filter['petugas_id'] ?? null), fn ($query) => $query->where('dibuat_oleh', (int) $filter['petugas_id']))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(25);

        $data->setCollection($this->kartuStok->tempelKeterangan($data->getCollection()));

        return $data;
    }
}
