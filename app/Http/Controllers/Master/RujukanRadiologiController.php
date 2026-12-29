<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Http\Requests\Master\SimpanRujukanRadiologiRequest;
use App\Models\Erm\Pemeriksaan;
use App\Models\Erm\RujukanRadiologi;
use App\Services\Erm\RujukanRadiologiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

class RujukanRadiologiController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('izin:erm.rujukan_radiologi,lihat', only: ['index', 'pratinjau']),
            new Middleware('izin:erm.rujukan_radiologi,tambah', only: ['store']),
            new Middleware('izin:erm.rujukan_radiologi,ubah', only: ['batalkan']),
        ];
    }

    public function index(): View
    {
        $data = RujukanRadiologi::with('pemeriksaan.kunjungan.pasien', 'rujukanRadiologiDetail.radiologi', 'permintaan')
            ->orderByDesc('created_at')->paginate(20);

        return view('master.rujukan_radiologi.index', ['data' => $data]);
    }

    public function store(SimpanRujukanRadiologiRequest $request, RujukanRadiologiService $layanan): RedirectResponse|JsonResponse
    {
        $pemeriksaan = Pemeriksaan::findOrFail($request->input('pemeriksaan_id'));
        if (! $pemeriksaan->bolehDiubahOleh($request->user())) {
            abort(403);
        }
        $rujukan = $layanan->buat($pemeriksaan, $request->input('radiologi_ids'), $request->input('catatan'), $request->user());

        if ($request->wantsJson()) {
            return response()->json(['pesan' => 'Rujukan radiologi dibuat.', 'id' => $rujukan->id], 201);
        }

        if ($request->input('asal') === 'erm') {
            return redirect()->route('pemeriksaan.edit', $pemeriksaan)->with('sukses', 'Rujukan radiologi dibuat.');
        }

        return redirect()->route('rujukan-radiologi.index')->with('sukses', 'Rujukan radiologi dibuat.');
    }

    public function batalkan(RujukanRadiologi $rujukanRadiologi, Request $request, RujukanRadiologiService $layanan): RedirectResponse|JsonResponse
    {
        $request->validate(['alasan' => ['required', 'string', 'max:255']]);

        $pemeriksaan = $rujukanRadiologi->pemeriksaan;
        if (! $pemeriksaan || ! $pemeriksaan->bolehDiubahOleh($request->user())) {
            abort(403);
        }

        try {
            $layanan->batalkan($rujukanRadiologi, (string) $request->input('alasan'), $request->user());
        } catch (\InvalidArgumentException $e) {
            if ($request->wantsJson()) {
                return response()->json(['message' => $e->getMessage()], 422);
            }

            return back()->withErrors(['rujukan' => $e->getMessage()])->withInput();
        }

        if ($request->wantsJson()) {
            return response()->json(['pesan' => 'Rujukan dibatalkan.', 'id' => $rujukanRadiologi->id]);
        }

        return redirect()->route('rujukan-radiologi.index')->with('sukses', 'Rujukan dibatalkan.');
    }

    public function pratinjau(Pemeriksaan $pemeriksaan): JsonResponse
    {
        $data = $pemeriksaan->rujukanRadiologi()
            ->with(['rujukanRadiologiDetail.radiologi', 'permintaan.permintaanDetail.hasil', 'permintaan.lampiran'])
            ->orderByDesc('created_at')
            ->get()
            ->map(function (RujukanRadiologi $rujukan) {
                $items = $rujukan->rujukanRadiologiDetail
                    ->map(fn ($detail) => $detail->radiologi)
                    ->filter(fn ($rad) => $rad !== null)
                    ->map(fn ($rad) => ['kode' => $rad->kode, 'nama' => $rad->nama])
                    ->values();

                $permintaan = $rujukan->permintaan->first();
                $adaHasil = $permintaan !== null
                    && $permintaan->permintaanDetail->contains(fn ($detail) => $detail->hasil !== null);
                $adaLampiran = $permintaan !== null && $permintaan->lampiran->isNotEmpty();
                $bisaDibatalkan = $permintaan !== null
                    && $permintaan->status === 'menunggu'
                    && ! $permintaan->dikunci
                    && ! $adaHasil
                    && ! $adaLampiran;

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
}
