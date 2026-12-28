<?php

namespace App\Exports;

use App\Exports\Sheets\RincianGolonganSheet;
use App\Exports\Sheets\RingkasanGolonganSheet;
use App\Services\Billing\LaporanService;
use Carbon\CarbonInterface;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class GolonganExport implements Export, WithMultipleSheets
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

        return [
            new RingkasanGolonganSheet($this->dari, $this->sampai, $layanan->penjualanApotek($this->dari, $this->sampai)),
            new RincianGolonganSheet($this->dari, $this->sampai, $layanan->penjualanDetail($this->dari, $this->sampai)),
        ];
    }
}
