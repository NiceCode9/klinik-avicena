<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\Master\Dokter;
use App\Models\Rad\Permintaan;
use App\Services\Erm\Exceptions\DataTerkunciException;
use App\Services\Rad\RadiologiService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

class RadiologiAntreanController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('izin:rad.antrean,lihat', only: ['index']),
            new Middleware('izin:rad.antrean,ubah', only: ['mulai', 'ubahDokter']),
        ];
    }

    public function index(Request $request): View
    {
        $tanggal = trim((string) $request->query('tanggal', today()->toDateString()));
        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $tanggal, $bagian) || ! checkdate((int) $bagian[2], (int) $bagian[3], (int) $bagian[1])) {
            $tanggal = today()->toDateString();
        }
        $q = trim((string) $request->query('q', ''));

        $permintaan = Permintaan::with(['antrean', 'kunjungan.pasien', 'dokter', 'permintaanDetail.radiologi'])
            ->whereHas('kunjungan', fn ($query) => $query->whereDate('tanggal_kunjungan', $tanggal))
            ->when($q !== '', function ($query) use ($q) {
                $query->where(function ($query) use ($q) {
                    $query->where('no_permintaan', 'like', "%{$q}%")
                        ->orWhereHas('kunjungan', fn ($kunjungan) => $kunjungan
                            ->where('no_kunjungan', 'like', "%{$q}%")
                            ->orWhereHas('pasien', fn ($pasien) => $pasien
                                ->where('no_rekam_medis', 'like', "%{$q}%")
                                ->orWhere('nama_lengkap', 'like', "%{$q}%")));
                });
            })
            ->orderByDesc('created_at')
            ->paginate(20)
            ->withQueryString();

        $dokterList = Dokter::where('aktif', true)->orderBy('nama')->get();

        return view('rad.antrean.index', compact('permintaan', 'tanggal', 'q', 'dokterList'));
    }

    public function mulai(Permintaan $permintaan, Request $request, RadiologiService $layanan): RedirectResponse
    {
        try {
            $layanan->mulaiProses($permintaan, $request->user());
        } catch (DataTerkunciException|\InvalidArgumentException $e) {
            return redirect()->route('radiologi-antrean.index')->with('galat', $e->getMessage() !== '' ? $e->getMessage() : 'Data terkunci.');
        }

        return redirect()->route('radiologi-antrean.index')->with('sukses', 'Proses radiologi dimulai.');
    }

    public function ubahDokter(Permintaan $permintaan, Request $request, RadiologiService $layanan): RedirectResponse
    {
        $request->validate(['dokter_id' => ['required', 'integer', 'exists:mtr_dokter,id']]);

        try {
            $layanan->ubahDokter($permintaan, Dokter::findOrFail((int) $request->input('dokter_id')), $request->user());
        } catch (DataTerkunciException) {
            return redirect()->route('radiologi-antrean.index')->with('galat', 'Data terkunci.');
        }

        return redirect()->route('radiologi-antrean.index')->with('sukses', 'Dokter radiologi diperbarui.');
    }
}
