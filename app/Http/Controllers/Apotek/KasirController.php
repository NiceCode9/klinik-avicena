<?php

namespace App\Http\Controllers\Apotek;

use App\Http\Controllers\Controller;
use App\Http\Requests\Billing\BatalkanTagihanRequest;
use App\Http\Requests\Billing\BayarTagihanRequest;
use App\Models\Billing\Pembayaran;
use App\Models\Billing\Shift;
use App\Models\Billing\Tagihan;
use App\Models\Master\MetodeBayar;
use App\Models\User;
use App\Services\Billing\PembayaranService;
use App\Services\Billing\SetoranDokterService;
use App\Services\Billing\ShiftService;
use App\Services\Billing\TagihanService;
use App\Services\Erm\Exceptions\DataTerkunciException;
use App\Services\Registrasi\StatusKunjunganService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;
use InvalidArgumentException;

class KasirController extends Controller implements HasMiddleware
{
    public function __construct(
        private ShiftService $shift,
        private SetoranDokterService $setoran,
        private TagihanService $tagihan,
    ) {}

    public static function middleware(): array
    {
        return [
            new Middleware('izin:apotek.kasir,lihat', only: ['index', 'kwitansi']),
            new Middleware('izin:apotek.kasir,tambah', only: ['formBayar', 'bayar', 'bukaShift']),
            new Middleware('izin:apotek.kasir,ubah', only: ['tutupShift']),
            new Middleware('izin:apotek.kasir,hapus', only: ['formBatalkan', 'batalkan']),
        ];
    }

    public function index(Request $request): View
    {
        $shift = $this->shiftTerbuka($request->user());

        return view('kasir.index', [
            'data' => Tagihan::query()
                ->where('jenis', 'farmasi')
                ->where('status', 'belum_bayar')
                ->with(['kunjungan.pasien', 'penjualanUmum.pasien'])
                ->oldest('id')
                ->paginate(20),
            'shift' => $shift,
            'rekap' => $shift === null ? collect() : $this->setoran->rekap($shift),
            'jenis' => 'farmasi',
            'prefix' => 'apotek-kasir',
            'kodeMenu' => 'apotek.kasir',
            'judul' => 'Kasir Apotek',
            'tampilkanSetoran' => true,
        ]);
    }

    public function formBayar(Tagihan $tagihan): View
    {
        $this->pastikanTagihan($tagihan);
        $tagihan->load(['tagihanDetail', 'kunjungan.pasien', 'penjualanUmum.pasien', 'pembayaran']);

        $dibayar = bcadd((string) $tagihan->pembayaran->sum('jumlah_bayar'), '0', 2);

        return view('kasir.bayar', [
            'tagihan' => $tagihan,
            'dibayar' => $dibayar,
            'sisa' => bcsub((string) $tagihan->total, $dibayar, 2),
            'pasien' => $this->namaPasien($tagihan),
            'metode' => MetodeBayar::where('aktif', true)->orderBy('nama')->get(),
            'jenis' => 'farmasi',
            'prefix' => 'apotek-kasir',
            'kodeMenu' => 'apotek.kasir',
            'judul' => 'Bayar Tagihan',
        ]);
    }

    public function bayar(BayarTagihanRequest $request, Tagihan $tagihan, PembayaranService $layanan): RedirectResponse
    {
        $this->pastikanTagihan($tagihan);

        try {
            $pembayaran = $layanan->bayar(
                $tagihan,
                MetodeBayar::findOrFail($request->integer('metode_bayar_id')),
                (string) $request->input('jumlah'),
                $request->user(),
                $request->input('nama_bank'),
                $request->input('nama_pengirim'),
                $request->input('no_referensi'),
            );
        } catch (DataTerkunciException|InvalidArgumentException $e) {
            return back()->withErrors(['bayar' => $e->getMessage()])->withInput();
        }

        return redirect()->route('apotek-kasir.kwitansi', $pembayaran);
    }

    public function formBatalkan(Tagihan $tagihan): View|RedirectResponse
    {
        $this->pastikanTagihan($tagihan);

        if ($tagihan->pembayaran()->exists()) {
            return redirect()->route('apotek-kasir.index')
                ->withErrors(['batalkan' => 'Tagihan yang sudah memiliki pembayaran tidak dapat dibatalkan.']);
        }

        $tagihan->load('tagihanDetail');

        return view('kasir.batalkan', [
            'tagihan' => $tagihan,
            'pasien' => $this->namaPasien($tagihan),
            'prefix' => 'apotek-kasir',
            'kodeMenu' => 'apotek.kasir',
            'judul' => 'Batalkan Tagihan',
        ]);
    }

    public function batalkan(BatalkanTagihanRequest $request, Tagihan $tagihan, StatusKunjunganService $status): RedirectResponse
    {
        $this->pastikanTagihan($tagihan);

        try {
            $this->tagihan->batalkan($tagihan, $request->user(), (string) $request->input('alasan'));
        } catch (DataTerkunciException|InvalidArgumentException $e) {
            return back()->withErrors(['batalkan' => $e->getMessage()])->withInput();
        }

        if ($tagihan->kunjungan_id !== null) {
            $status->sinkron($tagihan->kunjungan, $request->user());
        }

        return redirect()->route('apotek-kasir.index')->with('sukses', 'Tagihan dibatalkan.');
    }

    public function kwitansi(Pembayaran $pembayaran): View
    {
        abort_unless($pembayaran->tagihan?->jenis === 'farmasi', 404);

        $pembayaran->load([
            'tagihan.tagihanDetail',
            'tagihan.kunjungan.pasien',
            'tagihan.penjualanUmum.pasien',
            'metodeBayar',
            'kasir',
            'shift',
        ]);

        return view('kasir.kwitansi', ['pembayaran' => $pembayaran, 'prefix' => 'apotek-kasir']);
    }

    public function bukaShift(Request $request): RedirectResponse
    {
        try {
            $this->shift->buka($request->user());
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['shift' => $e->getMessage()]);
        }

        return back()->with('sukses', 'Shift dibuka.');
    }

    public function tutupShift(Request $request): RedirectResponse
    {
        $shift = $this->shiftTerbuka($request->user());

        if ($shift === null) {
            return back()->withErrors(['shift' => 'Tidak ada shift terbuka.']);
        }

        try {
            $this->shift->tutup($shift, $request->user());
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['shift' => $e->getMessage()]);
        }

        return back()->with('sukses', 'Shift ditutup.');
    }

    private function shiftTerbuka(User $pengguna): ?Shift
    {
        return Shift::where('pengguna_id', $pengguna->id)->where('status', 'terbuka')->first();
    }

    private function pastikanTagihan(Tagihan $tagihan): void
    {
        abort_unless($tagihan->jenis === 'farmasi', 404);
        abort_if($tagihan->status !== 'belum_bayar', 403, 'Tagihan sudah tidak dapat diproses.');
    }

    private function namaPasien(Tagihan $tagihan): string
    {
        return $tagihan->kunjungan?->pasien?->nama_lengkap
            ?? $tagihan->penjualanUmum?->pasien?->nama_lengkap
            ?? $tagihan->penjualanUmum?->nama_pembeli
            ?? '-';
    }
}
