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

class PerGolonganSheet implements Export, FromArray, WithColumnWidths, WithFreezePane, WithStyles, WithTitle
{
    use MenataSheet;

    /**
     * @param  array{golongan: Collection<int, array{golongan: string, pendapatan: string, hpp: string, laba: string}>}  $hasil
     * @param  Collection<int, array{tanggal: string, sumber: string, golongan: ?string, no_dokumen: string, pasien_pembeli: string, obat: string, jumlah: string, harga_satuan: ?string, pendapatan: string, hpp: string, laba: string}>  $rincian
     */
    public function __construct(
        private CarbonInterface $dari,
        private CarbonInterface $sampai,
        private array $hasil,
        private Collection $rincian,
    ) {}

    public function title(): string
    {
        return 'Per Golongan';
    }

    protected function barisHeader(): array
    {
        $n = $this->hasil['golongan']->count();

        return [4, 5, 7 + $n, 8 + $n];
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

    public function array(): array
    {
        $labelSumber = [
            'poli' => 'Poli',
            'umum' => 'Umum',
            'jasa' => 'Jasa & embalase',
            'retur' => 'Retur',
        ];

        $rows = [
            ['LAPORAN APOTEK — PENJUALAN PER GOLONGAN'],
            ['Periode', $this->dari->toDateString(), 's/d', $this->sampai->toDateString()],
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

        $rows[] = [];
        $rows[] = ['Rincian per Golongan'];
        $rows[] = ['Tanggal', 'Sumber', 'Golongan', 'No. Dokumen', 'Pasien/Pembeli', 'Obat/Komponen', 'Jumlah', 'Harga Satuan', 'Pendapatan', 'HPP', 'Laba'];

        $terurut = $this->rincian
            ->filter(fn ($baris) => $baris['golongan'] !== null)
            ->sortBy([['golongan', 'asc'], ['tanggal', 'asc']])
            ->groupBy('golongan');

        foreach ($terurut as $golongan => $kelompok) {
            $totalPendapatan = '0.000000';
            $totalHpp = '0.000000';
            $totalLaba = '0.000000';

            foreach ($kelompok as $baris) {
                $rows[] = [
                    $baris['tanggal'],
                    $labelSumber[$baris['sumber']] ?? $baris['sumber'],
                    str_replace('_', ' ', (string) $golongan),
                    $baris['no_dokumen'],
                    $baris['pasien_pembeli'],
                    $baris['obat'],
                    (float) $baris['jumlah'],
                    $baris['harga_satuan'] === null ? '' : (float) $baris['harga_satuan'],
                    (float) $baris['pendapatan'],
                    (float) $baris['hpp'],
                    (float) $baris['laba'],
                ];
                $totalPendapatan = bcadd($totalPendapatan, $baris['pendapatan'], 6);
                $totalHpp = bcadd($totalHpp, $baris['hpp'], 6);
                $totalLaba = bcadd($totalLaba, $baris['laba'], 6);
            }

            $rows[] = ['Subtotal '.str_replace('_', ' ', (string) $golongan), '', '', '', '', '', '', '', (float) bcadd($totalPendapatan, '0.005', 2), (float) bcadd($totalHpp, '0.005', 2), (float) bcadd($totalLaba, '0.005', 2)];
        }

        return $rows;
    }
}
