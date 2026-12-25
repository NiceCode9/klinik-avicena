<?php

namespace App\Http\Controllers\Apotek;

use App\Http\Controllers\Controller;
use App\Http\Requests\Apotek\SimpanPenjualanRequest;
use App\Models\Apotek\PenjualanUmum;
use App\Models\Master\Obat;
use App\Models\Master\Pasien;
use App\Services\Apotek\Exceptions\StokTidakCukupException;
use App\Services\Apotek\PenjualanUmumService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;
use InvalidArgumentException;

class PenjualanUmumController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('izin:apotek.penjualan,lihat', only: ['index', 'show']),
            new Middleware('izin:apotek.penjualan,tambah', only: ['create', 'store', 'cariPasien']),
        ];
    }

    public function index(): View
    {
        return view('apotek.penjualan.index', [
            'data' => PenjualanUmum::with(['pasien', 'petugas'])
                ->latest('tanggal')
                ->latest('id')
                ->paginate(20),
        ]);
    }

    public function create(): View
    {
        $detailLama = old('detail', []);
        $idObat = is_array($detailLama)
            ? collect($detailLama)->pluck('obat_id')->filter()
            : collect();

        return view('apotek.penjualan.create', [
            'obatTerpilih' => Obat::whereIn('id', $idObat)->pluck('nama', 'id'),
            'pasienTerpilih' => old('pasien_id') ? Pasien::find(old('pasien_id')) : null,
        ]);
    }

    public function store(SimpanPenjualanRequest $request, PenjualanUmumService $layanan): RedirectResponse|JsonResponse
    {
        try {
            $penjualan = $layanan->simpan($request->validated(), $request->user());
        } catch (InvalidArgumentException|StokTidakCukupException $e) {
            return $request->expectsJson()
                ? response()->json(['message' => $e->getMessage()], 422)
                : back()->withErrors(['penjualan' => $e->getMessage()])->withInput();
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Penjualan berhasil disimpan.',
                'url_bayar' => $penjualan->tagihan
                    ? route('apotek-kasir.bayar.form', $penjualan->tagihan)
                    : route('apotek-kasir.index'),
            ]);
        }

        return redirect()
            ->route('penjualan-umum.show', $penjualan)
            ->with('sukses', 'Penjualan berhasil disimpan.');
    }

    public function show(PenjualanUmum $penjualan): View
    {
        $penjualan->load([
            'pasien',
            'petugas',
            'kunjungan',
            'penjualanUmumDetail.obat.satuan',
            'penjualanUmumDetail.stokBatch',
        ]);

        return view('apotek.penjualan.show', compact('penjualan'));
    }

    public function cariPasien(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));

        if (mb_strlen($q) < 2) {
            return response()->json([]);
        }

        $hasil = Pasien::query()
            ->where(function ($b) use ($q) {
                $b->where('nama_lengkap', 'like', '%'.$q.'%')
                    ->orWhere('no_rekam_medis', 'like', '%'.$q.'%');
            })
            ->orderBy('nama_lengkap')
            ->limit(20)
            ->get(['id', 'no_rekam_medis', 'nama_lengkap']);

        return response()->json($hasil);
    }
}
