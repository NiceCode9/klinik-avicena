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
            new Middleware('izin:apotek.retur_supplier,ubah', only: ['edit', 'update', 'kirim', 'terima', 'batal']),
        ];
    }

    public function index(): View
    {
        return view('apotek.retur-supplier.index', [
            'data' => ReturSupplier::with([
                'supplier' => fn ($query) => $query->withTrashed(),
                'penerimaan',
                'petugas',
            ])
                ->latest('tanggal')
                ->latest('id')
                ->paginate(20),
        ]);
    }

    public function create(Request $request): View
    {
        $penerimaan = null;
        $batch = collect();
        $q = trim((string) $request->query('q', ''));

        if ($request->filled('penerimaan_id')) {
            $penerimaan = Penerimaan::with(['supplier' => fn ($query) => $query->withTrashed()])
                ->findOrFail($request->integer('penerimaan_id'));
            $batch = StokBatch::with(['obat', 'penerimaanDetail'])
                ->whereHas('penerimaanDetail', fn ($query) => $query->where('penerimaan_id', $penerimaan->id))
                ->where('jumlah_sisa', '>', 0)
                ->orderBy('tanggal_kedaluwarsa')
                ->orderBy('id')
                ->get();
        }

        $daftarPenerimaan = Penerimaan::with(['supplier' => fn ($query) => $query->withTrashed()])
            ->where('status', 'aktif')
            ->when($q !== '', fn ($query) => $query->where(function ($b) use ($q) {
                $b->where('no_faktur', 'like', '%'.$q.'%')
                    ->orWhereHas('supplier', fn ($s) => $s->withTrashed()->where('nama', 'like', '%'.$q.'%'));
            }))
            ->latest('tanggal_terima')
            ->latest('id')
            ->limit(100)
            ->get();

        return view('apotek.retur-supplier.create', [
            'retur' => null,
            'penerimaan' => $penerimaan,
            'batch' => $batch,
            'daftarPenerimaan' => $daftarPenerimaan,
        ]);
    }

    public function edit(ReturSupplier $retur): View
    {
        abort_unless($retur->status === 'draf', 403, 'Retur yang sudah diproses tidak dapat diubah.');

        $retur->load('returSupplierDetail');
        $penerimaan = Penerimaan::with(['supplier' => fn ($query) => $query->withTrashed()])
            ->findOrFail($retur->penerimaan_id);
        $idBatchDraf = $retur->returSupplierDetail->pluck('stok_batch_id')->all();

        $batch = StokBatch::with(['obat', 'penerimaanDetail'])
            ->whereHas('penerimaanDetail', fn ($query) => $query->where('penerimaan_id', $penerimaan->id))
            ->where(function ($query) use ($idBatchDraf) {
                $query->where('jumlah_sisa', '>', 0);

                if ($idBatchDraf !== []) {
                    $query->orWhereIn('id', $idBatchDraf);
                }
            })
            ->orderBy('tanggal_kedaluwarsa')
            ->orderBy('id')
            ->get();

        return view('apotek.retur-supplier.create', [
            'retur' => $retur,
            'penerimaan' => $penerimaan,
            'batch' => $batch,
            'daftarPenerimaan' => collect(),
        ]);
    }

    public function update(SimpanReturSupplierRequest $request, ReturSupplier $retur, ReturSupplierService $layanan): RedirectResponse
    {
        abort_unless($retur->status === 'draf', 403, 'Retur yang sudah diproses tidak dapat diubah.');

        try {
            $layanan->perbarui($retur, $request->validated(), $request->user());
        } catch (InvalidArgumentException|StokTidakCukupException $e) {
            return redirect()
                ->route('retur-supplier.edit', $retur)
                ->withErrors(['retur' => $e->getMessage()])
                ->withInput();
        }

        return redirect()
            ->route('retur-supplier.show', $retur)
            ->with('sukses', 'Perubahan retur supplier disimpan.');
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
            'supplier' => fn ($query) => $query->withTrashed(),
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
