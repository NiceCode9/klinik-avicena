<?php

use App\Models\Master\LoincLab;
use App\Models\Master\ParameterLab;
use App\Models\Master\PemeriksaanLab;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    buatMenu('dasbor', 'dashboard', 'Dasbor');
    buatMenu('master.parameter_lab', 'parameter-lab.index', 'Parameter Lab');
    buatMenu('master.pemeriksaan_lab', 'pemeriksaan-lab.index', 'Pemeriksaan Lab');
});

function buatLoincParameter(string $code): void
{
    LoincLab::create([
        'kategori' => 'Hematologi',
        'nama_pemeriksaan' => 'Hemoglobin',
        'permintaan_hasil' => 'Permintaan & Hasil',
        'code' => $code,
        'display' => 'Hemoglobin [Mass/volume] in Blood',
        'timing' => 'Pt',
        'code_of_system' => 'http://loinc.org',
        'version_first_released' => '1.0',
        'version_last_released' => '1.0',
    ]);
}

test('pengguna dengan hak dapat membuka daftar dan menambah parameter manual', function () {
    buatLoincParameter('718-7');

    $this->actingAs(penggunaDenganIzin(['dasbor', 'master.parameter_lab']))
        ->get(route('parameter-lab.index'))
        ->assertOk()
        ->assertSee('Daftar Parameter Lab');

    $this->actingAs(penggunaDenganIzin(['dasbor', 'master.parameter_lab']))
        ->post(route('parameter-lab.store'), [
            'nama_parameter' => 'Hemoglobin',
            'bidang' => 'HEMATOLOGI',
            'kode_loinc' => '718-7',
            'nama_loinc' => 'Hemoglobin',
            'satuan' => 'g/dL',
            'satuan_ucum' => 'g/dL',
            'jenis_nilai' => 'numerik',
            'nilai_rujukan_min' => '13.4',
            'nilai_rujukan_max' => '17.7',
            'nilai_rujukan_min_perempuan' => '11.4',
            'nilai_rujukan_max_perempuan' => '15.1',
        ])
        ->assertRedirect(route('parameter-lab.index'));

    $this->assertDatabaseHas('mtr_parameter_lab', [
        'nama_parameter' => 'Hemoglobin',
        'bidang' => 'HEMATOLOGI',
        'kode_loinc' => '718-7',
        'satuan_ucum' => 'g/dL',
        'nilai_rujukan_min_perempuan' => '11.400',
        'nilai_rujukan_max_perempuan' => '15.100',
    ]);
});

test('pengguna tanpa izin parameter ditolak', function () {
    $this->actingAs(penggunaDenganIzin(['dasbor']))
        ->get(route('parameter-lab.index'))
        ->assertForbidden();

    $this->actingAs(penggunaDenganIzin(['dasbor']))
        ->post(route('parameter-lab.store'), ['nama_parameter' => 'Hemoglobin'])
        ->assertForbidden();
});

test('parameter dapat diubah dan kode LOINC tak dikenal ditolak', function () {
    $parameter = ParameterLab::create(['nama_parameter' => 'Hemoglobin', 'jenis_nilai' => 'numerik']);

    $this->actingAs(penggunaDenganIzin(['dasbor', 'master.parameter_lab']))
        ->put(route('parameter-lab.update', $parameter), [
            'nama_parameter' => 'Hemoglobin',
            'bidang' => 'HEMATOLOGI',
            'kode_loinc' => '9999-9',
            'jenis_nilai' => 'numerik',
        ])
        ->assertSessionHasErrors('kode_loinc');

    buatLoincParameter('718-7');

    $this->actingAs(penggunaDenganIzin(['dasbor', 'master.parameter_lab']))
        ->put(route('parameter-lab.update', $parameter), [
            'nama_parameter' => 'Hemoglobin',
            'bidang' => 'HEMATOLOGI',
            'kode_loinc' => '718-7',
            'nama_loinc' => 'Hemoglobin',
            'satuan' => 'g/dL',
            'satuan_ucum' => 'g/dL',
            'jenis_nilai' => 'numerik',
            'nilai_rujukan_min' => '13.4',
            'nilai_rujukan_max' => '17.7',
        ])
        ->assertRedirect(route('parameter-lab.index'));

    expect($parameter->fresh()->bidang)->toBe('HEMATOLOGI');
});

test('parameter tak terpakai dapat dihapus, yang terpasang di panel tidak', function () {
    $bebas = ParameterLab::create(['nama_parameter' => 'Parameter Bebas', 'jenis_nilai' => 'kualitatif']);
    $terpasang = ParameterLab::create(['nama_parameter' => 'Hemoglobin', 'jenis_nilai' => 'numerik']);
    $panel = PemeriksaanLab::create(['kode' => 'DARAH-LENGKAP', 'nama' => 'Darah Lengkap', 'tarif' => 70000]);
    $panel->parameterLab()->attach($terpasang->id, ['urutan' => 1]);

    $this->actingAs(penggunaDenganIzin(['dasbor', 'master.parameter_lab']))
        ->delete(route('parameter-lab.destroy', $bebas))
        ->assertRedirect(route('parameter-lab.index'));

    $this->assertSoftDeleted('mtr_parameter_lab', ['id' => $bebas->id]);

    $this->actingAs(penggunaDenganIzin(['dasbor', 'master.parameter_lab']))
        ->delete(route('parameter-lab.destroy', $terpasang))
        ->assertSessionHasErrors('galat');

    $this->assertDatabaseHas('mtr_parameter_lab', ['id' => $terpasang->id, 'deleted_at' => null]);
});
