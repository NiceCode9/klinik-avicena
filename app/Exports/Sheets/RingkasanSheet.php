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

class RingkasanSheet implements Export, FromArray, ShouldAutoSize, WithColumnWidths, WithEvents, WithFreezePane, WithStyles, WithTitle
{
    use MenataSheet;

    /**
     * @param  array{sumber: Collection<string, array{pendapatan: string, hpp: string, laba: string}>, neto: array{pendapatan: string, hpp: string, laba: string}, dibatalkan: string, belum_dibayar: string}  $hasil
     */
    public function __construct(
        private CarbonInterface $dari,
        private CarbonInterface $sampai,
        private array $hasil,
    ) {}

    public function title(): string
    {
        return 'Ringkasan';
    }

    public function array(): array
    {
        $rows = [
            ['LAPORAN APOTEK — RINGKASAN PENJUALAN'],
            ['Periode: '.$this->dari->toDateString().' s/d '.$this->sampai->toDateString()],
            [],
            ['Ringkasan Penjualan'],
            ['Sumber', 'Pendapatan', 'HPP', 'Laba Kotor'],
        ];

        foreach (['poli' => 'Poli', 'umum' => 'Umum', 'jasa' => 'Jasa & embalase', 'retur' => 'Retur'] as $kunci => $label) {
            $sumber = $this->hasil['sumber'][$kunci];
            $rows[] = [$label, (float) $sumber['pendapatan'], (float) $sumber['hpp'], (float) $sumber['laba']];
        }

        $rows[] = ['Neto', (float) $this->hasil['neto']['pendapatan'], (float) $this->hasil['neto']['hpp'], (float) $this->hasil['neto']['laba']];
        $rows[] = ['Tagihan dibatalkan', (float) $this->hasil['dibatalkan']];
        $rows[] = ['Tagihan farmasi belum dibayar', (float) $this->hasil['belum_dibayar']];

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
        return ['A' => 28, 'B' => 18, 'C' => 18, 'D' => 18];
    }
}
