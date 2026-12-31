<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Http\Requests\Master\SimpanPemeriksaanLabRequest;
use App\Models\Master\ParameterLab;
use App\Models\Master\PemeriksaanLab;
use App\Services\Master\PemeriksaanLabService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

class PemeriksaanLabController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('izin:master.pemeriksaan_lab,lihat', only: ['index']),
            new Middleware('izin:master.pemeriksaan_lab,tambah', only: ['create', 'store']),
            new Middleware('izin:master.pemeriksaan_lab,ubah', only: ['edit', 'update']),
            new Middleware('izin:master.pemeriksaan_lab,hapus', only: ['destroy']),
        ];
    }

    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));

        $data = PemeriksaanLab::query()
            ->withCount('parameterLab')
            ->when($q !== '', function ($query) use ($q) {
                $query->where(function ($sub) use ($q) {
                    $sub->where('kode', 'like', "%{$q}%")
                        ->orWhere('nama', 'like', "%{$q}%")
                        ->orWhere('bidang', 'like', "%{$q}%");
                });
            })
            ->orderBy('kode')
            ->paginate(10)
            ->withQueryString();

        return view('master.pemeriksaan_lab.index', compact('data', 'q'));
    }

    public function create(): View
    {
        return view('master.pemeriksaan_lab.create', [
            'parameterKatalog' => ParameterLab::orderBy('nama_parameter')->get(),
        ]);
    }

    public function store(SimpanPemeriksaanLabRequest $request, PemeriksaanLabService $layanan): RedirectResponse
    {
        $layanan->buat($request->validated());

        return redirect()->route('pemeriksaan-lab.index')->with('sukses', 'Data pemeriksaan lab berhasil ditambahkan.');
    }

    public function edit(PemeriksaanLab $pemeriksaanLab): View
    {
        $pemeriksaanLab->load('parameterLab');

        return view('master.pemeriksaan_lab.edit', [
            'pemeriksaanLab' => $pemeriksaanLab,
            'parameterKatalog' => ParameterLab::whereNotIn('id', $pemeriksaanLab->parameterLab->pluck('id'))
                ->orderBy('nama_parameter')
                ->get(),
        ]);
    }

    public function update(
        SimpanPemeriksaanLabRequest $request,
        PemeriksaanLab $pemeriksaanLab,
        PemeriksaanLabService $layanan,
    ): RedirectResponse {
        $layanan->perbarui($pemeriksaanLab, $request->validated());

        return redirect()->route('pemeriksaan-lab.index')->with('sukses', 'Data pemeriksaan lab berhasil diperbarui.');
    }

    public function destroy(PemeriksaanLab $pemeriksaanLab, PemeriksaanLabService $layanan): RedirectResponse
    {
        $layanan->hapus($pemeriksaanLab);

        return redirect()->route('pemeriksaan-lab.index')->with('sukses', 'Data pemeriksaan lab berhasil dihapus.');
    }
}
