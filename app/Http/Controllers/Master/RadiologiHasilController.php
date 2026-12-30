<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Http\Requests\Master\SimpanLampiranRadiologiRequest;
use App\Models\Master\Dokter;
use App\Models\Rad\Lampiran;
use App\Models\Rad\Permintaan;
use App\Models\Rad\PermintaanDetail;
use App\Models\Sys\LogAktivitas;
use App\Services\Erm\Exceptions\DataTerkunciException;
use App\Services\Rad\RadiologiService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RadiologiHasilController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('izin:rad.hasil,lihat', only: ['index', 'edit', 'cetak', 'unduhLampiran']),
            new Middleware('izin:rad.hasil,tambah', only: ['update', 'simpanLampiran', 'hapusLampiran']),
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
        $dokterList = Dokter::where('aktif', true)->orderBy('nama')->get();

        return view('rad.hasil.edit', compact('permintaan', 'dokterList'));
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
        } catch (DataTerkunciException|\InvalidArgumentException $e) {
            return redirect()->route('radiologi-hasil.edit', $permintaan)->with('galat', $e->getMessage());
        } catch (\Throwable $e) {
            report($e);

            return redirect()->route('radiologi-hasil.edit', $permintaan)->with('galat', 'Terjadi kesalahan saat menyimpan hasil. Coba lagi.');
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
        } catch (DataTerkunciException|\InvalidArgumentException $e) {
            return redirect()->route('radiologi-hasil.edit', $permintaan)->with('galat', $e->getMessage());
        } catch (\Throwable $e) {
            report($e);

            return redirect()->route('radiologi-hasil.edit', $permintaan)->with('galat', 'Terjadi kesalahan saat mengunci hasil. Coba lagi.');
        }

        return redirect()->route('radiologi-hasil.index')->with('sukses', 'Hasil dikunci.');
    }

    public function simpanLampiran(SimpanLampiranRadiologiRequest $request, Permintaan $permintaan, PermintaanDetail $detail, RadiologiService $layanan): RedirectResponse
    {
        $this->pastikanDetailMilikPermintaan($permintaan, $detail);

        try {
            $layanan->tambahLampiran($detail, $request->file('berkas'), $request->user());
        } catch (DataTerkunciException $e) {
            return redirect()->route('radiologi-hasil.edit', $permintaan)->with('galat', $e->getMessage());
        }

        return redirect()->route('radiologi-hasil.edit', $permintaan)->with('sukses', 'Lampiran berhasil diunggah.');
    }

    public function hapusLampiran(Permintaan $permintaan, PermintaanDetail $detail, Lampiran $lampiran, RadiologiService $layanan): RedirectResponse
    {
        $this->pastikanLampiranMilik($permintaan, $detail, $lampiran);

        try {
            $layanan->hapusLampiran($lampiran, request()->user());
        } catch (DataTerkunciException $e) {
            return redirect()->route('radiologi-hasil.edit', $permintaan)->with('galat', $e->getMessage());
        }

        return redirect()->route('radiologi-hasil.edit', $permintaan)->with('sukses', 'Lampiran berhasil dihapus.');
    }

    public function unduhLampiran(Permintaan $permintaan, PermintaanDetail $detail, Lampiran $lampiran): StreamedResponse
    {
        $this->pastikanLampiranMilik($permintaan, $detail, $lampiran);

        if (! Storage::disk('radiologi')->exists($lampiran->path)) {
            abort(404, 'Berkas lampiran tidak ditemukan.');
        }

        LogAktivitas::catat(request()->user(), 'unduh_lampiran_radiologi', 'rad_lampiran', $lampiran->id);

        return Storage::disk('radiologi')->download($lampiran->path, $lampiran->nama_asli);
    }

    private function pastikanDetailMilikPermintaan(Permintaan $permintaan, PermintaanDetail $detail): void
    {
        abort_unless((int) $detail->permintaan_id === (int) $permintaan->id, 404);
    }

    private function pastikanLampiranMilik(Permintaan $permintaan, PermintaanDetail $detail, Lampiran $lampiran): void
    {
        $this->pastikanDetailMilikPermintaan($permintaan, $detail);
        abort_unless((int) $lampiran->permintaan_detail_id === (int) $detail->id, 404);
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
