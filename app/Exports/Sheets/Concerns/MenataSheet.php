<?php

namespace App\Exports\Sheets\Concerns;

use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

trait MenataSheet
{
    abstract public function array(): array;

    /** @return array<int, int> Nomor baris (1-based) header tabel. */
    abstract protected function barisHeader(): array;

    abstract protected function kolomTerakhir(): string;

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
