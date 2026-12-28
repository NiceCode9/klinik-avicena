<?php

namespace App\Http\Controllers\Laporan;

use App\Http\Controllers\Controller;
use App\Http\Requests\Laporan\FilterLaporanRequest;
use App\Models\Billing\Shift;
use App\Services\Billing\LaporanService;
use App\Services\Billing\SetoranDokterService;
use Carbon\CarbonInterface;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Collection;
use Illuminate\View\View;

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
            new Middleware('izin:laporan.apotek,lihat', only: ['apotek']),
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

    public function lab(FilterLaporanRequest $request): View
    {
        [$dari, $sampai] = $this->rentang($request);

        $data = $this->laporan->pendapatanLab($dari, $sampai);

        return view('laporan.lab', [
            'dari' => $dari,
            'sampai' => $sampai,
            'data' => $data,
            'total' => $this->laporan->total($data),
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
