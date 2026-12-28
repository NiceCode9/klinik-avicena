<?php

namespace App\Exports\Sheets\Concerns;

use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

trait MenataSheet
{
    abstract public function array(): array;

    /** @return array<int, int> Nomor baris (1-based) header tabel. */
    abstract protected function barisHeader(): array;

    abstract protected function kolomTerakhir(): string;

    /** @return array<int, int> Nomor baris (1-based) yang digabung selebar tabel. */
    abstract protected function barisGabung(): array;

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();

                foreach ($this->barisGabung() as $baris) {
                    $sheet->mergeCells('A'.$baris.':'.$this->kolomTerakhir().$baris);
                }

                $sheet->getStyle('A1:'.$this->kolomTerakhir().$sheet->getHighestRow())
                    ->applyFromArray([
                        'borders' => [
                            'allBorders' => [
                                'borderStyle' => Border::BORDER_THIN,
                                'color' => ['rgb' => '808080'],
                            ],
                        ],
                    ]);

                foreach ($this->columnWidths() as $huruf => $maksimum) {
                    $dimensi = $sheet->getColumnDimension($huruf);

                    if ($dimensi->getWidth() > $maksimum) {
                        $dimensi->setAutoSize(false);
                        $dimensi->setWidth((float) $maksimum);
                    }
                }
            },
        ];
    }

    /** @return array<int, string> Huruf kolom berisi angka yang diformat #,##0. */
    protected function kolomAngka(): array
    {
        return [];
    }

    public function styles(Worksheet $sheet): array
    {
        $hasil = [
            'A1' => ['font' => ['bold' => true, 'size' => 14]],
        ];

        foreach ($this->barisHeader() as $baris) {
            $hasil['A'.$baris.':'.$this->kolomTerakhir().$baris] = [
                'font' => ['bold' => true],
                'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => 'D9E2F3']],
            ];
        }

        foreach ($this->barisSubtotal() as $baris) {
            $hasil['A'.$baris.':'.$this->kolomTerakhir().$baris] = ['font' => ['bold' => true]];
        }

        $tertinggi = $sheet->getHighestRow();

        foreach ($this->kolomAngka() as $huruf) {
            $hasil[$huruf.'1:'.$huruf.$tertinggi] = ['numberFormat' => ['formatCode' => '#,##0']];
        }

        return $hasil;
    }

    public function freezePane(): string
    {
        return 'A3';
    }

    protected function labelSumber(string $sumber): string
    {
        return [
            'poli' => 'Poli',
            'umum' => 'Umum',
            'jasa' => 'Jasa & embalase',
            'retur' => 'Retur',
        ][$sumber] ?? $sumber;
    }

    /**
     * @return array<int, string>
     */
    protected function headerRincianPenjualan(): array
    {
        return ['Tanggal', 'Sumber', 'Golongan', 'No. Dokumen', 'Pasien/Pembeli', 'Obat/Komponen', 'Jumlah', 'Harga Satuan', 'Pendapatan', 'HPP', 'Laba'];
    }

    /**
     * @param  array{tanggal: string, sumber: string, golongan: ?string, no_dokumen: string, pasien_pembeli: string, obat: string, jumlah: string, harga_satuan: ?string, pendapatan: string, hpp: string, laba: string}  $baris
     * @return array<int, mixed>
     */
    protected function barisRincianPenjualan(array $baris): array
    {
        return [
            $baris['tanggal'],
            $this->labelSumber($baris['sumber']),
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
    }

    /** @return array<int, int> */
    private function barisSubtotal(): array
    {
        $baris = [];

        foreach ($this->array() as $indeks => $kolom) {
            if (is_string($kolom[0] ?? null) && str_starts_with($kolom[0], 'Subtotal')) {
                $baris[] = $indeks + 1;
            }
        }

        return $baris;
    }
}
