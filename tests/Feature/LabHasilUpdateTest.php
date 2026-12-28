<?php

use App\Models\Lab\Permintaan;
use App\Models\Lab\PermintaanDetail;
use App\Models\Lab\Spesimen;
use App\Models\Master\ParameterLab;
use App\Models\Master\Pasien;
use App\Models\Master\PemeriksaanLab;
use App\Models\Registrasi\Kunjungan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    buatMenu('lab.hasil', 'lab-hasil.index', 'Hasil Lab');
});

function adminLabUpdate(): User
{
    return penggunaDenganIzin(['lab.hasil']);
}

/**
 * Satu permintaan + satu detail + satu parameter terpasang di panelnya.
 *
 * @return array{Permintaan, PermintaanDetail, ParameterLab, PemeriksaanLab}
 */
function buatPermintaanLabUpdate(string $kode): array
{
    $pasien = Pasien::factory()->create();
    $kunjungan = Kunjungan::factory()->create(['pasien_id' => $pasien->id]);
    $permintaan = Permintaan::factory()->create([
        'kunjungan_id' => $kunjungan->id,
        'dikunci' => false,
    ]);

    $lab = PemeriksaanLab::create(['kode' => $kode, 'nama' => 'Gula '.$kode, 'tarif' => 10000, 'aktif' => true]);
    $param = ParameterLab::create(['nama_parameter' => 'Glukosa '.$kode, 'satuan' => 'mg/dL', 'nilai_rujukan_min' => 70, 'nilai_rujukan_max' => 100]);
    $lab->parameterLab()->attach($param->id, ['urutan' => 0]);

    $detail = PermintaanDetail::create(['permintaan_id' => $permintaan->id, 'pemeriksaan_lab_id' => $lab->id, 'tarif' => 10000]);

    return [$permintaan, $detail, $param, $lab];
}

test('detail milik permintaan lain tidak boleh menyimpan hasil', function () {
    [$permintaanA] = buatPermintaanLabUpdate('LABA');
    [, $detailB, $paramB] = buatPermintaanLabUpdate('LABB');

    $this->actingAs(adminLabUpdate())
        ->patch(route('lab-hasil.update', $permintaanA), [
            'hasil' => [$detailB->id => [$paramB->id => '999']],
        ])
        ->assertRedirect(route('lab-hasil.edit', $permintaanA))
        ->assertSessionHas('galat');

    $this->assertDatabaseMissing('lab_hasil', ['permintaan_detail_id' => $detailB->id]);
});

test('satu parameter gagal membatalkan seluruh penyimpanan hasil', function () {
    [$permintaan, $detail, $paramValid] = buatPermintaanLabUpdate('LABC');

    // Parameter ada di master, tapi tidak terpasang di panel pemeriksaan ini.
    $paramAsing = ParameterLab::create(['nama_parameter' => 'Asing', 'satuan' => 'mg/dL']);

    $this->actingAs(adminLabUpdate())
        ->patch(route('lab-hasil.update', $permintaan), [
            'hasil' => [$detail->id => [
                $paramValid->id => '85',
                $paramAsing->id => '1',
            ]],
        ])
        ->assertRedirect(route('lab-hasil.edit', $permintaan))
        ->assertSessionHas('galat');

    $this->assertDatabaseMissing('lab_hasil', ['permintaan_detail_id' => $detail->id]);
});

test('hasil valid dari detail milik sendiri tersimpan', function () {
    [$permintaan, $detail, $param] = buatPermintaanLabUpdate('LABD');

    $spesimen = Spesimen::create([
        'permintaan_id' => $permintaan->id,
        'kode_spesimen' => '119297000',
        'nama_spesimen' => 'Blood specimen',
        'status' => 'diterima',
        'waktu_pengambilan' => now(),
    ]);
    $detail->update(['spesimen_id' => $spesimen->id]);

    $this->actingAs(adminLabUpdate())
        ->patch(route('lab-hasil.update', $permintaan), [
            'hasil' => [$detail->id => [$param->id => '85']],
        ])
        ->assertRedirect(route('lab-hasil.edit', $permintaan))
        ->assertSessionHas('sukses');

    $this->assertDatabaseHas('lab_hasil', [
        'permintaan_detail_id' => $detail->id,
        'parameter_lab_id' => $param->id,
        'nilai' => '85',
        'penanda' => 'normal',
    ]);
});
