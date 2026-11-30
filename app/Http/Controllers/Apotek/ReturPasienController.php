<?php

namespace App\Http\Controllers\Apotek;

use App\Http\Controllers\Controller;
use App\Http\Requests\Apotek\SimpanReturPasienRequest;
use App\Models\Apotek\PenjualanUmum;
use App\Models\Apotek\ReturPasien;
use App\Models\Erm\Resep;
use App\Models\Master\Pasien;
use App\Services\Apotek\Exceptions\StokTidakCukupException;
use App\Services\Apotek\ReturPasienService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use InvalidArgumentException;

class ReturPasienController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('izin:apotek.retur_pasien,lihat', only: ['index', 'show']),
            new Middleware('izin:apotek.retur_pasien,tambah', only: ['create', 'store']),
            new Middleware('izin:apotek.retur_pasien,ubah', only: ['setujui']),
        ];
    }

    public function index(): View
    {
        return view('apotek.retur-pasien.index', [
            'data' => ReturPasien::with(['pasien', 'resep', 'penjualan'])
                ->latest('tanggal')
                ->latest('id')
                ->paginate(20),
        ]);
    }

    public function create(Request $request, ReturPasienService $layanan): View|RedirectResponse
    {
        $pasien = $request->filled('pasien_id') ? Pasien::findOrFail($request->integer('pasien_id')) : null;
        $sumberTipe = in_array($request->query('sumber_tipe'), ['resep', 'penjualan'], true)
            ? $request->query('sumber_tipe')
            : 'resep';

        $daftarSumber = $pasien !== null ? $this->daftarSumber($pasien, $sumberTipe) : collect();
        $sumber = null;
        $baris = collect();

        if ($pasien !== null && $request->filled('sumber_id')) {
            try {
                $hasil = $layanan->sumber($pasien, $sumberTipe, $request->integer('sumber_id'));
                $sumber = $hasil['sumber'];
                $baris = $hasil['baris']
                    ->filter(fn ($item) => bccomp((string) $item['tersedia'], '0', 2) > 0)
                    ->values();
            } catch (InvalidArgumentException $e) {
                return redirect()
                    ->route('retur-pasien.create', ['pasien_id' => $pasien->id, 'sumber_tipe' => $sumberTipe])
                    ->withErrors(['retur' => $e->getMessage()]);
            }
        }

        return view('apotek.retur-pasien.create', [
            'pasien' => $pasien,
            'sumberTipe' => $sumberTipe,
            'daftarSumber' => $daftarSumber,
            'sumber' => $sumber,
            'baris' => $baris,
        ]);
    }

    public function store(SimpanReturPasienRequest $request, ReturPasienService $layanan): RedirectResponse
    {
        try {
            $retur = $layanan->simpan($request->validated(), $request->user());
        } catch (InvalidArgumentException|StokTidakCukupException $e) {
            return redirect()
                ->route('retur-pasien.create', [
                    'pasien_id' => $request->integer('pasien_id'),
                    'sumber_tipe' => $request->input('sumber_tipe'),
                    'sumber_id' => $request->integer('sumber_id'),
                ])
                ->withErrors(['retur' => $e->getMessage()])
                ->withInput();
        }

        return redirect()
            ->route('retur-pasien.show', $retur)
            ->with('sukses', 'Retur pasien berhasil disimpan sebagai draf.');
    }

    public function show(ReturPasien $retur): View
    {
        $retur->load([
            'pasien',
            'resep',
            'penjualan',
            'penyetuju',
            'returPasienDetail' => fn ($query) => $query->with([
                'obat' => fn ($q) => $q->withTrashed(),
                'stokBatch',
            ]),
        ]);

        return view('apotek.retur-pasien.show', compact('retur'));
    }

    public function setujui(ReturPasien $retur, ReturPasienService $layanan, Request $request): RedirectResponse
    {
        abort_unless($retur->disetujui_oleh === null, 403, 'Retur sudah disetujui.');

        try {
            $layanan->setujui($retur, $request->user());
        } catch (InvalidArgumentException|StokTidakCukupException $e) {
            return redirect()->route('retur-pasien.show', $retur)->withErrors(['retur' => $e->getMessage()]);
        }

        return redirect()
            ->route('retur-pasien.show', $retur)
            ->with('sukses', 'Retur disetujui. Stok sudah dikembalikan ke batch asal.');
    }

    /**
     * @return Collection<int, Resep|PenjualanUmum>
     */
    private function daftarSumber(Pasien $pasien, string $tipe): Collection
    {
        if ($tipe === 'penjualan') {
            return PenjualanUmum::where('pasien_id', $pasien->id)
                ->whereIn('status', ['menunggu_bayar', 'lunas'])
                ->latest('id')
                ->limit(50)
                ->get();
        }

        return Resep::with('pemeriksaan.kunjungan')
            ->where('status', 'diserahkan')
            ->whereHas('pemeriksaan.kunjungan', fn ($query) => $query->where('pasien_id', $pasien->id))
            ->latest('id')
            ->limit(50)
            ->get();
    }
}
