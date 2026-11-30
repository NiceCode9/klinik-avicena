<?php

namespace App\Http\Controllers\Apotek;

use App\Http\Controllers\Controller;
use App\Http\Requests\Apotek\PerbaruiOpnameRequest;
use App\Http\Requests\Apotek\SimpanOpnameRequest;
use App\Models\Apotek\Opname;
use App\Services\Apotek\OpnameService;
use App\Services\IzinService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;
use InvalidArgumentException;

class OpnameController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('izin:apotek.opname,lihat', only: ['index', 'show']),
            new Middleware('izin:apotek.opname,tambah', only: ['create', 'store']),
            new Middleware('izin:apotek.opname,ubah', only: ['update', 'final', 'muatBatch', 'batal']),
        ];
    }

    public function index(): View
    {
        return view('apotek.opname.index', [
            'data' => Opname::with('apoteker')
                ->withCount('opnameDetail')
                ->latest('tanggal')
                ->latest('id')
                ->paginate(20),
        ]);
    }

    public function create(): View
    {
        return view('apotek.opname.create', [
            'drafAktif' => Opname::where('status', 'draf')->latest('id')->first(),
        ]);
    }

    public function store(SimpanOpnameRequest $request, OpnameService $layanan): RedirectResponse
    {
        try {
            $opname = $layanan->simpan($request->validated(), $request->user());
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['opname' => $e->getMessage()])->withInput();
        }

        return redirect()
            ->route('opname.show', $opname)
            ->with('sukses', 'Draf opname berhasil dibuat.');
    }

    public function show(Request $request, Opname $opname): View
    {
        $opname->load([
            'apoteker',
            'opnameDetail.stokBatch.obat',
        ]);

        return view('apotek.opname.show', [
            'opname' => $opname,
            'bolehUbah' => IzinService::boleh($request->user(), 'apotek.opname', 'ubah'),
        ]);
    }

    public function update(PerbaruiOpnameRequest $request, Opname $opname, OpnameService $layanan): RedirectResponse
    {
        abort_unless($opname->status === 'draf', 403, 'Opname sudah final.');

        try {
            $layanan->perbarui($opname, $request->validated(), $request->user());
        } catch (InvalidArgumentException $e) {
            return redirect()
                ->route('opname.show', $opname)
                ->withErrors(['opname' => $e->getMessage()])
                ->withInput();
        }

        return redirect()
            ->route('opname.show', $opname)
            ->with('sukses', 'Stok fisik opname disimpan.');
    }

    public function final(PerbaruiOpnameRequest $request, Opname $opname, OpnameService $layanan): RedirectResponse
    {
        abort_unless($opname->status === 'draf', 403, 'Opname sudah final.');

        try {
            $layanan->finalkan($opname, $request->user(), $request->validated());
        } catch (InvalidArgumentException $e) {
            return redirect()
                ->route('opname.show', $opname)
                ->withErrors(['opname' => $e->getMessage()])
                ->withInput();
        }

        return redirect()
            ->route('opname.show', $opname)
            ->with('sukses', 'Opname difinalkan. Stok sudah disesuaikan.');
    }

    public function batal(Opname $opname, OpnameService $layanan, Request $request): RedirectResponse
    {
        abort_unless($opname->status === 'draf', 403, 'Opname sudah final.');

        try {
            $layanan->batal($opname, $request->user());
        } catch (InvalidArgumentException $e) {
            return redirect()->route('opname.show', $opname)->withErrors(['opname' => $e->getMessage()]);
        }

        return redirect()
            ->route('opname.show', $opname)
            ->with('sukses', 'Draf opname dibatalkan.');
    }

    public function muatBatch(Opname $opname, OpnameService $layanan, Request $request): RedirectResponse
    {
        abort_unless($opname->status === 'draf', 403, 'Opname sudah final.');

        $jumlah = $layanan->muatBatchBaru($opname, $request->user());

        return redirect()
            ->route('opname.show', $opname)
            ->with('sukses', $jumlah > 0 ? "{$jumlah} batch baru ditambahkan." : 'Tidak ada batch baru.');
    }
}
