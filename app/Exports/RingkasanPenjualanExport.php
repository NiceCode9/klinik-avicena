<?php

namespace App\Exports;

use App\Exports\Sheets\JasaSheet;
use App\Exports\Sheets\PoliSheet;
use App\Exports\Sheets\RingkasanSheet;
use App\Exports\Sheets\UmumSheet;
use App\Services\Billing\LaporanService;
use Carbon\CarbonInterface;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class RingkasanPenjualanExport implements Export, WithMultipleSheets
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

        return [
            new RingkasanSheet($this->dari, $this->sampai, $hasil),
            new PoliSheet(
                $this->dari,
                $this->sampai,
                $rincian->where('sumber', 'poli')->values(),
                $rincian->where('sumber', 'retur')->where('asal', 'poli')->values(),
            ),
            new UmumSheet(
                $this->dari,
                $this->sampai,
                $rincian->where('sumber', 'umum')->values(),
                $rincian->where('sumber', 'retur')->where('asal', 'umum')->values(),
            ),
            new JasaSheet($this->dari, $this->sampai, $layanan->penjualanJasaPerResep($this->dari, $this->sampai)),
        ];
    }
}
