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

class RincianGolonganSheet implements Export, FromArray, ShouldAutoSize, WithColumnWidths, WithEvents, WithFreezePane, WithStyles, WithTitle
{
    use MenataSheet;

    /**
     * @param  Collection<int, array{tanggal: string, sumber: string, golongan: ?string, no_dokumen: string, pasien_pembeli: string, obat: string, jumlah: string, harga_satuan: ?string, pendapatan: string, hpp: string, laba: string}>  $rincian
     */
    public function __construct(
        private CarbonInterface $dari,
        private CarbonInterface $sampai,
        private Collection $rincian,
    ) {}

    public function title(): string
    {
        return 'Rincian Golongan';
    }

    public function array(): array
    {
        $rows = [
            ['LAPORAN APOTEK — RINCIAN PER GOLONGAN'],
            ['Periode: '.$this->dari->toDateString().' s/d '.$this->sampai->toDateString()],
            [],
            ['Rincian per Golongan'],
            $this->headerRincianPenjualan(),
        ];

        $terurut = $this->rincian
            ->filter(fn ($baris) => $baris['golongan'] !== null)
            ->sortBy([['golongan', 'asc'], ['tanggal', 'asc']])
            ->groupBy('golongan');

        foreach ($terurut as $golongan => $kelompok) {
            $totalPendapatan = '0.000000';
            $totalHpp = '0.000000';
            $totalLaba = '0.000000';

            foreach ($kelompok as $baris) {
                $rows[] = $this->barisRincianPenjualan($baris);
                $totalPendapatan = bcadd($totalPendapatan, $baris['pendapatan'], 6);
                $totalHpp = bcadd($totalHpp, $baris['hpp'], 6);
                $totalLaba = bcadd($totalLaba, $baris['laba'], 6);
            }

            $rows[] = ['Subtotal '.str_replace('_', ' ', (string) $golongan), '', '', '', '', '', '', '', (float) bcadd($totalPendapatan, '0.005', 2), (float) bcadd($totalHpp, '0.005', 2), (float) bcadd($totalLaba, '0.005', 2)];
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
