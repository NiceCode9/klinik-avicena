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

class PenjualanSheet implements Export, FromArray, WithColumnWidths, WithFreezePane, WithStyles, WithTitle
{
    use MenataSheet;

    /**
     * @param  array{sumber: Collection<string, array{pendapatan: string, hpp: string, laba: string}>, neto: array{pendapatan: string, hpp: string, laba: string}, dibatalkan: string, belum_dibayar: string}  $hasil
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
        return 'Penjualan';
    }

    protected function barisHeader(): array
    {
        return [4, 5, 14, 15];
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
            ['LAPORAN APOTEK — PENJUALAN'],
            ['Periode', $this->dari->toDateString(), 's/d', $this->sampai->toDateString()],
            [],
            ['Ringkasan Penjualan'],
            ['Sumber', 'Pendapatan', 'HPP', 'Laba Kotor'],
        ];

        foreach ($labelSumber as $kunci => $label) {
            $sumber = $this->hasil['sumber'][$kunci];
            $rows[] = [$label, (float) $sumber['pendapatan'], (float) $sumber['hpp'], (float) $sumber['laba']];
        }

        $rows[] = ['Neto', (float) $this->hasil['neto']['pendapatan'], (float) $this->hasil['neto']['hpp'], (float) $this->hasil['neto']['laba']];
        $rows[] = ['Tagihan dibatalkan', (float) $this->hasil['dibatalkan']];
        $rows[] = ['Tagihan farmasi belum dibayar', (float) $this->hasil['belum_dibayar']];
        $rows[] = [];
        $rows[] = ['Rincian Penjualan'];
        $rows[] = ['Tanggal', 'Sumber', 'Golongan', 'No. Dokumen', 'Pasien/Pembeli', 'Obat/Komponen', 'Jumlah', 'Harga Satuan', 'Pendapatan', 'HPP', 'Laba'];

        foreach ($labelSumber as $kunci => $label) {
            $kelompok = $this->rincian->where('sumber', $kunci);
            $totalPendapatan = '0.000000';
            $totalHpp = '0.000000';
            $totalLaba = '0.000000';

            foreach ($kelompok as $baris) {
                $rows[] = [
                    $baris['tanggal'],
                    $label,
                    $baris['golongan'] ?? '',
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

            if ($kelompok->isNotEmpty()) {
                $rows[] = ['Subtotal '.$label, '', '', '', '', '', '', '', (float) bcadd($totalPendapatan, '0.005', 2), (float) bcadd($totalHpp, '0.005', 2), (float) bcadd($totalLaba, '0.005', 2)];
            }
        }

        return $rows;
    }
}
