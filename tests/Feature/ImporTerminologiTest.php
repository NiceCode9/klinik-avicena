<?php

use App\Models\Master\LoincLab;
use App\Models\Master\Snomed;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function fileCsvTerminologi(string $isi): string
{
    $berkas = tempnam(sys_get_temp_dir(), 'terminologi_');
    file_put_contents($berkas, $isi);

    return $berkas;
}

function headerCsvLoincLab(): string
{
    return 'kategori,nama_pemeriksaan,permintaan_hasil,spesimen,tipe_hasil,satuan,metode_analisis,code,display,component,property,timing,system,scale,method,unit_of_measure,code_of_system,version_first_released,version_last_released'."\n";
}

test('impor loinc-lab menyimpan semua baris termasuk examination dan idempoten', function () {
    $berkas = fileCsvTerminologi(headerCsvLoincLab()
        .'Kimia klinik,Hb,Permintaan & Hasil,Darah,Quantitative,g/dL,,718-7,Hemoglobin,Hemoglobin,Mass,Pt,Bld,Qn,,g/dL,http://loinc.org,1.0,1.0'."\n"
        .'Imunoserologi,Titer,Permintaan & Hasil,Serum,Ordinal,,,X099080,Titer,Titer,Titr,Pt,Ser,Ql,,,http://terminology.kemkes.go.id/CodeSystem/examination,1.0,1.1'."\n");

    try {
        $this->artisan('satusehat:impor-terminologi', ['jenis' => 'loinc-lab', 'berkas' => $berkas])->assertSuccessful();
        $this->artisan('satusehat:impor-terminologi', ['jenis' => 'loinc-lab', 'berkas' => $berkas])->assertSuccessful();

        expect(LoincLab::count())->toBe(2)
            ->and(LoincLab::where('code', '718-7')->value('display'))->toBe('Hemoglobin')
            ->and(LoincLab::where('code', 'X099080')->value('code_of_system'))
            ->toBe('http://terminology.kemkes.go.id/CodeSystem/examination')
            ->and(LoincLab::where('code', 'X099080')->first()->satuan)->toBeNull();
    } finally {
        unlink($berkas);
    }
});

test('impor snomed menyimpan sinonim sebagai baris terpisah dan idempoten', function () {
    $berkas = fileCsvTerminologi("id,concept_id,term,prop\n1,119297000,Blood specimen,\n2,119297000,Blood specimen NOS,\n3,122575003,Urine specimen,\n");

    try {
        $this->artisan('satusehat:impor-terminologi', ['jenis' => 'snomed', 'berkas' => $berkas])->assertSuccessful();
        $this->artisan('satusehat:impor-terminologi', ['jenis' => 'snomed', 'berkas' => $berkas])->assertSuccessful();

        expect(Snomed::count())->toBe(3)
            ->and(Snomed::where('concept_id', '119297000')->count())->toBe(2)
            ->and(Snomed::where('concept_id', '119297000')->first()->prop)->toBeNull();
    } finally {
        unlink($berkas);
    }
});

test('jenis atau berkas tidak valid ditolak', function () {
    $berkas = fileCsvTerminologi("code,display\n718-7,Hemoglobin\n");

    try {
        $this->artisan('satusehat:impor-terminologi', ['jenis' => 'xxx', 'berkas' => $berkas])->assertFailed();

        $this->artisan('satusehat:impor-terminologi', ['jenis' => 'loinc-lab', 'berkas' => $berkas.'-tidak-ada'])->assertFailed();

        $this->artisan('satusehat:impor-terminologi', ['jenis' => 'loinc-lab', 'berkas' => $berkas])->assertFailed();
    } finally {
        unlink($berkas);
    }
});

test('baris loinc tanpa kode atau display dilewati', function () {
    $berkas = fileCsvTerminologi(headerCsvLoincLab()
        .'Kimia klinik,Hb,Permintaan & Hasil,Darah,Quantitative,g/dL,,,,Hemoglobin,,,Pt,Bld,Qn,,,http://loinc.org,1.0,1.0'."\n"
        .'Kimia klinik,Hb,Permintaan & Hasil,Darah,Quantitative,g/dL,,718-7,,Hemoglobin,,Mass,Pt,Bld,Qn,,g/dL,http://loinc.org,1.0,1.0'."\n"
        .'Kimia klinik,Leukosit,Permintaan & Hasil,Darah,Quantitative,10^3/uL,,6690-2,Leukocytes,Leukocytes,NCnc,Pt,Bld,Qn,,10^3/uL,http://loinc.org,1.0,1.0'."\n");

    try {
        $this->artisan('satusehat:impor-terminologi', ['jenis' => 'loinc-lab', 'berkas' => $berkas])->assertSuccessful();

        expect(LoincLab::count())->toBe(1)
            ->and(LoincLab::where('code', '6690-2')->exists())->toBeTrue();
    } finally {
        unlink($berkas);
    }
});
