<?php

use App\Models\Master\LoincLab;
use App\Models\Master\ParameterLab;
use App\Models\Master\PemeriksaanLab;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function buatLoincUji(string $code, string $nama, string $ph, string $satuan = ''): LoincLab
{
    return LoincLab::create([
        'kategori' => 'Hematologi',
        'nama_pemeriksaan' => $nama,
        'permintaan_hasil' => $ph,
        'code' => $code,
        'display' => $nama,
        'timing' => 'Pt',
        'code_of_system' => 'http://loinc.org',
        'version_first_released' => '1.0',
        'version_last_released' => '1.0',
        'satuan' => $satuan ?: null,
        'unit_of_measure' => $satuan ?: null,
        'scale' => 'Qn',
        'system' => 'Bld',
    ]);
}

test('petakan loinc dry-run tidak menulis dan apply menetapkan kode termasuk override', function () {
    buatLoincUji('718-7', 'Hemoglobin', 'Permintaan & Hasil', 'g/dL');
    buatLoincUji('9999-9', 'Hemoglobin', 'Hasil', 'g/dL');
    buatLoincUji('6690-2', 'Leukosit', 'Permintaan & Hasil', '10^3/µL');
    buatLoincUji('57021-8', 'Darah perifer lengkap', 'Permintaan');
    buatLoincUji('2345-7', 'Glukosa serum', 'Permintaan & Hasil', 'mg/dL');
    buatLoincUji('3024-7', 'T4 bebas', 'Permintaan & Hasil', 'ng/dL');

    $panel = PemeriksaanLab::create(['kode' => 'DARAH-LENGKAP', 'nama' => 'Darah Lengkap', 'bidang' => 'HEMATOLOGI', 'tarif' => 70000]);
    $panelGlukosa = PemeriksaanLab::create(['kode' => 'GLUCOSA-PUASA', 'nama' => 'Glucosa Puasa', 'bidang' => 'GULA DARAH', 'tarif' => 25000]);
    $paramHb = ParameterLab::create(['nama_parameter' => 'Hemoglobin', 'satuan' => 'g/dL', 'jenis_nilai' => 'numerik']);
    $paramLekosit = ParameterLab::create(['nama_parameter' => 'Lekosit', 'satuan' => 'mg/dL', 'jenis_nilai' => 'numerik']);
    $paramFt4 = ParameterLab::create(['nama_parameter' => 'FT-4 ( Free T - 4 )', 'satuan' => 'ng/dl', 'jenis_nilai' => 'numerik']);
    $panel->parameterLab()->attach([$paramHb->id => ['urutan' => 1], $paramLekosit->id => ['urutan' => 2], $paramFt4->id => ['urutan' => 3]]);

    $this->artisan('lab:petakan-loinc', ['--dry-run' => true])
        ->assertSuccessful()
        ->expectsOutputToContain('DARAH-LENGKAP');

    expect($panel->fresh()->kode_loinc)->toBeNull()
        ->and($paramHb->fresh()->kode_loinc)->toBeNull();

    $this->artisan('lab:petakan-loinc')->assertSuccessful();

    // Override sinonim menang atas kandidat exact yang ambigu (Hemoglobin ada dua).
    expect($panel->fresh()->kode_loinc)->toBe('57021-8')
        ->and($panelGlukosa->fresh()->kode_loinc)->toBe('2345-7')
        ->and($paramHb->fresh()->kode_loinc)->toBe('718-7')
        ->and($paramHb->fresh()->nama_loinc)->toBe('Hemoglobin')
        ->and($paramLekosit->fresh()->kode_loinc)->toBe('6690-2')
        ->and($paramFt4->fresh()->kode_loinc)->toBe('3024-7');

    // Idempoten: run kedua tidak mengubah kode.
    $this->artisan('lab:petakan-loinc')->assertSuccessful();

    expect($panel->fresh()->kode_loinc)->toBe('57021-8');
});

test('kandidat ambigu tidak diterapkan dan tanpa kandidat dilaporkan', function () {
    buatLoincUji('82040-4', 'Albumin', 'Permintaan & Hasil', 'g/dL');
    buatLoincUji('1751-7', 'Albumin', 'Permintaan & Hasil', 'g/dL');

    $param = ParameterLab::create(['nama_parameter' => 'Albumin', 'satuan' => 'g/dL', 'jenis_nilai' => 'numerik']);
    $panelAneh = PemeriksaanLab::create(['kode' => 'ANEH', 'nama' => 'Zzz Pemeriksaan Aneh', 'bidang' => 'LAINNYA', 'tarif' => 0]);

    $this->artisan('lab:petakan-loinc')
        ->assertSuccessful()
        ->expectsOutputToContain('ANEH');

    expect($param->fresh()->kode_loinc)->toBeNull()
        ->and($panelAneh->fresh()->kode_loinc)->toBeNull();
});
