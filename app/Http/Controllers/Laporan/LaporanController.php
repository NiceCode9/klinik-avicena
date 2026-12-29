<?php

namespace App\Http\Controllers\Laporan;

use App\Exports\GolonganExport;
use App\Exports\PembelianExport;
use App\Exports\RingkasanPenjualanExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Laporan\FilterLaporanRequest;
use App\Models\Billing\Shift;
use App\Services\Billing\LaporanService;
use App\Services\Billing\SetoranDokterService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonInterface;
use Illuminate\Http\Response;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class LaporanController extends Controller implements HasMiddleware
{
    public function __construct(
        private LaporanService $laporan,
        private SetoranDokterService $setoran,
    ) {}

    public static function middleware(): array
    {
        return [
            new Middleware('izin:laporan.shift,lihat', only: ['shift']),
            new Middleware('izin:laporan.apotek,lihat', only: ['apotek', 'exportRingkasanExcel', 'exportGolonganExcel', 'exportPembelianExcel', 'exportRingkasanPdf', 'exportGolonganPdf', 'exportPembelianPdf']),
            new Middleware('izin:laporan.lab,lihat', only: ['lab']),
            new Middleware('izin:laporan.setoran_dokter,lihat', only: ['setoranDokter']),
        ];
    }

    public function shift(FilterLaporanRequest $request): View
    {
        [$dari, $sampai] = $this->rentang($request);
        $shiftId = $request->integer('shift_id') ?: null;
        $data = $this->laporan->rekapShift($dari, $sampai, $shiftId);

        return view('laporan.shift', [
            'dari' => $dari,
            'sampai' => $sampai,
            'shiftId' => $shiftId,
            'shiftList' => $this->shiftTerakhir(),
            'data' => $data,
            'total' => $this->laporan->total($data),
        ]);
    }

    public function apotek(FilterLaporanRequest $request): View
    {
        [$dari, $sampai] = $this->rentang($request);

        return view('laporan.apotek', [
            'dari' => $dari,
            'sampai' => $sampai,
            'hasil' => $this->laporan->penjualanApotek($dari, $sampai),
            'pembelian' => $this->laporan->pembelianPerSupplier($dari, $sampai),
        ]);
    }

    public function exportRingkasanExcel(FilterLaporanRequest $request): BinaryFileResponse
    {
        [$dari, $sampai] = $this->rentang($request);

        return Excel::download(new RingkasanPenjualanExport($dari, $sampai), $this->namaBerkas('ringkasan', $dari, $sampai, 'xlsx'));
    }

    public function exportGolonganExcel(FilterLaporanRequest $request): BinaryFileResponse
    {
        [$dari, $sampai] = $this->rentang($request);

        return Excel::download(new GolonganExport($dari, $sampai), $this->namaBerkas('golongan', $dari, $sampai, 'xlsx'));
    }

    public function exportPembelianExcel(FilterLaporanRequest $request): BinaryFileResponse
    {
        [$dari, $sampai] = $this->rentang($request);

        return Excel::download(new PembelianExport($dari, $sampai), $this->namaBerkas('pembelian', $dari, $sampai, 'xlsx'));
    }

    private function namaBerkas(string $card, CarbonInterface $dari, CarbonInterface $sampai, string $ekstensi): string
    {
        return 'lap-apotek-'.$card.'-'.$dari->toDateString().'-'.$sampai->toDateString().'.'.$ekstensi;
    }

    public function exportRingkasanPdf(FilterLaporanRequest $request): Response
    {
        [$dari, $sampai] = $this->rentang($request);

        return Pdf::loadView('laporan.ringkasan-print', [
            'dari' => $dari,
            'sampai' => $sampai,
            'hasil' => $this->laporan->penjualanApotek($dari, $sampai),
            'rincian' => $this->laporan->penjualanDetail($dari, $sampai),
            'jasa' => $this->laporan->penjualanJasaPerResep($dari, $sampai),
        ])->setPaper('a4', 'landscape')->download($this->namaBerkas('ringkasan', $dari, $sampai, 'pdf'));
    }

    public function exportGolonganPdf(FilterLaporanRequest $request): Response
    {
        [$dari, $sampai] = $this->rentang($request);

        return Pdf::loadView('laporan.golongan-print', [
            'dari' => $dari,
            'sampai' => $sampai,
            'hasil' => $this->laporan->penjualanApotek($dari, $sampai),
            'rincian' => $this->laporan->penjualanDetail($dari, $sampai),
        ])->setPaper('a4', 'landscape')->download($this->namaBerkas('golongan', $dari, $sampai, 'pdf'));
    }

    public function exportPembelianPdf(FilterLaporanRequest $request): Response
    {
        [$dari, $sampai] = $this->rentang($request);

        return Pdf::loadView('laporan.pembelian-print', [
            'dari' => $dari,
            'sampai' => $sampai,
            'pembelian' => $this->laporan->pembelianPerSupplier($dari, $sampai),
            'pembelianDetail' => $this->laporan->pembelianDetail($dari, $sampai),
        ])->setPaper('a4', 'landscape')->download($this->namaBerkas('pembelian', $dari, $sampai, 'pdf'));
    }

    public function lab(FilterLaporanRequest $request): View
    {
        [$dari, $sampai] = $this->rentang($request);

        $data = $this->laporan->pendapatanLab($dari, $sampai);
        $dataRadiologi = $this->laporan->pendapatanRadiologi($dari, $sampai);

        return view('laporan.lab', [
            'dari' => $dari,
            'sampai' => $sampai,
            'data' => $data,
            'total' => $this->laporan->total($data),
            'dataRadiologi' => $dataRadiologi,
            'totalRadiologi' => $this->laporan->total($dataRadiologi),
        ]);
    }

    public function setoranDokter(FilterLaporanRequest $request): View
    {
        [$dari, $sampai] = $this->rentang($request);
        $shiftId = $request->integer('shift_id') ?: null;

        return view('laporan.setoran-dokter', [
            'dari' => $dari,
            'sampai' => $sampai,
            'shiftId' => $shiftId,
            'shiftList' => $this->shiftTerakhir(),
            'data' => $this->setoran->laporan($dari, $sampai, $shiftId),
        ]);
    }

    /**
     * @return array{0: CarbonInterface, 1: CarbonInterface}
     */
    private function rentang(FilterLaporanRequest $request): array
    {
        return [
            $request->date('dari') ?? today()->startOfMonth(),
            $request->date('sampai') ?? today(),
        ];
    }

    /**
     * @return Collection<int, Shift>
     */
    private function shiftTerakhir(): Collection
    {
        return Shift::with('pengguna')->orderByDesc('dibuka_pada')->limit(50)->get();
    }
}
