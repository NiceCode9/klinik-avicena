<?php

namespace App\Http\Controllers\Apotek;

use App\Http\Controllers\Controller;
use App\Http\Requests\Apotek\SimpanReturSupplierRequest;
use App\Models\Apotek\Penerimaan;
use App\Models\Apotek\ReturSupplier;
use App\Models\Apotek\StokBatch;
use App\Services\Apotek\Exceptions\StokTidakCukupException;
use App\Services\Apotek\ReturSupplierService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;
use InvalidArgumentException;

class ReturSupplierController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('izin:apotek.retur_supplier,lihat', only: ['index', 'show']),
            new Middleware('izin:apotek.retur_supplier,tambah', only: ['create', 'store']),
            new Middleware('izin:apotek.retur_supplier,ubah', only: ['kirim', 'terima', 'batal']),
        ];
    }

    public function index(): View
    {
        return view('apotek.retur-supplier.index', [
            'data' => ReturSupplier::with(['supplier', 'penerimaan', 'petugas'])
                ->latest('tanggal')
                ->latest('id')
                ->paginate(20),
        ]);
    }

    public function create(Request $request): View
    {
        $penerimaan = null;
        $batch = collect();

        if ($request->filled('penerimaan_id')) {
            $penerimaan = Penerimaan::with('supplier')->findOrFail($request->integer('penerimaan_id'));
            $batch = StokBatch::with(['obat', 'penerimaanDetail'])
                ->whereHas('penerimaanDetail', fn ($q) => $q->where('penerimaan_id', $penerimaan->id))
                ->where('jumlah_sisa', '>', 0)
                ->orderBy('tanggal_kedaluwarsa')
                ->orderBy('id')
                ->get();
        }

        return view('apotek.retur-supplier.create', [
            'penerimaan' => $penerimaan,
            'batch' => $batch,
            'daftarPenerimaan' => Penerimaan::with('supplier')
                ->latest('tanggal_terima')
                ->latest('id')
                ->limit(100)
                ->get(),
        ]);
    }

    public function store(SimpanReturSupplierRequest $request, ReturSupplierService $layanan): RedirectResponse
    {
        try {
            $retur = $layanan->simpan($request->validated(), $request->user());
        } catch (InvalidArgumentException|StokTidakCukupException $e) {
            return redirect()
                ->route('retur-supplier.create', ['penerimaan_id' => $request->integer('penerimaan_id')])
                ->withErrors(['retur' => $e->getMessage()])
                ->withInput();
        }

        return redirect()
            ->route('retur-supplier.show', $retur)
            ->with('sukses', 'Retur supplier berhasil disimpan sebagai draf.');
    }

    public function show(ReturSupplier $retur): View
    {
        $retur->load([
            'supplier',
            'penerimaan',
            'petugas',
            'returSupplierDetail.stokBatch.obat',
        ]);

        return view('apotek.retur-supplier.show', compact('retur'));
    }

    public function kirim(ReturSupplier $retur, ReturSupplierService $layanan, Request $request): RedirectResponse
    {
        try {
            $layanan->kirim($retur, $request->user());
        } catch (InvalidArgumentException|StokTidakCukupException $e) {
            return redirect()->route('retur-supplier.show', $retur)->withErrors(['retur' => $e->getMessage()]);
        }

        return redirect()
            ->route('retur-supplier.show', $retur)
            ->with('sukses', 'Retur berhasil dikirim. Stok sudah dipotong.');
    }

    public function terima(ReturSupplier $retur, ReturSupplierService $layanan, Request $request): RedirectResponse
    {
        try {
            $layanan->terima($retur, $request->user());
        } catch (InvalidArgumentException|StokTidakCukupException $e) {
            return redirect()->route('retur-supplier.show', $retur)->withErrors(['retur' => $e->getMessage()]);
        }

        return redirect()
            ->route('retur-supplier.show', $retur)
            ->with('sukses', 'Retur ditandai diterima supplier.');
    }

    public function batal(ReturSupplier $retur, ReturSupplierService $layanan, Request $request): RedirectResponse
    {
        try {
            $layanan->batal($retur, $request->user());
        } catch (InvalidArgumentException|StokTidakCukupException $e) {
            return redirect()->route('retur-supplier.show', $retur)->withErrors(['retur' => $e->getMessage()]);
        }

        return redirect()
            ->route('retur-supplier.show', $retur)
            ->with('sukses', 'Retur dibatalkan.');
    }
}
