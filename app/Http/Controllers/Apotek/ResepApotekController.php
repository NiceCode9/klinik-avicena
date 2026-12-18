<?php

namespace App\Http\Controllers\Apotek;

use App\Http\Controllers\Controller;
use App\Http\Requests\Apotek\BatalkanResepRequest;
use App\Models\Erm\Resep;
use App\Services\Apotek\Exceptions\StokTidakCukupException;
use App\Services\Apotek\RacikanService;
use App\Services\Apotek\ResepApotekService;
use App\Services\Erm\Exceptions\DataTerkunciException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;
use InvalidArgumentException;

class ResepApotekController extends Controller implements HasMiddleware
{
    private const STATUS = ['diterbitkan', 'divalidasi', 'diracik', 'diserahkan', 'batal'];

    public static function middleware(): array
    {
        return [
            new Middleware('izin:apotek.resep,lihat', only: ['index', 'show']),
            new Middleware('izin:apotek.resep,ubah', only: ['validasi', 'diracik', 'serahkan', 'batalkanValidasi', 'batalkan']),
        ];
    }

    public function index(Request $request): View
    {
        $status = (string) $request->query('status', 'menunggu');
        $cari = trim((string) $request->query('cari', ''));

        $query = Resep::query()
            ->with(['pemeriksaan.kunjungan.pasien', 'dokter', 'resepItem'])
            ->orderByDesc('id');

        if ($status === 'menunggu') {
            $query->whereIn('status', ['diterbitkan', 'divalidasi', 'diracik']);
        } elseif (in_array($status, self::STATUS, true)) {
            $query->where('status', $status);
        }

        if ($cari !== '') {
            $query->where(function ($b) use ($cari) {
                $b->where('no_resep', 'like', '%'.$cari.'%')
                    ->orWhereHas('pemeriksaan.kunjungan.pasien', fn ($q) => $q->where('nama_lengkap', 'like', '%'.$cari.'%'));
            });
        }

        return view('apotek.resep.index', [
            'data' => $query->paginate(25)->withQueryString(),
            'status' => $status,
            'cari' => $cari,
        ]);
    }

    public function show(Resep $resep, ResepApotekService $layanan): View
    {
        $resep->load([
            'pemeriksaan.kunjungan.pasien',
            'dokter',
            'apoteker',
            'resepItem.obat',
            'resepItem.racikan',
            'resepItem.resepRacikanBahan',
            'resepItem.resepRacikanBahan.obat',
            'resepItem.resepRacikanBahan.satuan',
            'resepItem.pengeluaranResep.stokBatch',
        ]);

        return view('apotek.resep.show', [
            'resep' => $resep,
            'ketersediaan' => $layanan->stokPerItem($resep),
            'kebutuhan' => $layanan->kebutuhanPerObat($resep),
        ]);
    }

    public function validasi(Resep $resep, Request $request, ResepApotekService $layanan): RedirectResponse
    {
        try {
            $layanan->validasi($resep, $request->user());
        } catch (InvalidArgumentException|StokTidakCukupException $e) {
            return back()->withErrors(['resep' => $e->getMessage()]);
        }

        return redirect()
            ->route('apotek-resep.show', $resep)
            ->with('sukses', 'Resep divalidasi. Stok tersedia untuk seluruh item.');
    }

    public function diracik(Resep $resep, Request $request, RacikanService $layanan): RedirectResponse
    {
        try {
            $layanan->selesaiDiracik($resep, $request->user());
        } catch (InvalidArgumentException|StokTidakCukupException $e) {
            return back()->withErrors(['resep' => $e->getMessage()]);
        }

        return redirect()
            ->route('apotek-resep.show', $resep)
            ->with('sukses', 'Racikan selesai diracik. Stok bahan sudah dipotong.');
    }

    public function serahkan(Resep $resep, Request $request, ResepApotekService $layanan): RedirectResponse
    {
        try {
            $layanan->serahkan($resep, $request->user());
        } catch (InvalidArgumentException|StokTidakCukupException|DataTerkunciException $e) {
            return back()->withErrors(['resep' => $e->getMessage()]);
        }

        return redirect()
            ->route('apotek-resep.show', $resep)
            ->with('sukses', 'Obat berhasil diserahkan.');
    }

    public function batalkanValidasi(Resep $resep, Request $request, ResepApotekService $layanan): RedirectResponse
    {
        try {
            $layanan->batalkanValidasi($resep, $request->user());
        } catch (InvalidArgumentException|StokTidakCukupException|DataTerkunciException $e) {
            return back()->withErrors(['resep' => $e->getMessage()]);
        }

        return redirect()
            ->route('apotek-resep.show', $resep)
            ->with('sukses', 'Validasi resep dibatalkan. Dokter dapat mengubah resep.');
    }

    public function batalkan(BatalkanResepRequest $request, Resep $resep, ResepApotekService $layanan): RedirectResponse
    {
        try {
            $layanan->batalkan($resep, $request->user(), (string) $request->validated('alasan'));
        } catch (InvalidArgumentException|StokTidakCukupException|DataTerkunciException $e) {
            return back()->withErrors(['resep' => $e->getMessage()])->withInput();
        }

        return redirect()
            ->route('apotek-resep.show', $resep)
            ->with('sukses', 'Resep dibatalkan.');
    }
}
