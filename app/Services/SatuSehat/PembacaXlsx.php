<?php

namespace App\Services\SatuSehat;

use DOMDocument;
use DOMXPath;
use RuntimeException;
use ZipArchive;

/**
 * Pembaca XLSX minimal untuk file impor (tanpa dependensi spreadsheet):
 * membaca sheet menjadi array baris berisi nilai sel sebagai string.
 * Sel rumus memakai nilai cache yang tersimpan di file.
 */
class PembacaXlsx
{
    private const NS_MAIN = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    private const NS_REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    /**
     * @return array<string, array<int, array<int, string>>> nama sheet => baris (0-based per sel)
     */
    public function lembar(string $berkas): array
    {
        $zip = new ZipArchive;
        if ($zip->open($berkas) !== true) {
            throw new RuntimeException("File XLSX tidak bisa dibuka: {$berkas}");
        }

        try {
            $shared = $this->sharedStrings($zip);
            $hasil = [];

            foreach ($this->daftarSheet($zip) as $nama => $path) {
                $hasil[$nama] = $this->bacaSheet($zip, $path, $shared);
            }

            return $hasil;
        } finally {
            $zip->close();
        }
    }

    /**
     * @return array<int, string>
     */
    private function sharedStrings(ZipArchive $zip): array
    {
        $xml = $zip->getFromName('xl/sharedStrings.xml');
        if ($xml === false) {
            return [];
        }

        $xpath = $this->xpath($xml);
        $strings = [];

        foreach ($xpath->query('//m:si') as $si) {
            $teks = '';
            foreach ($si->getElementsByTagNameNS(self::NS_MAIN, 't') as $t) {
                $teks .= $t->textContent;
            }
            $strings[] = $teks;
        }

        return $strings;
    }

    /**
     * @return array<string, string> nama sheet => path di dalam zip
     */
    private function daftarSheet(ZipArchive $zip): array
    {
        $relsXml = $zip->getFromName('xl/_rels/workbook.xml.rels');
        $workbookXml = $zip->getFromName('xl/workbook.xml');
        if ($relsXml === false || $workbookXml === false) {
            throw new RuntimeException('Struktur workbook XLSX tidak ditemukan.');
        }

        $rels = $this->xpath($relsXml);
        $targets = [];
        foreach ($rels->query('//*[local-name()="Relationship"]') as $rel) {
            $targets[$rel->getAttribute('Id')] = $rel->getAttribute('Target');
        }

        $workbook = $this->xpath($workbookXml);
        $sheets = [];
        foreach ($workbook->query('//m:sheet') as $sheet) {
            $rid = $sheet->getAttributeNS(self::NS_REL, 'id');
            $target = $targets[$rid] ?? '';
            if ($target === '') {
                continue;
            }
            $path = str_starts_with($target, 'xl/') ? $target : 'xl/'.ltrim($target, '/');
            $sheets[$sheet->getAttribute('name')] = $path;
        }

        return $sheets;
    }

    /**
     * @param  array<int, string>  $shared
     * @return array<int, array<int, string>>
     */
    private function bacaSheet(ZipArchive $zip, string $path, array $shared): array
    {
        $xml = $zip->getFromName($path);
        if ($xml === false) {
            throw new RuntimeException("Sheet XLSX tidak ditemukan: {$path}");
        }

        $xpath = $this->xpath($xml);
        $rows = [];

        foreach ($xpath->query('//m:sheetData/m:row') as $rowEl) {
            $sel = [];
            foreach ($rowEl->getElementsByTagNameNS(self::NS_MAIN, 'c') as $c) {
                $ref = $c->getAttribute('r');
                if ($ref === '' || ! preg_match('/^([A-Z]+)/', $ref, $m)) {
                    continue;
                }
                $idx = self::indeksKolom($m[1]) - 1;
                $sel[$idx] = $this->nilaiSel($c, $c->getAttribute('t'), $shared);
            }
            if ($sel === []) {
                $rows[] = [];

                continue;
            }
            $baris = array_fill(0, max(array_keys($sel)) + 1, '');
            foreach ($sel as $i => $v) {
                $baris[$i] = $v;
            }
            $rows[] = $baris;
        }

        return $rows;
    }

    /**
     * @param  array<int, string>  $shared
     */
    private function nilaiSel(object $cell, string $tipe, array $shared): string
    {
        $values = $cell->getElementsByTagNameNS(self::NS_MAIN, 'v');
        $value = $values->length > 0 ? $values->item(0)->textContent : '';

        if ($tipe === 's') {
            return $shared[(int) $value] ?? '';
        }

        if ($value !== '') {
            return $value;
        }

        $teks = '';
        foreach ($cell->getElementsByTagNameNS(self::NS_MAIN, 't') as $t) {
            $teks .= $t->textContent;
        }

        return $teks;
    }

    private function xpath(string $xml): DOMXPath
    {
        $doc = new DOMDocument;
        @$doc->loadXML($xml);
        $xpath = new DOMXPath($doc);
        $xpath->registerNamespace('m', self::NS_MAIN);

        return $xpath;
    }

    private static function indeksKolom(string $huruf): int
    {
        $n = 0;
        foreach (str_split($huruf) as $ch) {
            $n = $n * 26 + (ord($ch) - 64);
        }

        return $n;
    }
}
