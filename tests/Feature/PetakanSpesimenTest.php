<?php

use App\Models\Master\PemeriksaanLab;
use App\Models\Master\Snomed;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function seedKonsepSpecimenUji(): void
{
    Snomed::create(['concept_id' => '119297000', 'term' => 'Blood specimen']);
    Snomed::create(['concept_id' => '122551003', 'term' => 'Peripheral blood specimen']);
    Snomed::create(['concept_id' => '119364003', 'term' => 'Serum specimen']);
    Snomed::create(['concept_id' => '119339001', 'term' => 'Stool specimen']);
}

function buatPanelSpecimenUji(string $kode, string $nama, string $bidang): PemeriksaanLab
{
    return PemeriksaanLab::create([
        'kode' => $kode,
        'nama' => $nama,
        'bidang' => $bidang,
        'tarif' => 0,
        'aktif' => true,
    ]);
}

test('petakan specimen dry-run tidak mengubah data', function () {
    seedKonsepSpecimenUji();
    buatPanelSpecimenUji('DARAH-LENGKAP', 'Darah Lengkap', 'HEMATOLOGI');

    $this->artisan('lab:petakan-spesimen', ['--dry-run' => true])
        ->assertSuccessful()
        ->expectsOutputToContain('DARAH-LENGKAP: - -> 119297000');

    expect(PemeriksaanLab::where('kode', 'DARAH-LENGKAP')->value('kode_spesimen'))->toBeNull();
});

test('petakan specimen menerapkan peta bidang dan override panel secara idempoten', function () {
    seedKonsepSpecimenUji();
    buatPanelSpecimenUji('DARAH-LENGKAP', 'Darah Lengkap', 'HEMATOLOGI');
    buatPanelSpecimenUji('HAPUSAN-DARAH', 'Hapusan Darah', 'HEMATOLOGI');
    buatPanelSpecimenUji('HBA-1C', 'HbA-1C', 'GULA DARAH');
    buatPanelSpecimenUji('ALBUMIN', 'Albumin', 'TEST FUNGSI HATI');
    buatPanelSpecimenUji('FAECES-LENGKAP', 'Faeces Lengkap', 'FAECES');
    buatPanelSpecimenUji('PANEL-X', 'Panel X', 'TANPA_PETA');
    buatPanelSpecimenUji('CHOLESTEROL-TOTAL', 'Cholesterol Total', 'LEMAK');

    $this->artisan('lab:petakan-spesimen')
        ->assertSuccessful()
        ->expectsOutputToContain('PANEL-X');

    expect(PemeriksaanLab::where('kode', 'DARAH-LENGKAP')->value('kode_spesimen'))->toBe('119297000')
        ->and(PemeriksaanLab::where('kode', 'HAPUSAN-DARAH')->value('kode_spesimen'))->toBe('122551003')
        ->and(PemeriksaanLab::where('kode', 'HAPUSAN-DARAH')->value('nama_spesimen'))->toBe('Peripheral blood specimen')
        ->and(PemeriksaanLab::where('kode', 'HBA-1C')->value('kode_spesimen'))->toBe('119297000')
        ->and(PemeriksaanLab::where('kode', 'ALBUMIN')->value('kode_spesimen'))->toBe('119364003')
        ->and(PemeriksaanLab::where('kode', 'FAECES-LENGKAP')->value('kode_spesimen'))->toBe('119339001')
        ->and(PemeriksaanLab::where('kode', 'PANEL-X')->value('kode_spesimen'))->toBeNull();

    // Konsep Serum tidak ada di seed khusus ini? (ada) — CHOLESTEROL-TOTAL bidang LEMAK memakai Serum.
    expect(PemeriksaanLab::where('kode', 'CHOLESTEROL-TOTAL')->value('kode_spesimen'))->toBe('119364003');

    $this->artisan('lab:petakan-spesimen')->assertSuccessful();

    expect(PemeriksaanLab::where('kode', 'DARAH-LENGKAP')->value('kode_spesimen'))->toBe('119297000');
});

test('konsep specimen yang hilang dari database dilaporkan dan panel tidak diubah', function () {
    // Sengaja tanpa seed Serum specimen.
    Snomed::create(['concept_id' => '119297000', 'term' => 'Blood specimen']);
    $panel = buatPanelSpecimenUji('ALBUMIN', 'Albumin', 'TEST FUNGSI HATI');

    $this->artisan('lab:petakan-spesimen')
        ->assertSuccessful()
        ->expectsOutputToContain('119364003');

    expect($panel->fresh()->kode_spesimen)->toBeNull();
});
