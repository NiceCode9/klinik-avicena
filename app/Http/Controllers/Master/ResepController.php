<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Http\Requests\Master\SimpanResepRequest;
use App\Models\Erm\Pemeriksaan;
use App\Models\Erm\Resep;
use App\Models\Master\Obat;
use App\Models\Master\Racikan;
use App\Models\Master\Satuan;
use App\Models\Sys\LogAktivitas;
use App\Services\Erm\ResepService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

class ResepController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('izin:erm.resep,lihat', only: ['index', 'show', 'cetak']),
            new Middleware('izin:erm.resep,tambah', only: ['create', 'store', 'riwayat']),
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

        $stok = $layanan->stokTersedia();
        $obatList = Obat::with('satuan')->where('aktif', true)->orderBy('nama')->get();
        $obatList->each(fn (Obat $obat) => $obat->stok_tersedia = $stok[$obat->id] ?? 0.0);
        $racikanList = Racikan::with('racikanBahan.obat', 'racikanBahan.satuan')->where('aktif', true)->orderBy('nama_menu')->get();

        return view('master.resep.create', [
            'pemeriksaan' => $pemeriksaan,
            'obatList' => $obatList,
            'racikanList' => $racikanList,
            'racikanTemplates' => $racikanList->mapWithKeys(fn (Racikan $racikan) => [
                $racikan->id => [
                    'nama' => $racikan->nama_menu,
                    'bahan' => $racikan->racikanBahan->map(fn ($bahan) => [
                        'obat_id' => $bahan->obat_id,
                        'jumlah_bahan' => (float) $bahan->jumlah,
                        'satuan_id' => $bahan->satuan_id,
                    ])->values()->all(),
                ],
            ])->all(),
            'satuanList' => Satuan::orderBy('nama')->get(),
            'riwayat' => $pemeriksaan ? $layanan->riwayatSebelumnya($pemeriksaan) : null,
        ]);
    }

    public function store(SimpanResepRequest $request, ResepService $layanan): RedirectResponse
    {
        $pemeriksaan = Pemeriksaan::findOrFail($request->input('pemeriksaan_id'));
        if (! $pemeriksaan->bolehDiubahOleh($request->user())) {
            abort(403);
        }
        $resep = $layanan->buatDenganItem($pemeriksaan, $request->validated('items'), $request->user());

        return redirect()->route('resep.show', $resep)->with('sukses', 'Resep dibuat.');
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

        return view('master.resep.show', ['resep' => $resep]);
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
