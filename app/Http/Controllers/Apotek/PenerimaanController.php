<?php

namespace App\Http\Controllers\Apotek;

use App\Http\Controllers\Controller;
use App\Http\Requests\Apotek\BatalkanPenerimaanRequest;
use App\Http\Requests\Apotek\SimpanPenerimaanRequest;
use App\Models\Apotek\Penerimaan;
use App\Models\Apotek\StokBatch;
use App\Models\Master\MetodeBayar;
use App\Models\Master\Obat;
use App\Models\Master\Supplier;
use App\Services\Apotek\PenerimaanService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;
use InvalidArgumentException;

class PenerimaanController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('izin:apotek.penerimaan,lihat', only: ['index', 'show']),
            new Middleware('izin:apotek.penerimaan,tambah', only: ['create', 'store', 'cariObat', 'daftarObat']),
            new Middleware('izin:apotek.penerimaan,ubah', only: ['batalkan']),
        ];
    }

    public function index(Request $request): View
    {
        $cari = trim((string) $request->query('cari', ''));

        return view('apotek.penerimaan.index', [
            'data' => Penerimaan::with(['supplier', 'penerima'])
                ->when($cari !== '', function ($query) use ($cari) {
                    $query->where(function ($query) use ($cari) {
                        $query->where('apt_penerimaan.no_faktur', 'like', '%'.$cari.'%')
                            ->orWhereHas('supplier', fn ($query) => $query->where('nama', 'like', '%'.$cari.'%'));
                    });
                })
                ->latest('tanggal_terima')
                ->latest('id')
                ->paginate(20)
                ->withQueryString(),
            'cari' => $cari,
        ]);
    }

    public function create(): View
    {
        $detailLama = old('detail', []);
        $idObat = is_array($detailLama)
            ? collect($detailLama)->pluck('obat_id')->filter()
            : collect();

        return view('apotek.penerimaan.create', [
            'supplier' => Supplier::where('aktif', true)->orderBy('nama')->get(),
            'obatTerpilih' => Obat::whereIn('id', $idObat)->pluck('nama', 'id'),
        ]);
    }

    public function cariObat(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));

        if (mb_strlen($q) < 2) {
            return response()->json([]);
        }

        $hasil = Obat::query()
            ->where('aktif', true)
            ->where(function ($b) use ($q) {
                $b->where('nama', 'like', '%'.$q.'%')
                    ->orWhere('kode', 'like', '%'.$q.'%');
            })
            ->with('satuan:id,nama')
            ->orderBy('nama')
            ->limit(20)
            ->get(['id', 'kode', 'nama', 'satuan_id']);

        return response()->json($hasil);
    }

    public function daftarObat(Request $request): JsonResponse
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

        $stokMap = StokBatch::query()
            ->whereDate('tanggal_kedaluwarsa', '>=', today())
            ->groupBy('obat_id')
            ->selectRaw('obat_id, SUM(jumlah_sisa) as total')
            ->pluck('total', 'obat_id')
            ->map(fn ($totalStok) => (float) $totalStok);

        $data = $obatList->map(function (Obat $obat) use ($stokMap) {
            $stok = (float) ($stokMap[$obat->id] ?? 0.0);
            $angka = rtrim(rtrim(number_format($stok, 3, '.', ''), '0'), '.');

            return [
                'id' => $obat->id,
                'kode' => $obat->kode,
                'nama' => $obat->nama,
                'jenis' => Obat::GOLONGAN[$obat->golongan] ?? $obat->golongan,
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

    public function store(SimpanPenerimaanRequest $request, PenerimaanService $layanan): RedirectResponse
    {
        try {
            $penerimaan = $layanan->simpan($request->validated(), $request->user());
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['penerimaan' => $e->getMessage()])->withInput();
        }

        return redirect()
            ->route('penerimaan.show', $penerimaan)
            ->with('sukses', 'Penerimaan obat berhasil disimpan.');
    }

    public function show(Penerimaan $penerimaan): View
    {
        $penerimaan->load([
            'supplier',
            'penerima',
            'penerimaanDetail.obat',
            'pembayaranSupplier.metodeBayar',
            'pembayaranSupplier.dibayarOleh',
        ]);

        return view('apotek.penerimaan.show', [
            'penerimaan' => $penerimaan,
            'metodeBayar' => MetodeBayar::where('aktif', true)->orderBy('nama')->get(),
        ]);
    }

    public function batalkan(BatalkanPenerimaanRequest $request, Penerimaan $penerimaan, PenerimaanService $layanan): RedirectResponse
    {
        try {
            $layanan->batalkan($penerimaan, $request->user(), (string) $request->validated('alasan'));
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['penerimaan' => $e->getMessage()])->withInput();
        }

        return redirect()
            ->route('penerimaan.show', $penerimaan)
            ->with('sukses', 'Penerimaan berhasil dibatalkan.');
    }
}
