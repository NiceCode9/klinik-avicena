<?php

use App\Models\Master\Radiologi;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function hurufKolomRadiologiUji(int $idx): string
{
    $s = '';
    $n = $idx + 1;
    while ($n > 0) {
        $s = chr(65 + ($n - 1) % 26).$s;
        $n = intdiv($n - 1, 26);
    }

    return $s;
}

function buatXlsxRadiologiUji(): string
{
    $rows = [
        ['Bidang', 'Nama Pemeriksaan', 'Harga  Umum', 'Harga BPJS'],
        ['RADIOLOGI', 'Thorax PA', '180000', '125000'],
        ['RADIOLOGI', 'BOF (BNO / KUB)***', '200000', ''],
    ];

    $xmlRows = '';
    foreach ($rows as $rIdx => $row) {
        $xmlRows .= '<row r="'.($rIdx + 1).'">';
        foreach ($row as $cIdx => $value) {
            $xmlRows .= '<c r="'.hurufKolomRadiologiUji($cIdx).($rIdx + 1).'" t="inlineStr"><is><t>'
                .htmlspecialchars((string) $value, ENT_XML1).'</t></is></c>';
        }
        $xmlRows .= '</row>';
    }

    $berkas = tempnam(sys_get_temp_dir(), 'radiologi_xlsx_').'.xlsx';
    $zip = new ZipArchive;
    $zip->open($berkas, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $zip->addFromString(
        'xl/workbook.xml',
        '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="RADIOLOGI" sheetId="1" r:id="rId1"/></sheets></workbook>',
    );
    $zip->addFromString(
        'xl/_rels/workbook.xml.rels',
        '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>',
    );
    $zip->addFromString(
        'xl/worksheets/sheet1.xml',
        '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'.$xmlRows.'</sheetData></worksheet>',
    );
    $zip->close();

    return $berkas;
}

test('impor radiologi dari XLSX menyimpan harga umum dan bpjs', function () {
    $berkas = buatXlsxRadiologiUji();

    try {
        $this->artisan('radiologi:impor', ['berkas' => $berkas])->assertSuccessful();
        $this->artisan('radiologi:impor', ['berkas' => $berkas])->assertSuccessful();

        expect(Radiologi::count())->toBe(2)
            ->and(Radiologi::where('kode', 'THORAX-PA')->value('harga_umum'))->toBe('180000.00')
            ->and(Radiologi::where('kode', 'THORAX-PA')->value('harga_bpjs'))->toBe('125000.00')
            ->and(Radiologi::where('kode', 'BOF-BNO-KUB')->value('harga_bpjs'))->toBeNull();
    } finally {
        unlink($berkas);
    }
});
