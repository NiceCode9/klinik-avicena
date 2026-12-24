<?php

use App\Models\Lab\Permintaan;
use App\Models\Master\ParameterLab;
use App\Models\Master\Pasien;
use App\Models\Master\PemeriksaanLab;
use App\Models\Master\Snomed;
use App\Models\Registrasi\Kunjungan;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    buatMenu('dasbor', 'dashboard', 'Dasbor');
    buatMenu('lab.spesimen', 'spesimen.index', 'Pengambilan Spesimen');
    buatMenu('satusehat.pemetaan', 'satusehat-pemetaan.index', 'Pemetaan Terminologi');
});

function buatPermintaanSpesimenUji(): Permintaan
{
    $panel = PemeriksaanLab::create([
        'kode' => 'DARAH-LENGKAP',
        'nama' => 'Darah Lengkap',
        'bidang' => 'HEMATOLOGI',
        'kode_spesimen' => '119297000',
        'nama_spesimen' => 'Blood specimen',
        'tarif' => 70000,
    ]);
    $param = ParameterLab::create(['nama_parameter' => 'Hemoglobin', 'jenis_nilai' => 'numerik']);
    $panel->parameterLab()->attach($param->id, ['urutan' => 1]);

    $pasien = Pasien::factory()->create();
    $kunjungan = Kunjungan::create([
        'no_kunjungan' => 'KJ-TEST-0001',
        'pasien_id' => $pasien->id,
        'tanggal_kunjungan' => today(),
        'jenis_kunjungan' => 'poli',
        'status' => 'lab',
    ]);

    $permintaan = Permintaan::create([
        'no_permintaan' => 'LP-20261221-0001',
        'kunjungan_id' => $kunjungan->id,
        'sumber' => 'rujukan',
        'status' => 'menunggu',
        'dikunci' => false,
    ]);
    $permintaan->permintaanDetail()->create([
        'pemeriksaan_lab_id' => $panel->id,
        'tarif' => 70000,
    ]);

    return $permintaan;
}

test('form pengambilan spesimen menampilkan permintaan terpilih dan field otomatis dari panel', function () {
    $permintaan = buatPermintaanSpesimenUji();

    $this->actingAs(penggunaDenganIzin(['dasbor', 'lab.spesimen', 'satusehat.pemetaan']))
        ->get(route('spesimen.create', ['permintaan_id' => $permintaan->id]))
        ->assertOk()
        ->assertSee('LP-20261221-0001')
        ->assertSee('name="kode_spesimen" maxlength="30" disabled', false)
        ->assertSee('name="nama_spesimen" maxlength="100" disabled', false)
        ->assertSee('data-sistem="specimen"', false)
        ->assertSee('<option value="diambil" selected>Diambil</option>', false);
});

test('daftar pengambilan menyediakan tombol catat per permintaan', function () {
    buatPermintaanSpesimenUji();

    $this->actingAs(penggunaDenganIzin(['dasbor', 'lab.spesimen']))
        ->get(route('spesimen.index'))
        ->assertOk()
        ->assertSee('Catat Pengambilan')
        ->assertSee('permintaan_id=');
});

test('simpan spesimen tanpa kode memakai kode panel dan status awal diambil', function () {
    $permintaan = buatPermintaanSpesimenUji();

    $this->actingAs(penggunaDenganIzin(['dasbor', 'lab.spesimen', 'satusehat.pemetaan']))
        ->post(route('spesimen.store'), [
            'permintaan_id' => $permintaan->id,
        ])
        ->assertRedirect(route('spesimen.index'));

    $this->assertDatabaseHas('lab_spesimen', [
        'permintaan_id' => $permintaan->id,
        'kode_spesimen' => '119297000',
        'status' => 'diambil',
    ]);
});

test('kode spesimen non-specimen ditolak saat simpan', function () {
    Snomed::create(['concept_id' => '162550003', 'term' => 'Regularly eats 3 meals/day (finding)']);
    $permintaan = buatPermintaanSpesimenUji();

    $this->actingAs(penggunaDenganIzin(['dasbor', 'lab.spesimen', 'satusehat.pemetaan']))
        ->post(route('spesimen.store'), [
            'permintaan_id' => $permintaan->id,
            'kode_spesimen' => '162550003',
            'nama_spesimen' => 'Regularly eats 3 meals/day (finding)',
            'status' => 'diambil',
        ])
        ->assertSessionHasErrors('kode_spesimen');
});

test('antrean lab membuka form catat spesimen dalam modal untuk permintaan baris', function () {
    $permintaan = buatPermintaanSpesimenUji();

    $this->actingAs(penggunaDenganIzin(['dasbor', 'lab.antrean', 'lab.spesimen', 'satusehat.pemetaan']))
        ->get(route('lab-antrean.index'))
        ->assertOk()
        ->assertSee('id="modal-spesimen"', false)
        ->assertSee('data-bs-target="#modal-spesimen"', false)
        ->assertSee('data-permintaan-id="'.$permintaan->id.'"', false)
        ->assertSee('data-no-permintaan="LP-20261221-0001"', false)
        ->assertSee('data-pasien="'.$permintaan->kunjungan->pasien->nama_lengkap.'"', false)
        ->assertSee('name="permintaan_id" id="modal-spesimen-permintaan-id"', false)
        ->assertSee('name="asal" value="antrean"', false)
        ->assertSee('name="kode_spesimen" maxlength="30" disabled', false)
        ->assertSee('name="nama_spesimen" maxlength="100" disabled', false);
});

test('simpan spesimen dari modal antrean kembali ke halaman antrean lab', function () {
    $permintaan = buatPermintaanSpesimenUji();

    $this->actingAs(penggunaDenganIzin(['dasbor', 'lab.spesimen']))
        ->post(route('spesimen.store'), [
            'permintaan_id' => $permintaan->id,
            'asal' => 'antrean',
        ])
        ->assertRedirect(route('lab-antrean.index'));
});
