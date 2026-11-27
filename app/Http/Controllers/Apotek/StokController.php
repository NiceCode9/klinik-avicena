<?php

namespace App\Http\Controllers\Apotek;

use App\Http\Controllers\Controller;
use App\Models\Master\Obat;
use App\Services\Apotek\StokService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

class StokController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('izin:apotek.stok,lihat', only: ['index', 'show']),
        ];
    }

    public function index(Request $request, StokService $stok): View
    {
        $cari = trim((string) $request->query('cari', ''));
        $filter = (string) $request->query('filter', '');
        $batasHari = $stok->batasPeringatanKedaluwarsaHari();

        $query = $stok->queryDaftarStok()
            ->with('satuan')
            ->orderBy('mtr_obat.nama');

        if ($cari !== '') {
            $query->where('mtr_obat.nama', 'like', '%'.$cari.'%');
        }

        if ($filter === 'menipis') {
            $query->whereRaw('COALESCE(stok.stok_tersedia, 0) < mtr_obat.stok_minimum');
        } elseif ($filter === 'kedaluwarsa') {
            $query->whereDate('stok.kedaluwarsa_terdekat', '<=', today()->addDays($batasHari));
        }

        return view('apotek.stok.index', [
            'data' => $query->paginate(25)->withQueryString(),
            'cari' => $cari,
            'filter' => $filter,
            'batasHari' => $batasHari,
            'peringatan' => $stok->ringkasanPeringatan($batasHari),
        ]);
    }

    public function show(Request $request, Obat $obat, StokService $stok): View
    {
        $batchId = $request->integer('batch');

        $batch = $obat->stokBatch()
            ->orderBy('tanggal_kedaluwarsa')
            ->orderBy('id')
            ->get();

        if ($batchId > 0 && ! $batch->contains('id', $batchId)) {
            abort(404);
        }

        $mutasi = $obat->mutasiStok()
            ->with(['stokBatch', 'pembuat'])
            ->when($batchId > 0, fn ($query) => $query->where('stok_batch_id', $batchId))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        return view('apotek.stok.show', [
            'obat' => $obat->loadMissing('satuan'),
            'batch' => $batch,
            'mutasi' => $mutasi,
            'batchTerpilih' => $batchId,
            'stokTersedia' => $stok->saldo($obat),
            'batasHari' => $stok->batasPeringatanKedaluwarsaHari(),
        ]);
    }
}
