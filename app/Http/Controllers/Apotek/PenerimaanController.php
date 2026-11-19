<?php

namespace App\Http\Controllers\Apotek;

use App\Http\Controllers\Controller;
use App\Http\Requests\Apotek\SimpanPenerimaanRequest;
use App\Models\Apotek\Penerimaan;
use App\Models\Master\Obat;
use App\Models\Master\Supplier;
use App\Services\Apotek\PenerimaanService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;
use InvalidArgumentException;

class PenerimaanController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('izin:apotek.penerimaan,lihat', only: ['index', 'show']),
            new Middleware('izin:apotek.penerimaan,tambah', only: ['create', 'store', 'cariObat']),
        ];
    }

    public function index(): View
    {
        return view('apotek.penerimaan.index', [
            'data' => Penerimaan::with(['supplier', 'penerima'])
                ->latest('tanggal_terima')
                ->latest('id')
                ->paginate(20),
        ]);
    }

    public function create(): View
    {
        $detailLama = old('detail', []);
        $idObat = is_array($detailLama)
            ? collect($detailLama)->pluck('obat_id')->filter()
            : collect();

        return view('apotek.penerimaan.create', [
            'supplier' => Supplier::orderBy('nama')->get(),
            'obatTerpilih' => Obat::whereIn('id', $idObat)->pluck('nama', 'id'),
        ]);
    }

    public function cariObat(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));

        if (mb_strlen($q) < 2) {
            return response()->json([]);
        }

        $hasil = Obat::query()
            ->where('aktif', true)
            ->where(function ($b) use ($q) {
                $b->where('nama', 'like', '%'.$q.'%')
                    ->orWhere('kode', 'like', '%'.$q.'%');
            })
            ->with('satuan:id,nama')
            ->orderBy('nama')
            ->limit(20)
            ->get(['id', 'kode', 'nama', 'satuan_id']);

        return response()->json($hasil);
    }

    public function store(SimpanPenerimaanRequest $request, PenerimaanService $layanan): RedirectResponse
    {
        try {
            $penerimaan = $layanan->simpan($request->validated(), $request->user());
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['penerimaan' => $e->getMessage()])->withInput();
        }

        return redirect()
            ->route('penerimaan.show', $penerimaan)
            ->with('sukses', 'Penerimaan obat berhasil disimpan.');
    }

    public function show(Penerimaan $penerimaan): View
    {
        $penerimaan->load([
            'supplier',
            'penerima',
            'penerimaanDetail.obat',
            'penerimaanDetail.stokBatch',
        ]);

        return view('apotek.penerimaan.show', compact('penerimaan'));
    }
}
