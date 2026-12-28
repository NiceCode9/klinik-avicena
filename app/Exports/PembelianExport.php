<?php

namespace App\Exports;

use App\Exports\Sheets\RincianPembelianSheet;
use App\Exports\Sheets\RingkasanPembelianSheet;
use App\Services\Billing\LaporanService;
use Carbon\CarbonInterface;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class PembelianExport implements Export, WithMultipleSheets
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
        $detail = $layanan->pembelianDetail($this->dari, $this->sampai);

        return [
            new RingkasanPembelianSheet($this->dari, $this->sampai, $layanan->pembelianPerSupplierDariDetail($detail)),
            new RincianPembelianSheet($this->dari, $this->sampai, $detail),
        ];
    }
}
