<?php

use App\Models\Master\ParameterLab;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function buatParameterUcumUji(string $nama, string $satuan): ParameterLab
{
    return ParameterLab::create([
        'nama_parameter' => $nama,
        'bidang' => 'HEMATOLOGI',
        'satuan' => $satuan,
        'jenis_nilai' => 'numerik',
        'nilai_rujukan_min' => 1,
        'nilai_rujukan_max' => 2,
    ]);
}

test('petakan ucum dry-run tidak mengubah data', function () {
    buatParameterUcumUji('Hemoglobin', 'g/dL');

    $this->artisan('lab:petakan-ucum', ['--dry-run' => true])
        ->assertSuccessful()
        ->expectsOutputToContain('Hemoglobin');

    expect(ParameterLab::where('nama_parameter', 'Hemoglobin')->value('satuan_ucum'))->toBeNull();
});

test('petakan ucum menerapkan dictionary normalisasi dan koreksi satuan khusus', function () {
    buatParameterUcumUji('Hemoglobin', 'g/dL');
    buatParameterUcumUji('Chlorida', 'mMol/L');
    buatParameterUcumUji('LED', '/JAMII');
    buatParameterUcumUji('Globulin', 'mg/dL');
    buatParameterUcumUji('Protein Total', 'U/L');
    buatParameterUcumUji('Lekosit', 'mg/dL');
    buatParameterUcumUji('Mikroskopis - Epithel', '/lpk');
    buatParameterUcumUji('Trombosit', '/mm3');

    $this->artisan('lab:petakan-ucum')
        ->assertSuccessful()
        ->expectsOutputToContain('Lekosit');

    $byNama = ParameterLab::pluck('satuan_ucum', 'nama_parameter');
    $satuanByNama = ParameterLab::pluck('satuan', 'nama_parameter');

    $trombosit = ParameterLab::where('nama_parameter', 'Trombosit')->first();
    expect($trombosit?->satuan_ucum)->toBe('10*3/uL')
        ->and($byNama['Hemoglobin'])->toBe('g/dL')
        ->and($byNama['Chlorida'])->toBe('mmol/L')
        ->and($byNama['LED'])->toBe('mm/h')
        ->and($satuanByNama['LED'])->toBe('mm/jam')
        ->and($byNama['Globulin'])->toBe('g/dL')
        ->and($satuanByNama['Globulin'])->toBe('g/dL')
        ->and($byNama['Protein Total'])->toBe('g/dL')
        ->and($satuanByNama['Protein Total'])->toBe('g/dL')
        ->and($byNama['Lekosit'])->toBeNull()
        ->and($satuanByNama['Lekosit'])->toBe('mg/dL')
        ->and($byNama['Mikroskopis - Epithel'])->toBeNull();

    // Idempoten: run kedua tidak mengubah kode.
    $this->artisan('lab:petakan-ucum')->assertSuccessful();

    expect(ParameterLab::where('nama_parameter', 'Hemoglobin')->value('satuan_ucum'))->toBe('g/dL');
});
