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

class JasaSheet implements Export, FromArray, ShouldAutoSize, WithColumnWidths, WithEvents, WithFreezePane, WithStyles, WithTitle
{
    use MenataSheet;

    /**
     * @param  Collection<int, array{tanggal: string, no_resep: string, pasien: string, jasa_racik: string, embalase: string, total: string}>  $jasa
     */
    public function __construct(
        private CarbonInterface $dari,
        private CarbonInterface $sampai,
        private Collection $jasa,
    ) {}

    public function title(): string
    {
        return 'Jasa & Embalase';
    }

    public function array(): array
    {
        $rows = [
            ['LAPORAN APOTEK — JASA & EMBALASE PER RESEP'],
            ['Periode: '.$this->dari->toDateString().' s/d '.$this->sampai->toDateString()],
            [],
            ['Jasa & Embalase per Resep'],
            ['Tanggal', 'No. Resep', 'Pasien', 'Jasa Racik', 'Embalase', 'Total'],
        ];

        $totalJasa = '0.00';
        $totalEmbalase = '0.00';
        $totalSemua = '0.00';

        foreach ($this->jasa as $baris) {
            $rows[] = [
                $baris['tanggal'],
                $baris['no_resep'],
                $baris['pasien'],
                (float) $baris['jasa_racik'],
                (float) $baris['embalase'],
                (float) $baris['total'],
            ];
            $totalJasa = bcadd($totalJasa, $baris['jasa_racik'], 2);
            $totalEmbalase = bcadd($totalEmbalase, $baris['embalase'], 2);
            $totalSemua = bcadd($totalSemua, $baris['total'], 2);
        }

        if ($this->jasa->isNotEmpty()) {
            $rows[] = ['Total', '', '', (float) $totalJasa, (float) $totalEmbalase, (float) $totalSemua];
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
        return ['D', 'E', 'F'];
    }

    public function columnWidths(): array
    {
        return ['A' => 14, 'B' => 16, 'C' => 22, 'D' => 16, 'E' => 16, 'F' => 16];
    }
}
