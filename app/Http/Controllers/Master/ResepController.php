<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Http\Requests\Master\BatalkanResepRequest;
use App\Http\Requests\Master\SimpanResepRequest;
use App\Models\Erm\Pemeriksaan;
use App\Models\Erm\Resep;
use App\Models\Master\Obat;
use App\Models\Sys\LogAktivitas;
use App\Services\Erm\ResepService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;
use InvalidArgumentException;

class ResepController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('izin:erm.resep,lihat', only: ['index', 'show', 'cetak', 'pratinjau']),
            new Middleware('izin:erm.resep,tambah', only: ['create', 'store', 'riwayat', 'cariObat']),
            new Middleware('izin:erm.resep,ubah', only: ['edit', 'update', 'batalkan']),
        ];
    }

    public function index(): View
    {
        $data = Resep::with('pemeriksaan.kunjungan.pasien', 'resepItem')->orderByDesc('created_at')->paginate(20);

        return view('master.resep.index', ['data' => $data]);
    }

    public function create(Request $request, ResepService $layanan): View
    {
        $pemeriksaan = null;
        if ($request->query('pemeriksaan_id')) {
            $pemeriksaan = Pemeriksaan::with('kunjungan.pasien', 'poli', 'dokter')->find($request->query('pemeriksaan_id'));

            if ($pemeriksaan && ! $pemeriksaan->bolehDiubahOleh($request->user())) {
                abort(403);
            }
        }

        return view('master.resep.create', [
            'pemeriksaan' => $pemeriksaan,
            ...$layanan->dataReferensiForm(),
            'riwayat' => $pemeriksaan ? $layanan->riwayatSebelumnya($pemeriksaan) : null,
        ]);
    }

    public function store(SimpanResepRequest $request, ResepService $layanan): RedirectResponse|JsonResponse
    {
        $pemeriksaan = Pemeriksaan::findOrFail($request->input('pemeriksaan_id'));
        if (! $pemeriksaan->bolehDiubahOleh($request->user())) {
            abort(403);
        }

        $aktif = Resep::where('pemeriksaan_id', $pemeriksaan->id)
            ->where('status', '!=', 'batal')
            ->latest('id')
            ->first();

        if ($aktif !== null && $aktif->status !== 'diterbitkan') {
            $pesan = ResepService::pesanResepAktif($aktif);

            if ($request->wantsJson()) {
                return response()->json(['message' => $pesan], 422);
            }

            return back()->withErrors(['resep' => $pesan])->withInput();
        }

        try {
            $resep = $aktif !== null
                ? $layanan->perbaruiDenganItem($aktif, $request->validated('items'), $request->user())
                : $layanan->buatDenganItem($pemeriksaan, $request->validated('items'), $request->user());
        } catch (InvalidArgumentException $e) {
            if ($request->wantsJson()) {
                return response()->json(['message' => $e->getMessage()], 422);
            }

            return back()->withErrors(['resep' => $e->getMessage()])->withInput();
        }

        if ($request->wantsJson()) {
            return response()->json(['pesan' => 'Resep dibuat.', 'id' => $resep->id], 201);
        }

        return redirect()->route('resep.show', $resep)->with('sukses', 'Resep dibuat.');
    }

    public function edit(Request $request, Resep $resep, ResepService $layanan): View
    {
        if (! $resep->pemeriksaan->bolehDiubahOleh($request->user())) {
            abort(403);
        }

        $resep->load([
            'pemeriksaan.kunjungan.pasien',
            'pemeriksaan.poli',
            'pemeriksaan.dokter',
            'resepItem.resepRacikanBahan',
        ]);

        return view('master.resep.edit', [
            'resep' => $resep,
            ...$layanan->dataReferensiForm(),
            'itemAwal' => $layanan->payloadRiwayat($resep),
        ]);
    }

    public function update(SimpanResepRequest $request, Resep $resep, ResepService $layanan): RedirectResponse
    {
        if (! $resep->pemeriksaan->bolehDiubahOleh($request->user())) {
            abort(403);
        }

        try {
            $layanan->perbaruiDenganItem($resep, $request->validated('items'), $request->user());
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['resep' => $e->getMessage()])->withInput();
        }

        return redirect()->route('resep.show', $resep)->with('sukses', 'Resep diperbarui.');
    }

    public function batalkan(BatalkanResepRequest $request, Resep $resep, ResepService $layanan): RedirectResponse
    {
        if (! $resep->pemeriksaan->bolehDiubahOleh($request->user())) {
            abort(403);
        }

        try {
            $layanan->batalkan($resep, $request->user(), (string) $request->validated('alasan'));
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['resep' => $e->getMessage()])->withInput();
        }

        return redirect()->route('resep.index')->with('sukses', 'Resep dibatalkan.');
    }

    public function cariObat(Request $request, ResepService $layanan): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        $perPage = (int) $request->query('per_page', 10);
        $perPage = in_array($perPage, [10, 25, 50, 100], true) ? $perPage : 10;
        $page = max(1, (int) $request->query('page', 1));

        $query = Obat::with('satuan')->where('aktif', true)->orderBy('nama');

        if ($q !== '') {
            $pola = '%'.addcslashes($q, '%_\\').'%';
            $query->where(fn ($sub) => $sub
                ->where('nama', 'like', $pola)
                ->orWhere('kode', 'like', $pola)
                ->orWhere('zat_aktif', 'like', $pola));
        }

        $total = $query->count();
        $obatList = $query->forPage($page, $perPage)->get();
        $stokMap = $layanan->stokTersedia();

        $data = $obatList->map(function (Obat $obat) use ($stokMap) {
            $stok = (float) ($stokMap[$obat->id] ?? 0.0);
            $angka = rtrim(rtrim(number_format($stok, 3, '.', ''), '0'), '.');

            return [
                'id' => $obat->id,
                'kode' => $obat->kode,
                'nama' => $obat->nama,
                'jenis' => $obat->satuan?->nama ?? '-',
                'satuan' => $obat->satuan?->nama ?? '-',
                'zat_aktif' => $obat->zat_aktif ?? '',
                'komposisi' => $obat->komposisi ?? '',
                'stok' => $stok,
                'stok_label' => ($angka === '' ? '0' : $angka).' '.($obat->satuan?->nama ?? ''),
            ];
        })->values();

        return response()->json([
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'last_page' => max(1, (int) ceil($total / $perPage)),
            'data' => $data,
        ]);
    }

    public function pratinjau(Request $request, ResepService $layanan): JsonResponse
    {
        $pemeriksaan = Pemeriksaan::findOrFail($request->query('pemeriksaan_id'));

        $resep = Resep::query()
            ->where('pemeriksaan_id', $pemeriksaan->id)
            ->where('status', '!=', 'batal')
            ->with(['resepItem.obat.satuan', 'resepItem.resepRacikanBahan'])
            ->latest('id')
            ->first();

        return response()->json([
            'no_resep' => $resep?->no_resep,
            'status' => $resep?->status,
            'items' => $resep ? $layanan->payloadRiwayat($resep) : [],
        ]);
    }

    public function riwayat(Request $request, ResepService $layanan): JsonResponse
    {
        $pemeriksaan = Pemeriksaan::with('kunjungan.pasien')->findOrFail($request->query('pemeriksaan_id'));
        if (! $pemeriksaan->bolehDiubahOleh($request->user())) {
            abort(403);
        }
        $riwayat = $layanan->riwayatSebelumnya($pemeriksaan);

        return response()->json([
            'no_resep' => $riwayat?->no_resep,
            'items' => $riwayat ? $layanan->payloadRiwayat($riwayat) : [],
        ]);
    }

    public function show(Resep $resep): View
    {
        $resep->load(
            'pemeriksaan.kunjungan.pasien',
            'dokter',
            'resepItem.obat.satuan',
            'resepItem.racikan',
            'resepItem.resepRacikanBahan.obat',
            'resepItem.resepRacikanBahan.satuan',
        );

        return view('master.resep.show', [
            'resep' => $resep,
            'bolehUbah' => $resep->status === 'diterbitkan'
                && $resep->pemeriksaan->bolehDiubahOleh(request()->user()),
        ]);
    }

    public function cetak(Resep $resep): View
    {
        $resep->load(
            'pemeriksaan.kunjungan.pasien',
            'dokter',
            'resepItem.obat.satuan',
            'resepItem.resepRacikanBahan.obat',
            'resepItem.resepRacikanBahan.satuan',
        );

        LogAktivitas::catat(request()->user(), 'cetak_resep', 'erm_resep', $resep->id);

        return view('master.resep.cetak', ['resep' => $resep]);
    }
}
