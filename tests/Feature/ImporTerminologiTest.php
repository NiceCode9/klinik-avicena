<?php

use App\Models\Master\Terminologi;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function fileCsvTerminologi(string $isi): string
{
    $berkas = tempnam(sys_get_temp_dir(), 'terminologi_');
    file_put_contents($berkas, $isi);

    return $berkas;
}

test('impor LOINC memfilter sistem dan idempoten', function () {
    $berkas = fileCsvTerminologi("code,display,code_of_system\n718-7,Hemoglobin,http://loinc.org\nX099080,Titer,http://terminology.kemkes.go.id/CodeSystem/examination\n");

    try {
        $opsi = [
            'sistem' => 'loinc',
            'berkas' => $berkas,
            '--kolom-kode' => 'code',
            '--kolom-display' => 'display',
            '--kolom-filter' => 'code_of_system',
            '--nilai-filter' => 'http://loinc.org',
        ];

        $this->artisan('satusehat:impor-terminologi', $opsi)->assertSuccessful();
        $this->artisan('satusehat:impor-terminologi', $opsi)->assertSuccessful();

        expect(Terminologi::where('sistem', 'loinc')->count())->toBe(1)
            ->and(Terminologi::where('kode', '718-7')->value('display'))->toBe('Hemoglobin');
    } finally {
        unlink($berkas);
    }
});

test('impor SNOMED menggabungkan sinonim per concept_id', function () {
    $berkas = fileCsvTerminologi("id,concept_id,term\n1,119297000,Blood specimen\n2,119297000,Blood specimen NOS\n3,122575003,Urine specimen\n");

    try {
        $this->artisan('satusehat:impor-terminologi', [
            'sistem' => 'snomed',
            'berkas' => $berkas,
            '--kolom-kode' => 'concept_id',
            '--kolom-display' => 'term',
        ])->assertSuccessful();

        expect(Terminologi::where('sistem', 'snomed')->count())->toBe(2)
            ->and(Terminologi::where('kode', '119297000')->value('display'))->toBe('Blood specimen');
    } finally {
        unlink($berkas);
    }
});

test('sistem atau berkas tidak valid ditolak', function () {
    $berkas = fileCsvTerminologi("kode,display\n718-7,Hemoglobin\n");

    try {
        $this->artisan('satusehat:impor-terminologi', [
            'sistem' => 'xxx',
            'berkas' => $berkas,
        ])->assertFailed();

        $this->artisan('satusehat:impor-terminologi', [
            'sistem' => 'loinc',
            'berkas' => $berkas.'-tidak-ada',
        ])->assertFailed();
    } finally {
        unlink($berkas);
    }
});

test('baris tanpa kode atau display dilewati', function () {
    $berkas = fileCsvTerminologi("kode,display\n,Hemoglobin\n718-7,\n718-8,Leukosit\n");

    try {
        $this->artisan('satusehat:impor-terminologi', [
            'sistem' => 'loinc',
            'berkas' => $berkas,
        ])->assertSuccessful();

        expect(Terminologi::where('sistem', 'loinc')->count())->toBe(1)
            ->and(Terminologi::where('kode', '718-8')->exists())->toBeTrue();
    } finally {
        unlink($berkas);
    }
});
