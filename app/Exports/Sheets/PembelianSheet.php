<?php

namespace App\Exports\Sheets;

use App\Exports\Sheets\Concerns\MenataSheet;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithFreezePane;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;

class PembelianSheet implements Export, FromArray, WithColumnWidths, WithFreezePane, WithStyles, WithTitle
{
    use MenataSheet;

    /**
     * @param  array{baris: Collection<int, array{supplier: string, jumlah_faktur: int, total: string, terbayar: string, kredit: string, sisa: string}>, total: array{jumlah_faktur: int, total: string, terbayar: string, kredit: string, sisa: string}}  $pembelian
     * @param  Collection<int, array{supplier: string, tanggal_faktur: string, no_faktur: string, total: string, terbayar: string, kredit: string, sisa: string}>  $rincian
     */
    public function __construct(
        private CarbonInterface $dari,
        private CarbonInterface $sampai,
        private array $pembelian,
        private Collection $rincian,
    ) {}

    public function title(): string
    {
        return 'Pembelian';
    }

    protected function barisHeader(): array
    {
        $n = $this->pembelian['baris']->count();

        return [4, 5, 8 + $n, 9 + $n];
    }

    protected function kolomTerakhir(): string
    {
        return 'G';
    }

    protected function kolomAngka(): array
    {
        return ['B', 'C', 'D', 'E', 'F', 'G'];
    }

    public function columnWidths(): array
    {
        return ['A' => 14, 'B' => 16, 'C' => 24, 'D' => 16, 'E' => 16, 'F' => 16, 'G' => 16];
    }

    public function array(): array
    {
        $rows = [
            ['LAPORAN APOTEK — PEMBELIAN'],
            ['Periode', $this->dari->toDateString(), 's/d', $this->sampai->toDateString()],
            [],
            ['Pembelian per Supplier'],
            ['Supplier', 'Faktur', 'Total Pembelian', 'Terbayar', 'Kredit Retur', 'Sisa Hutang'],
        ];

        foreach ($this->pembelian['baris'] as $item) {
            $rows[] = [
                $item['supplier'],
                $item['jumlah_faktur'],
                (float) $item['total'],
                (float) $item['terbayar'],
                (float) $item['kredit'],
                (float) $item['sisa'],
            ];
        }

        $total = $this->pembelian['total'];
        $rows[] = [
            'Total',
            $total['jumlah_faktur'],
            (float) $total['total'],
            (float) $total['terbayar'],
            (float) $total['kredit'],
            (float) $total['sisa'],
        ];

        $rows[] = [];
        $rows[] = ['Rincian Pembelian per Faktur'];
        $rows[] = ['Tanggal Faktur', 'No. Faktur', 'Supplier', 'Total', 'Terbayar', 'Kredit Retur', 'Sisa'];

        foreach ($this->rincian->groupBy('supplier_id') as $kelompok) {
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
}
