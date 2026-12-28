<?php

namespace App\Exports\Sheets;

use App\Exports\Sheets\Concerns\MenataSheet;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithFreezePane;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;

class RincianPembelianSheet implements Export, FromArray, ShouldAutoSize, WithColumnWidths, WithEvents, WithFreezePane, WithStyles, WithTitle
{
    use MenataSheet;

    /**
     * @param  Collection<int, array{supplier_id: int, supplier: string, tanggal_faktur: string, no_faktur: string, total: string, terbayar: string, kredit: string, sisa: string}>  $detail
     */
    public function __construct(
        private CarbonInterface $dari,
        private CarbonInterface $sampai,
        private Collection $detail,
    ) {}

    public function title(): string
    {
        return 'Rincian Pembelian';
    }

    public function array(): array
    {
        $rows = [
            ['LAPORAN APOTEK — RINCIAN PEMBELIAN PER FAKTUR'],
            ['Periode: '.$this->dari->toDateString().' s/d '.$this->sampai->toDateString()],
            [],
            ['Rincian Pembelian per Faktur'],
            ['Tanggal Faktur', 'No. Faktur', 'Supplier', 'Total', 'Terbayar', 'Kredit Retur', 'Sisa'],
        ];

        foreach ($this->detail->groupBy('supplier_id') as $kelompok) {
            $supplier = $kelompok->first()['supplier'];
            $totalFaktur = '0.00';
            $totalTerbayar = '0.00';
            $totalKredit = '0.00';
            $totalSisa = '0.00';

            foreach ($kelompok as $baris) {
                $rows[] = [
                    $baris['tanggal_faktur'],
                    $baris['no_faktur'],
                    $baris['supplier'],
                    (float) $baris['total'],
                    (float) $baris['terbayar'],
                    (float) $baris['kredit'],
                    (float) $baris['sisa'],
                ];
                $totalFaktur = bcadd($totalFaktur, $baris['total'], 2);
                $totalTerbayar = bcadd($totalTerbayar, $baris['terbayar'], 2);
                $totalKredit = bcadd($totalKredit, $baris['kredit'], 2);
                $totalSisa = bcadd($totalSisa, $baris['sisa'], 2);
            }

            $rows[] = ['Subtotal '.$supplier, '', '', (float) $totalFaktur, (float) $totalTerbayar, (float) $totalKredit, (float) $totalSisa];
        }

        return $rows;
    }

    protected function barisHeader(): array
    {
        return [4, 5];
    }

    protected function barisGabung(): array
    {
        return [1, 2, 4];
    }

    protected function kolomTerakhir(): string
    {
        return 'G';
    }

    protected function kolomAngka(): array
    {
        return ['D', 'E', 'F', 'G'];
    }

    public function columnWidths(): array
    {
        return ['A' => 14, 'B' => 16, 'C' => 24, 'D' => 16, 'E' => 16, 'F' => 16, 'G' => 16];
    }
}
