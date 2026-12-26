<?php

namespace App\Http\Controllers\Apotek;

use App\Http\Controllers\Controller;
use App\Http\Requests\Apotek\FilterHistoryPembelianRequest;
use App\Models\Master\Supplier;
use App\Services\Apotek\HistoryPembelianService;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

class HistoryPembelianController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('izin:apotek.history_pembelian,lihat', only: ['index']),
        ];
    }

    public function index(FilterHistoryPembelianRequest $request, HistoryPembelianService $layanan): View
    {
        $filter = [
            'cari' => $request->validated('cari'),
            'supplier_id' => $request->validated('supplier_id'),
            'dari' => $request->validated('dari'),
            'sampai' => $request->validated('sampai'),
            'status_pembayaran' => $request->validated('status_pembayaran') ?? 'semua',
        ];

        if ($filter['status_pembayaran'] === 'semua') {
            $data = $layanan->queryDasar($filter)->paginate(20);
            $data->setCollection($layanan->tempelAtribut($data->getCollection()));
        } else {
            $semua = $layanan->daftar($filter);
            $halaman = max(1, (int) $request->query('page', 1));

            $data = new LengthAwarePaginator(
                $semua->slice(($halaman - 1) * 20, 20)->values(),
                $semua->count(),
                20,
                $halaman,
                ['path' => $request->url()],
            );
        }

        return view('apotek.history-pembelian.index', [
            'data' => $data->withQueryString(),
            'filter' => $filter,
            'daftarSupplier' => Supplier::withTrashed()->orderBy('nama')->get(),
        ]);
    }
}
