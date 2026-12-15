<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Http\Requests\Master\SimpanParameterLabRequest;
use App\Models\Master\ParameterLab;
use App\Services\Master\ParameterLabService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;
use InvalidArgumentException;

class ParameterLabController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('izin:master.parameter_lab,lihat', only: ['index']),
            new Middleware('izin:master.parameter_lab,tambah', only: ['create', 'store']),
            new Middleware('izin:master.parameter_lab,ubah', only: ['edit', 'update']),
            new Middleware('izin:master.parameter_lab,hapus', only: ['destroy']),
        ];
    }

    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));

        $data = ParameterLab::query()
            ->withCount('pemeriksaanLab')
            ->when($q !== '', function ($query) use ($q) {
                $query->where(function ($sub) use ($q) {
                    $sub->where('nama_parameter', 'like', "%{$q}%")
                        ->orWhere('kode_loinc', 'like', "%{$q}%")
                        ->orWhere('bidang', 'like', "%{$q}%");
                });
            })
            ->orderBy('bidang')
            ->orderBy('nama_parameter')
            ->paginate(15)
            ->withQueryString();

        return view('master.parameter_lab.index', compact('data', 'q'));
    }

    public function create(): View
    {
        return view('master.parameter_lab.create');
    }

    public function store(SimpanParameterLabRequest $request, ParameterLabService $layanan): RedirectResponse
    {
        $layanan->buat($request->validated());

        return redirect()->route('parameter-lab.index')->with('sukses', 'Data parameter lab berhasil ditambahkan.');
    }

    public function edit(ParameterLab $parameterLab): View
    {
        return view('master.parameter_lab.edit', ['parameterLab' => $parameterLab]);
    }

    public function update(SimpanParameterLabRequest $request, ParameterLab $parameterLab, ParameterLabService $layanan): RedirectResponse
    {
        $layanan->perbarui($parameterLab, $request->validated());

        return redirect()->route('parameter-lab.index')->with('sukses', 'Data parameter lab berhasil diperbarui.');
    }

    public function destroy(ParameterLab $parameterLab, ParameterLabService $layanan): RedirectResponse
    {
        try {
            $layanan->hapus($parameterLab);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['galat' => $e->getMessage()]);
        }

        return redirect()->route('parameter-lab.index')->with('sukses', 'Data parameter lab berhasil dihapus.');
    }
}
