<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Http\Requests\Registrasi\SimpanLabMandiriRequest;
use App\Models\Lab\Permintaan;
use App\Models\Master\Dokter;
use App\Models\Master\PemeriksaanLab;
use App\Models\Master\Poli;
use App\Services\Lab\LabMandiriService;
use App\Services\Registrasi\Exceptions\NikTidakValidException;
use App\Services\Registrasi\PendaftaranService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

class LabMandiriController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('izin:pendaftaran.lab_mandiri,lihat', only: ['index', 'show']),
            new Middleware('izin:pendaftaran.lab_mandiri,tambah', only: ['create', 'store', 'dokter']),
        ];
    }

    public function __construct(private LabMandiriService $layanan) {}

    public function index(): View
    {
        $permintaan = Permintaan::where('sumber', 'mandiri')
            ->with(['kunjungan.pasien', 'dokter'])
            ->latest()
            ->paginate(20);

        return view('pendaftaran.lab-mandiri.index', compact('permintaan'));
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

        $pemeriksaan = PemeriksaanLab::where('aktif', true)->orderBy('nama')->get();

        return view('pendaftaran.lab-mandiri.create', [
            'nik' => $nik,
            'pasien' => $pasien,
            'tidakDitemukan' => $tidakDitemukan,
            'nikError' => $nikError,
            'pemeriksaan' => $pemeriksaan,
        ]);
    }

    public function store(SimpanLabMandiriRequest $request): RedirectResponse
    {
        $permintaan = $this->layanan->daftarkan($request->user(), $request->validated());

        return redirect()->route('lab-mandiri.index')
            ->with('sukses', 'Pendaftaran lab mandiri berhasil ('.$permintaan->no_permintaan.').');
    }

    public function dokter(): JsonResponse
    {
        $poliLabIds = Poli::where('kode', 'LAB')->pluck('id');

        $query = Dokter::where('aktif', true);

        if ($poliLabIds->isNotEmpty()) {
            $query->orderByRaw('CASE WHEN poli_id IN (?) THEN 0 ELSE 1 END', [$poliLabIds]);
        }

        $dokter = $query->orderBy('nama')->get(['id', 'nama', 'poli_id']);

        return response()->json($dokter);
    }
}
