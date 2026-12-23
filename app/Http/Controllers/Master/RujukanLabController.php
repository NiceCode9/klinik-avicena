<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Http\Requests\Master\SimpanRujukanLabRequest;
use App\Models\Erm\Pemeriksaan;
use App\Models\Erm\RujukanLab;
use App\Models\Master\PemeriksaanLab;
use App\Services\Erm\RujukanLabService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

class RujukanLabController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('izin:erm.rujukan_lab,lihat', only: ['index', 'show', 'pratinjau']),
            new Middleware('izin:erm.rujukan_lab,tambah', only: ['create', 'store']),
            new Middleware('izin:erm.rujukan_lab,ubah', only: ['batalkan']),
        ];
    }

    public function index(): View
    {
        $data = RujukanLab::with('pemeriksaan.kunjungan.pasien', 'rujukanLabDetail.pemeriksaanLab')->orderByDesc('created_at')->paginate(20);

        return view('master.rujukan_lab.index', ['data' => $data]);
    }

    public function create(Request $request): View
    {
        $pemeriksaan = null;
        if ($request->query('pemeriksaan_id')) {
            $pemeriksaan = Pemeriksaan::with('kunjungan.pasien')->find($request->query('pemeriksaan_id'));

            if ($pemeriksaan && ! $pemeriksaan->bolehDiubahOleh($request->user())) {
                abort(403);
            }
        }

        $kategori = in_array($request->query('kategori'), ['lab', 'radiologi'], true)
            ? $request->query('kategori')
            : null;

        $labList = PemeriksaanLab::where('aktif', true)
            ->when($kategori, fn ($q) => $q->where('kategori', $kategori))
            ->orderBy('nama')
            ->get();

        return view('master.rujukan_lab.create', [
            'pemeriksaan' => $pemeriksaan,
            'labList' => $labList,
            'kategori' => $kategori,
        ]);
    }

    public function store(SimpanRujukanLabRequest $request, RujukanLabService $layanan): RedirectResponse|JsonResponse
    {
        $pemeriksaan = Pemeriksaan::findOrFail($request->input('pemeriksaan_id'));
        if (! $pemeriksaan->bolehDiubahOleh($request->user())) {
            abort(403);
        }
        $rujukan = $layanan->buat($pemeriksaan, $request->input('pemeriksaan_lab_ids'), $request->input('catatan'), $request->user());

        if ($request->wantsJson()) {
            return response()->json(['pesan' => 'Rujukan lab dibuat.', 'id' => $rujukan->id], 201);
        }

        if ($request->input('asal') === 'erm') {
            return redirect()->route('pemeriksaan.edit', $pemeriksaan)->with('sukses', 'Rujukan lab dibuat.');
        }

        return redirect()->route('rujukan-lab.index')->with('sukses', 'Rujukan lab dibuat.');
    }

    public function batalkan(RujukanLab $rujukanLab, Request $request, RujukanLabService $layanan): RedirectResponse|JsonResponse
    {
        $request->validate(['alasan' => ['required', 'string', 'max:255']]);

        $pemeriksaan = $rujukanLab->pemeriksaan;
        if (! $pemeriksaan || ! $pemeriksaan->bolehDiubahOleh($request->user())) {
            abort(403);
        }

        try {
            $layanan->batalkan($rujukanLab, (string) $request->input('alasan'), $request->user());
        } catch (\InvalidArgumentException $e) {
            if ($request->wantsJson()) {
                return response()->json(['message' => $e->getMessage()], 422);
            }

            return back()->withErrors(['rujukan' => $e->getMessage()])->withInput();
        }

        if ($request->wantsJson()) {
            return response()->json(['pesan' => 'Rujukan dibatalkan.', 'id' => $rujukanLab->id]);
        }

        return redirect()->route('rujukan-lab.show', $rujukanLab)->with('sukses', 'Rujukan dibatalkan.');
    }

    public function pratinjau(Pemeriksaan $pemeriksaan, Request $request): JsonResponse
    {
        $kategori = $request->query('kategori', 'lab');
        if (! in_array($kategori, ['lab', 'radiologi'], true)) {
            abort(422, 'Kategori pratinjau tidak valid.');
        }

        $data = $pemeriksaan->rujukanLab()
            ->with(['rujukanLabDetail.pemeriksaanLab', 'permintaan.permintaanDetail.hasil', 'permintaan.spesimen'])
            ->orderByDesc('created_at')
            ->get()
            ->map(function (RujukanLab $rujukan) use ($kategori) {
                $items = $rujukan->rujukanLabDetail
                    ->map(fn ($detail) => $detail->pemeriksaanLab)
                    ->filter(fn ($lab) => $lab !== null && $lab->kategori === $kategori)
                    ->map(fn ($lab) => ['kode' => $lab->kode, 'nama' => $lab->nama])
                    ->values();

                $permintaan = $rujukan->permintaan->first();
                $adaHasil = $permintaan !== null
                    && $permintaan->permintaanDetail->contains(fn ($detail) => $detail->hasil->isNotEmpty());
                $adaSpesimen = $permintaan !== null
                    && ($permintaan->spesimen->isNotEmpty()
                        || $permintaan->permintaanDetail->contains(fn ($detail) => $detail->spesimen_id !== null));
                $bisaDibatalkan = $permintaan !== null
                    && $permintaan->status === 'menunggu'
                    && ! $permintaan->dikunci
                    && ! $adaHasil
                    && ! $adaSpesimen;

                return [
                    'id' => $rujukan->id,
                    'tanggal' => $rujukan->created_at?->format('d-m-Y H:i'),
                    'catatan' => $rujukan->catatan_klinis,
                    'items' => $items,
                    'status' => $permintaan?->status,
                    'bisa_dibatalkan' => $bisaDibatalkan,
                ];
            })
            ->filter(fn (array $baris) => $baris['items']->isNotEmpty() && $baris['status'] !== 'batal')
            ->values();

        return response()->json(['data' => $data]);
    }

    public function show(RujukanLab $rujukanLab): View
    {
        $rujukanLab->load('pemeriksaan.kunjungan.pasien', 'rujukanLabDetail.pemeriksaanLab', 'permintaan');

        return view('master.rujukan_lab.show', ['rujukanLab' => $rujukanLab]);
    }
}
