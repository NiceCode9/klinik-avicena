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

class RingkasanGolonganSheet implements Export, FromArray, ShouldAutoSize, WithColumnWidths, WithEvents, WithFreezePane, WithStyles, WithTitle
{
    use MenataSheet;

    /**
     * @param  array{golongan: Collection<int, array{golongan: string, pendapatan: string, hpp: string, laba: string}>}  $hasil
     */
    public function __construct(
        private CarbonInterface $dari,
        private CarbonInterface $sampai,
        private array $hasil,
    ) {}

    public function title(): string
    {
        return 'Ringkasan Golongan';
    }

    public function array(): array
    {
        $rows = [
            ['LAPORAN APOTEK — PENJUALAN PER GOLONGAN'],
            ['Periode: '.$this->dari->toDateString().' s/d '.$this->sampai->toDateString()],
            [],
            ['Penjualan per Golongan'],
            ['Golongan', 'Pendapatan', 'HPP', 'Laba Kotor'],
        ];

        foreach ($this->hasil['golongan'] as $item) {
            $rows[] = [
                str_replace('_', ' ', $item['golongan']),
                (float) $item['pendapatan'],
                (float) $item['hpp'],
                (float) $item['laba'],
            ];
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
        return 'D';
    }

    protected function kolomAngka(): array
    {
        return ['B', 'C', 'D'];
    }

    public function columnWidths(): array
    {
        return ['A' => 20, 'B' => 16, 'C' => 16, 'D' => 16];
    }
}
