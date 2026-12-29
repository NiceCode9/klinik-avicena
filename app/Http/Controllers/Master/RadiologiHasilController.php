<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\Master\Dokter;
use App\Models\Rad\Permintaan;
use App\Models\Sys\LogAktivitas;
use App\Services\Rad\RadiologiService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

class RadiologiHasilController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('izin:rad.hasil,lihat', only: ['index', 'edit', 'cetak']),
            new Middleware('izin:rad.hasil,tambah', only: ['update']),
            new Middleware('izin:rad.hasil,ubah', only: ['kunci']),
        ];
    }

    public function index(): View
    {
        $permintaan = Permintaan::with(['kunjungan.pasien', 'dokter'])
            ->orderByDesc('created_at')
            ->paginate(20);

        return view('rad.hasil.index', compact('permintaan'));
    }

    public function edit(Permintaan $permintaan): View
    {
        $permintaan->load(['kunjungan.pasien', 'dokter', 'permintaanDetail.radiologi', 'permintaanDetail.hasil', 'permintaanDetail.lampiran']);

        return view('rad.hasil.edit', compact('permintaan'));
    }

    public function update(Request $request, Permintaan $permintaan, RadiologiService $layanan): RedirectResponse
    {
        if ($permintaan->dikunci) {
            return redirect()->route('radiologi-hasil.edit', $permintaan)->with('galat', 'Data terkunci.');
        }

        $request->validate([
            'hasil' => ['nullable', 'array'],
            'hasil.*' => ['nullable', 'array'],
            'hasil.*.temuan' => ['nullable', 'string'],
            'hasil.*.kesimpulan' => ['nullable', 'string'],
        ]);

        try {
            $layanan->simpanHasilPermintaan($permintaan, (array) $request->input('hasil', []), $request->user());
        } catch (\Throwable $e) {
            return redirect()->route('radiologi-hasil.edit', $permintaan)->with('galat', $e->getMessage());
        }

        return redirect()->route('radiologi-hasil.edit', $permintaan)->with('sukses', 'Hasil disimpan.');
    }

    public function kunci(Request $request, Permintaan $permintaan, RadiologiService $layanan): RedirectResponse
    {
        if ($request->filled('dokter_id')) {
            $request->validate(['dokter_id' => ['required', 'integer', 'exists:mtr_dokter,id']]);
        }

        try {
            $layanan->kunci($permintaan, $request->user(), $request->filled('dokter_id') ? Dokter::findOrFail((int) $request->input('dokter_id')) : null);
        } catch (\Throwable $e) {
            return redirect()->route('radiologi-hasil.edit', $permintaan)->with('galat', $e->getMessage());
        }

        return redirect()->route('radiologi-hasil.index')->with('sukses', 'Hasil dikunci.');
    }

    public function cetak(Permintaan $permintaan): View
    {
        if (! $permintaan->dikunci) {
            abort(403, 'Hasil radiologi belum dikunci.');
        }

        $permintaan->load(['kunjungan.pasien', 'dokter', 'permintaanDetail.radiologi', 'permintaanDetail.hasil', 'permintaanDetail.lampiran']);

        LogAktivitas::catat(request()->user(), 'cetak_hasil_radiologi', 'rad_permintaan', $permintaan->id);

        return view('rad.hasil.cetak', compact('permintaan'));
    }
}
