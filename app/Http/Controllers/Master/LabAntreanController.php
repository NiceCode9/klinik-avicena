<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\Lab\Permintaan;
use App\Models\Master\Dokter;
use App\Services\Erm\Exceptions\DataTerkunciException;
use App\Services\Lab\LabService;
use App\Services\SatuSehat\SinkronisasiService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

class LabAntreanController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('izin:lab.antrean,lihat', only: ['index']),
            new Middleware('izin:lab.antrean,ubah', only: ['mulai', 'ubahDokter']),
        ];
    }

    public function index(Request $request): View
    {
        $tanggal = trim((string) $request->query('tanggal', today()->toDateString()));
        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $tanggal, $bagian) || ! checkdate((int) $bagian[2], (int) $bagian[3], (int) $bagian[1])) {
            $tanggal = today()->toDateString();
        }
        $q = trim((string) $request->query('q', ''));

        $permintaan = Permintaan::with(['antrean', 'kunjungan.pasien', 'dokter', 'permintaanDetail.pemeriksaanLab'])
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

        return view('lab.antrean.index', compact('permintaan', 'tanggal', 'q'));
    }

    public function mulai(Permintaan $permintaan, Request $request, LabService $layanan): RedirectResponse
    {
        $layanan->mulaiProses($permintaan, $request->user());

        return redirect()->route('lab-antrean.index')->with('sukses', 'Proses lab dimulai.');
    }

    public function ubahDokter(Permintaan $permintaan, Request $request, LabService $layanan, SinkronisasiService $sinkronisasi): RedirectResponse
    {
        $request->validate(['dokter_id' => ['required', 'integer', 'exists:mtr_dokter,id']]);

        try {
            $permintaan = $layanan->ubahDokter($permintaan, Dokter::findOrFail((int) $request->input('dokter_id')), $request->user());
        } catch (DataTerkunciException) {
            return redirect()->route('lab-antrean.index')->with('galat', 'Data terkunci.');
        }

        $sinkronisasi->jadwalkanPembaruanServiceRequest($permintaan);

        return redirect()->route('lab-antrean.index')->with('sukses', 'Dokter lab diperbarui.');
    }
}
