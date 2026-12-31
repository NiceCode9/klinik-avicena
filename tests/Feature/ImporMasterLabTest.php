<?php

use App\Models\Master\ParameterLab;
use App\Models\Master\PemeriksaanLab;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function hurufKolomLabUji(int $idx): string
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
 * @param  array<string, array<int, array<int, string>>>  $sheets
 */
function buatXlsxLabUji(array $sheets): string
{
    $berkas = tempnam(sys_get_temp_dir(), 'lab_xlsx_').'.xlsx';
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
            if ($row === []) {
                continue;
            }
            $xmlRows .= '<row r="'.($rIdx + 1).'">';
            foreach ($row as $cIdx => $value) {
                $xmlRows .= '<c r="'.hurufKolomLabUji($cIdx).($rIdx + 1).'" t="inlineStr"><is><t>'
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

function berkasUjiLayananLab(): array
{
    $header = ['Bidang', 'Nama Pemeriksaan', 'Text Hasil', 'Model Hitung', 'Text Reference', 'Normal Laki', 'Normal Perempuan', 'Umur', 'Urutan', 'Metode'];
    $layanan = buatXlsxLabUji([
        'DARAH LENGKAP' => [
            ['Laboratorium Klinik Mitra Utama'],
            [], [], [], [], [], [],
            $header,
            ['HEMATOLOGI', 'Darah Lengkap', 'DARAH LENGKAP', 'Text', '', '', '', '0 - 99999 @Bulan', '1', ''],
            ['HEMATOLOGI', 'Darah Lengkap', '    Hemoglobin', 'Antara Sama Dengan', '', '13.4 - 17.7 g/dL', '11.4 - 15.1 g/dL', '0 - 99999 @Bulan', '2', ''],
            ['HEMATOLOGI', 'Darah Lengkap', '    Lekosit', 'Antara Sama Dengan', '', '4700 - 10300 mg/dL', '4300 - 11300 mg/dL', '0 - 99999 @Bulan', '3', ''],
            ['HEMATOLOGI', 'Darah Lengkap', '    HITUNG JENIS', 'Text', '', '', '', '0 - 99999 @Bulan', '7', ''],
            ['HEMATOLOGI', 'Darah Lengkap', '        Eosinofil', 'Antara Sama Dengan', '', '1 - 3 %', '1 - 3 %', '0 - 99999 @Bulan', '9', ''],
            ['HEMATOLOGI', 'HB', 'DARAH RUTIN', 'Text', '', '', '', '0 - 99999 @Bulan', '1', ''],
            ['HEMATOLOGI', 'HB', '   Hemoglobin', 'Antara Sama Dengan', '', '11.4 - 19 g/dL', '11.4 - 19 g/dL', '0 - 99999 @Bulan', '2', ''],
            ['HEMATOLOGI', 'null', '        Neutrofil', 'Antara Sama Dengan', '', '50 - 70 /jam', '50 - 70 /jam', '0 - 99999 @Bulan', '3', ''],
        ],
    ]);

    $harga = buatXlsxLabUji([
        'Daftar Harga Lab' => [
            ['DAFTAR HARGA PEMERIKSAAN LABORATORIUM'],
            [],
            ['No.', 'Jenis Pemeriksaan', 'Harga (Rp) umum', 'Harga (Rp) bpjs'],
            ['1', 'Darah lengkap', '70000', '55000'],
            ['2', 'Urin', '45000', '25000'],
            ['3', 'Fungsi liver', '80000', ''],
        ],
    ]);

    return [$layanan, $harga];
}

test('impor master lab dry-run tidak menulis data', function () {
    [$layanan, $harga] = berkasUjiLayananLab();

    try {
        $this->artisan('lab:impor-master', [
            'layanan' => $layanan,
            'harga' => $harga,
            '--dry-run' => true,
        ])->assertSuccessful();

        expect(PemeriksaanLab::count())->toBe(0)
            ->and(ParameterLab::count())->toBe(0);
    } finally {
        unlink($layanan);
        unlink($harga);
    }
});

test('impor master lab membuat panel parameter bidang dan tarif lalu idempoten', function () {
    [$layanan, $harga] = berkasUjiLayananLab();

    try {
        $this->artisan('lab:impor-master', ['layanan' => $layanan, 'harga' => $harga])->assertSuccessful();
        $this->artisan('lab:impor-master', ['layanan' => $layanan, 'harga' => $harga])->assertSuccessful();

        $darah = PemeriksaanLab::where('kode', 'DARAH-LENGKAP')->firstOrFail();
        expect($darah->tarif)->toBe('70000.00')
            ->and($darah->bidang)->toBe('HEMATOLOGI')
            ->and($darah->parameterLab()->count())->toBe(3)
            ->and(PemeriksaanLab::count())->toBe(2)
            ->and(ParameterLab::count())->toBe(4);

        $hemoglobin = $darah->parameterLab()->where('nama_parameter', 'Hemoglobin')->firstOrFail();
        expect($hemoglobin->jenis_nilai)->toBe('numerik')
            ->and($hemoglobin->satuan)->toBe('g/dL')
            ->and($hemoglobin->bidang)->toBe('HEMATOLOGI')
            ->and((float) $hemoglobin->nilai_rujukan_min)->toBe(13.4)
            ->and((float) $hemoglobin->nilai_rujukan_min_perempuan)->toBe(11.4)
            ->and((float) $hemoglobin->nilai_rujukan_max_perempuan)->toBe(15.1)
            ->and($hemoglobin->keterangan_rujukan)->toContain('L: 13.4 - 17.7 g/dL')
            ->and($darah->parameterLab()->where('nama_parameter', 'HITUNG JENIS - Eosinofil')->exists())->toBeTrue();

        $hb = PemeriksaanLab::where('kode', 'HB')->firstOrFail();
        expect($hb->tarif)->toBe('0.00')
            ->and($hb->parameterLab()->where('nama_parameter', 'Hemoglobin')->exists())->toBeTrue();
    } finally {
        unlink($layanan);
        unlink($harga);
    }
});

test('panel dengan nama panjang diimpor dengan kode muat kolom', function () {
    $header = ['Bidang', 'Nama Pemeriksaan', 'Text Hasil', 'Model Hitung', 'Text Reference', 'Normal Laki', 'Normal Perempuan', 'Umur', 'Urutan', 'Metode'];
    $layanan = buatXlsxLabUji([
        'IMUNO' => [
            ['Laboratorium Klinik Mitra Utama'],
            [],
            $header,
            ['IMUNO SEROLOGI', 'IGM SALMONELLA (Tubex TF)', 'IGM SALMONELLA (Tubex TF)', 'Text', '', '', '', '0 - 99999 @Bulan', '1', ''],
            ['IMUNO SEROLOGI', 'IGM SALMONELLA (Tubex TF)', '    Hasil', 'Text', '', '', '', '0 - 99999 @Bulan', '2', ''],
        ],
    ]);

    try {
        $this->artisan('lab:impor-master', ['layanan' => $layanan, 'harga' => null])->assertSuccessful();

        $panel = PemeriksaanLab::where('nama', 'IGM SALMONELLA (Tubex TF)')->firstOrFail();
        expect($panel->kode)->toBe('IGM-SALMONELLA-TUBEX-TF');
    } finally {
        unlink($layanan);
    }
});
