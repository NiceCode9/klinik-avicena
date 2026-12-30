<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Http\Requests\Master\SimpanRadiologiMandiriRequest;
use App\Models\Master\Dokter;
use App\Models\Master\Poli;
use App\Models\Master\Radiologi;
use App\Models\Rad\Permintaan;
use App\Services\Rad\RadiologiMandiriService;
use App\Services\Registrasi\Exceptions\NikTidakValidException;
use App\Services\Registrasi\PendaftaranService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

class RadiologiMandiriController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('izin:pendaftaran.radiologi_mandiri,lihat', only: ['index']),
            new Middleware('izin:pendaftaran.radiologi_mandiri,tambah', only: ['create', 'store', 'dokter']),
        ];
    }

    public function __construct(private RadiologiMandiriService $layanan) {}

    public function index(): View
    {
        $permintaan = Permintaan::where('sumber', 'mandiri')
            ->with(['kunjungan.pasien', 'dokter'])
            ->latest()
            ->paginate(20);

        return view('pendaftaran.radiologi-mandiri.index', compact('permintaan'));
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

        $pemeriksaan = Radiologi::where('aktif', true)->orderBy('nama')->get();

        return view('pendaftaran.radiologi-mandiri.create', [
            'nik' => $nik,
            'pasien' => $pasien,
            'tidakDitemukan' => $tidakDitemukan,
            'nikError' => $nikError,
            'pemeriksaan' => $pemeriksaan,
        ]);
    }

    public function store(SimpanRadiologiMandiriRequest $request): RedirectResponse
    {
        $permintaan = $this->layanan->daftarkan($request->user(), $request->validated());

        return redirect()->route('radiologi-mandiri.index')
            ->with('sukses', 'Pendaftaran radiologi mandiri berhasil ('.$permintaan->no_permintaan.').');
    }

    public function dokter(): JsonResponse
    {
        $poliRadIds = Poli::where('kode', 'RAD')->pluck('id');

        $query = Dokter::where('aktif', true);

        if ($poliRadIds->isNotEmpty()) {
            $query->orderByRaw('CASE WHEN poli_id IN (?) THEN 0 ELSE 1 END', [$poliRadIds]);
        }

        $dokter = $query->orderBy('nama')->get(['id', 'nama', 'poli_id']);

        return response()->json($dokter);
    }
}
