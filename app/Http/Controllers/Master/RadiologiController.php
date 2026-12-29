<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Http\Requests\Master\SimpanRadiologiRequest;
use App\Models\Master\Radiologi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

class RadiologiController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('izin:master.radiologi,lihat', only: ['index']),
            new Middleware('izin:master.radiologi,tambah', only: ['create', 'store']),
            new Middleware('izin:master.radiologi,ubah', only: ['edit', 'update']),
            new Middleware('izin:master.radiologi,hapus', only: ['destroy']),
        ];
    }

    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));

        $data = Radiologi::query()
            ->when($q !== '', function ($query) use ($q) {
                $query->where(function ($sub) use ($q) {
                    $sub->where('nama', 'like', "%{$q}%")
                        ->orWhere('kode', 'like', "%{$q}%")
                        ->orWhere('bidang', 'like', "%{$q}%");
                });
            })
            ->orderBy('nama')
            ->paginate(15)
            ->withQueryString();

        return view('master.radiologi.index', compact('data', 'q'));
    }

    public function create(): View
    {
        return view('master.radiologi.create');
    }

    public function store(SimpanRadiologiRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $data['aktif'] = $request->boolean('aktif');
        Radiologi::create($data);

        return redirect()->route('radiologi.index')->with('sukses', 'Data radiologi berhasil ditambahkan.');
    }

    public function edit(Radiologi $radiologi): View
    {
        return view('master.radiologi.edit', ['radiologi' => $radiologi]);
    }

    public function update(SimpanRadiologiRequest $request, Radiologi $radiologi): RedirectResponse
    {
        $data = $request->validated();
        $data['aktif'] = $request->boolean('aktif');
        $radiologi->update($data);

        return redirect()->route('radiologi.index')->with('sukses', 'Data radiologi berhasil diperbarui.');
    }

    public function destroy(Radiologi $radiologi): RedirectResponse
    {
        $radiologi->delete();

        return redirect()->route('radiologi.index')->with('sukses', 'Data radiologi berhasil dihapus.');
    }
}
