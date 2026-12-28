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

class UmumSheet implements Export, FromArray, ShouldAutoSize, WithColumnWidths, WithEvents, WithFreezePane, WithStyles, WithTitle
{
    use MenataSheet;

    /**
     * @param  Collection<int, array<string, mixed>>  $umum
     * @param  Collection<int, array<string, mixed>>  $returUmum
     */
    public function __construct(
        private CarbonInterface $dari,
        private CarbonInterface $sampai,
        private Collection $umum,
        private Collection $returUmum,
    ) {}

    public function title(): string
    {
        return 'Umum';
    }

    public function array(): array
    {
        $rows = [
            ['LAPORAN APOTEK — RINCIAN PENJUALAN UMUM'],
            ['Periode: '.$this->dari->toDateString().' s/d '.$this->sampai->toDateString()],
            [],
            ['Rincian Umum'],
            $this->headerRincianPenjualan(),
        ];

        $rows = $this->tambahKelompok($rows, $this->umum, 'Subtotal Umum');
        $rows[] = [];
        $rows[] = ['Retur dari Penjualan Umum'];
        $rows[] = $this->headerRincianPenjualan();
        $rows = $this->tambahKelompok($rows, $this->returUmum, 'Subtotal Retur dari Penjualan Umum');

        return $rows;
    }

    /**
     * @param  array<int, array<int, mixed>>  $rows
     * @param  Collection<int, array<string, mixed>>  $kelompok
     * @return array<int, array<int, mixed>>
     */
    private function tambahKelompok(array $rows, Collection $kelompok, string $labelSubtotal): array
    {
        $totalPendapatan = '0.000000';
        $totalHpp = '0.000000';
        $totalLaba = '0.000000';

        foreach ($kelompok as $baris) {
            $rows[] = $this->barisRincianPenjualan($baris);
            $totalPendapatan = bcadd($totalPendapatan, $baris['pendapatan'], 6);
            $totalHpp = bcadd($totalHpp, $baris['hpp'], 6);
            $totalLaba = bcadd($totalLaba, $baris['laba'], 6);
        }

        if ($kelompok->isNotEmpty()) {
            $rows[] = [$labelSubtotal, '', '', '', '', '', '', '', (float) bcadd($totalPendapatan, '0.005', 2), (float) bcadd($totalHpp, '0.005', 2), (float) bcadd($totalLaba, '0.005', 2)];
        }

        return $rows;
    }

    protected function barisHeader(): array
    {
        $labelRetur = $this->barisLabelRetur();

        return [4, 5, $labelRetur, $labelRetur + 1];
    }

    protected function barisGabung(): array
    {
        return [1, 2, 4, $this->barisLabelRetur()];
    }

    private function barisLabelRetur(): int
    {
        return 5 + $this->umum->count() + ($this->umum->isNotEmpty() ? 1 : 0) + 2;
    }

    protected function kolomTerakhir(): string
    {
        return 'K';
    }

    protected function kolomAngka(): array
    {
        return ['B', 'C', 'D', 'G', 'H', 'I', 'J', 'K'];
    }

    public function columnWidths(): array
    {
        return ['A' => 14, 'B' => 12, 'C' => 14, 'D' => 16, 'E' => 22, 'F' => 26, 'G' => 10, 'H' => 15, 'I' => 16, 'J' => 16, 'K' => 16];
    }
}
