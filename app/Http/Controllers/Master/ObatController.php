<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Http\Requests\Master\ImporObatRequest;
use App\Http\Requests\Master\SimpanObatRequest;
use App\Models\Master\KategoriObat;
use App\Models\Master\Obat;
use App\Models\Master\Satuan;
use App\Services\Master\ObatImporService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;
use InvalidArgumentException;

class ObatController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('izin:master.obat,lihat', only: ['index']),
            new Middleware('izin:master.obat,tambah', only: ['create', 'store', 'impor', 'simpanImpor', 'template']),
            new Middleware('izin:master.obat,ubah', only: ['edit', 'update']),
            new Middleware('izin:master.obat,hapus', only: ['destroy']),
        ];
    }

    public function index(): View
    {
        return view('master.obat.index', [
            'data' => Obat::with(['kategoriObat', 'satuan'])->orderBy('nama')->paginate(10),
        ]);
    }

    public function create(): View
    {
        return view('master.obat.create', $this->pilihan());
    }

    public function store(SimpanObatRequest $request): RedirectResponse
    {
        Obat::create($request->validated());

        return redirect()->route('obat.index')->with('sukses', 'Data obat berhasil ditambahkan.');
    }

    public function edit(Obat $obat): View
    {
        return view('master.obat.edit', ['obat' => $obat] + $this->pilihan());
    }

    public function update(SimpanObatRequest $request, Obat $obat): RedirectResponse
    {
        $obat->update($request->validated());

        return redirect()->route('obat.index')->with('sukses', 'Data obat berhasil diperbarui.');
    }

    public function impor(): View
    {
        return view('master.obat.impor');
    }

    public function template(): Response
    {
        $csv = implode(',', ['ID Brg', 'Nama (Unit)', 'Satuan', 'Kategori', 'Stock Limit', 'Margin', 'Golongan'])."\n";

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="template-impor-obat.csv"',
        ]);
    }

    public function simpanImpor(ImporObatRequest $request, ObatImporService $layanan): RedirectResponse
    {
        try {
            $ringkasan = $layanan->impor($request->file('berkas'), $request->user());
        } catch (InvalidArgumentException $e) {
            return redirect()->route('obat.impor')
                ->withErrors(['berkas' => $e->getMessage()])
                ->withInput();
        }

        return redirect()->route('obat.impor')->with('ringkasan', $ringkasan);
    }

    public function destroy(Obat $obat): RedirectResponse
    {
        $obat->delete();

        return redirect()->route('obat.index')->with('sukses', 'Data obat berhasil dihapus.');
    }

    /**
     * @return array{daftarKategori: Collection, daftarSatuan: Collection}
     */
    private function pilihan(): array
    {
        return [
            'daftarKategori' => KategoriObat::orderBy('nama')->get(),
            'daftarSatuan' => Satuan::orderBy('nama')->get(),
        ];
    }
}
