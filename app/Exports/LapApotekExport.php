<?php

namespace App\Exports;

use App\Exports\Sheets\PembelianSheet;
use App\Exports\Sheets\PenjualanSheet;
use App\Exports\Sheets\PerGolonganSheet;
use App\Services\Billing\LaporanService;
use Carbon\CarbonInterface;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class LapApotekExport implements Export, WithMultipleSheets
{
    public function __construct(
        private CarbonInterface $dari,
        private CarbonInterface $sampai,
    ) {}

    /**
     * @return array<int, object>
     */
    public function sheets(): array
    {
        $layanan = app(LaporanService::class);
        $hasil = $layanan->penjualanApotek($this->dari, $this->sampai);
        $rincian = $layanan->penjualanDetail($this->dari, $this->sampai);
        $pembelian = $layanan->pembelianPerSupplier($this->dari, $this->sampai);
        $pembelianDetail = $layanan->pembelianDetail($this->dari, $this->sampai);

        return [
            new PenjualanSheet($this->dari, $this->sampai, $hasil, $rincian),
            new PerGolonganSheet($this->dari, $this->sampai, $hasil, $rincian),
            new PembelianSheet($this->dari, $this->sampai, $pembelian, $pembelianDetail),
        ];
    }
}
