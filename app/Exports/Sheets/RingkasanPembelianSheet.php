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

class RingkasanPembelianSheet implements Export, FromArray, ShouldAutoSize, WithColumnWidths, WithEvents, WithFreezePane, WithStyles, WithTitle
{
    use MenataSheet;

    /**
     * @param  array{baris: Collection<int, array{supplier: string, jumlah_faktur: int, total: string, terbayar: string, kredit: string, sisa: string}>, total: array{jumlah_faktur: int, total: string, terbayar: string, kredit: string, sisa: string}}  $pembelian
     */
    public function __construct(
        private CarbonInterface $dari,
        private CarbonInterface $sampai,
        private array $pembelian,
    ) {}

    public function title(): string
    {
        return 'Ringkasan Pembelian';
    }

    public function array(): array
    {
        $rows = [
            ['LAPORAN APOTEK — PEMBELIAN PER SUPPLIER'],
            ['Periode: '.$this->dari->toDateString().' s/d '.$this->sampai->toDateString()],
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

    protected function barisSubtotal(): array
    {
        $baris = [];

        foreach ($this->array() as $indeks => $kolom) {
            if (($kolom[0] ?? null) === 'Total') {
                $baris[] = $indeks + 1;
            }
        }

        return $baris;
    }

    protected function kolomTerakhir(): string
    {
        return 'F';
    }

    protected function kolomAngka(): array
    {
        return ['B', 'C', 'D', 'E', 'F'];
    }

    public function columnWidths(): array
    {
        return ['A' => 24, 'B' => 10, 'C' => 16, 'D' => 16, 'E' => 16, 'F' => 16];
    }
}
