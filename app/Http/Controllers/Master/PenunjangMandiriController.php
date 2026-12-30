<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Http\Requests\Master\SimpanPenunjangMandiriRequest;
use App\Models\Master\Dokter;
use App\Models\Master\PemeriksaanLab;
use App\Models\Master\Poli;
use App\Models\Master\Radiologi;
use App\Models\Registrasi\Kunjungan;
use App\Services\Registrasi\Exceptions\NikTidakValidException;
use App\Services\Registrasi\PendaftaranService;
use App\Services\Registrasi\PenunjangMandiriService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

class PenunjangMandiriController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('izin:pendaftaran.penunjang_mandiri,lihat', only: ['index']),
            new Middleware('izin:pendaftaran.penunjang_mandiri,tambah', only: ['create', 'store']),
        ];
    }

    public function __construct(private PenunjangMandiriService $layanan) {}

    public function index(): View
    {
        $kunjungan = Kunjungan::where('jenis_kunjungan', 'penunjang_mandiri')
            ->with(['pasien', 'permintaan', 'permintaanRadiologi'])
            ->latest()
            ->paginate(20);

        return view('pendaftaran.penunjang-mandiri.index', compact('kunjungan'));
    }

    public function create(Request $request, PendaftaranService $pendaftaran): View
    {
        $nik = trim((string) $request->query('nik', ''));
        $pasien = null;
        $tidakDitemukan = false;
        $nikError = null;

        if ($nik !== '') {
            try {
                $pasien = $pendaftaran->cariByNik($nik);
            } catch (NikTidakValidException $e) {
                $nikError = $e->getMessage();
            }
            if ($nikError === null && $pasien === null) {
                $tidakDitemukan = true;
            }
        }

        return view('pendaftaran.penunjang-mandiri.create', [
            'nik' => $nik,
            'pasien' => $pasien,
            'tidakDitemukan' => $tidakDitemukan,
            'nikError' => $nikError,
            'pemeriksaanLab' => PemeriksaanLab::where('aktif', true)->orderBy('nama')->get(),
            'pemeriksaanRadiologi' => Radiologi::where('aktif', true)->orderBy('nama')->get(),
            'dokterLabList' => $this->dokterUrutPoli('LAB'),
            'dokterRadiologiList' => $this->dokterUrutPoli('RAD'),
        ]);
    }

    public function store(SimpanPenunjangMandiriRequest $request): RedirectResponse
    {
        $kunjungan = $this->layanan->daftarkan($request->user(), $request->validated());

        return redirect()->route('penunjang-mandiri.index')
            ->with('sukses', 'Pendaftaran penunjang mandiri berhasil ('.$kunjungan->no_kunjungan.').');
    }

    /**
     * @return Collection<int, Dokter>
     */
    private function dokterUrutPoli(string $kodePoli): Collection
    {
        $poliIds = Poli::where('kode', $kodePoli)->pluck('id');

        $query = Dokter::where('aktif', true);

        if ($poliIds->isNotEmpty()) {
            $query->orderByRaw('CASE WHEN poli_id IN (?) THEN 0 ELSE 1 END', [$poliIds]);
        }

        return $query->orderBy('nama')->get();
    }
}
