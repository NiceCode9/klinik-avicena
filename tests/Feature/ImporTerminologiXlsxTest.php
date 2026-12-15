<?php

use App\Models\Master\LoincAnswer;
use App\Models\Master\LoincLab;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function hurufKolomUji(int $idx): string
{
    $s = '';
    $n = $idx + 1;
    while ($n > 0) {
        $s = chr(65 + ($n - 1) % 26).$s;
        $n = intdiv($n - 1, 26);
    }

    return $s;
}

/**
 * @param  array<string, array<int, array<int, string>>>  $sheets  nama sheet => baris sel
 */
function buatXlsxTerminologiUji(array $sheets): string
{
    $berkas = tempnam(sys_get_temp_dir(), 'terminologi_xlsx_').'.xlsx';
    $zip = new ZipArchive;
    $zip->open($berkas, ZipArchive::CREATE | ZipArchive::OVERWRITE);

    $sheetTags = '';
    $rels = '';
    $i = 0;
    foreach ($sheets as $nama => $rows) {
        $i++;
        $sheetTags .= '<sheet name="'.htmlspecialchars($nama, ENT_XML1).'" sheetId="'.$i.'" r:id="rId'.$i.'"/>';
        $rels .= '<Relationship Id="rId'.$i.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet'.$i.'.xml"/>';

        $xmlRows = '';
        foreach ($rows as $rIdx => $row) {
            $xmlRows .= '<row r="'.($rIdx + 1).'">';
            foreach ($row as $cIdx => $value) {
                $xmlRows .= '<c r="'.hurufKolomUji($cIdx).($rIdx + 1).'" t="inlineStr"><is><t>'
                    .htmlspecialchars((string) $value, ENT_XML1).'</t></is></c>';
            }
            $xmlRows .= '</row>';
        }

        $zip->addFromString(
            'xl/worksheets/sheet'.$i.'.xml',
            '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'.$xmlRows.'</sheetData></worksheet>',
        );
    }

    $zip->addFromString(
        'xl/workbook.xml',
        '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>'.$sheetTags.'</sheets></workbook>',
    );
    $zip->addFromString(
        'xl/_rels/workbook.xml.rels',
        '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.$rels.'</Relationships>',
    );
    $zip->close();

    return $berkas;
}

test('impor XLSX LOINC menyimpan kode unik dan answer list', function () {
    $berkas = buatXlsxTerminologiUji([
        'Example LOINC Terminology (User Guide)' => [
            ['No', 'Kategori/Kelompok Pemeriksaan', 'Nama Pemeriksaan', 'Permintaan/Hasil', 'Spesimen', 'Tipe hasil pemeriksaan', 'Satuan', 'Metode Analisis', 'Code', 'Display', 'Component', 'Property', 'Timing', 'System', 'Scale', 'Method', 'Unit of Measure', 'Code System', 'Version First Released', 'Version Last Changed'],
            ['1', 'Hematologi', 'Hemoglobin', 'Permintaan & Hasil', 'Darah', 'Quantitative', 'g/dL', '', '718-7', 'Hemoglobin [Mass/volume] in Blood', 'Hemoglobin', 'Mass', 'Pt', 'Bld', 'Qn', '', 'g/dL', 'http://loinc.org', '1.0', '1.0'],
            ['2', 'Hematologi', 'Hemoglobin duplikat', 'Hasil', 'Darah', 'Quantitative', '', '', '718-7', 'Hemoglobin duplikat', '', '', 'Pt', 'Bld', 'Qn', '', '', 'http://loinc.org', '1.0', '1.0'],
            ['3', 'Bank darah', 'Titer Anti-ABO', 'Permintaan & Hasil', 'Darah', 'Quantitative', '', '', 'X099080', 'Titer Anti-ABO', '', '', 'Pt', 'Bld', 'Qn', '', '', 'http://terminology.kemkes.go.id/CodeSystem/examination', '1.0', '1.1'],
        ],
        'Answer List' => [
            ['No', 'Permintaan/Hasil', 'Tipe hasil pemeriksaan', 'LOINC Code', 'Nama Pemeriksaan', 'Answer List', 'Code', 'Code System', 'Keterangan'],
            ['1', 'Permintaan & Hasil', 'Quantitative', '718-7', 'Hemoglobin', 'Normal', 'LA6576-8', 'http://loinc.org', ''],
            ['1', 'Permintaan & Hasil', 'Quantitative', '718-7', 'Hemoglobin', 'Normal', 'LA6576-8', 'http://loinc.org', ''],
            ['', '', '', '', '', 'Negative', 'LA6577-6', 'http://loinc.org', ''],
        ],
    ]);

    try {
        $this->artisan('satusehat:impor-terminologi', ['jenis' => 'loinc-lab', 'berkas' => $berkas])->assertSuccessful();

        expect(LoincLab::count())->toBe(2)
            ->and(LoincLab::where('code', '718-7')->value('nama_pemeriksaan'))->toBe('Hemoglobin')
            ->and(LoincLab::where('code', 'X099080')->exists())->toBeTrue()
            ->and(LoincAnswer::count())->toBe(2)
            ->and(LoincAnswer::where('kode_jawaban', 'LA6577-6')->value('teks_jawaban'))->toBe('Negative')
            ->and(LoincAnswer::first()->teks_jawaban)->toBe('Normal')
            ->and(LoincAnswer::first()->permintaan_hasil)->toBe('Permintaan & Hasil');
    } finally {
        unlink($berkas);
    }
});
