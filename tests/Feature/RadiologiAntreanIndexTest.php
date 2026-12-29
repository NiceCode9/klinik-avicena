<?php

use App\Models\Master\Pasien;
use App\Models\Rad\Permintaan;
use App\Models\Registrasi\Kunjungan;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    buatMenu('rad.antrean', 'radiologi-antrean.index', 'Antrean Radiologi');
});

function buatPermintaanAntreanRadiologi(string $noKunjungan, string $noRm, string $nama, string $noPermintaan, string $tanggal): Permintaan
{
    $pasien = Pasien::factory()->create(['no_rekam_medis' => $noRm, 'nama_lengkap' => $nama]);
    $kunjungan = Kunjungan::create([
        'no_kunjungan' => $noKunjungan,
        'pasien_id' => $pasien->id,
        'tanggal_kunjungan' => $tanggal,
        'jenis_kunjungan' => 'poli',
        'status' => 'diperiksa',
    ]);

    return Permintaan::create([
        'no_permintaan' => $noPermintaan,
        'kunjungan_id' => $kunjungan->id,
        'sumber' => 'rujukan',
        'status' => 'menunggu',
        'dikunci' => false,
    ]);
}

test('antrean radiologi default menampilkan hari ini', function () {
    buatPermintaanAntreanRadiologi('KJ-HARI-INI', 'RM-001', 'Budi Hari Ini', 'RD-HARI-INI', today()->toDateString());
    buatPermintaanAntreanRadiologi('KJ-KEMARIN', 'RM-002', 'Siti Kemarin', 'RD-KEMARIN', today()->subDay()->toDateString());
    $user = penggunaDenganIzin(['rad.antrean']);

    $this->actingAs($user)
        ->get(route('radiologi-antrean.index'))
        ->assertOk()
        ->assertSee('KJ-HARI-INI')
        ->assertSee('RD-HARI-INI')
        ->assertDontSee('RD-KEMARIN');
});

test('filter tanggal dan pencarian membatasi daftar antrean radiologi', function () {
    buatPermintaanAntreanRadiologi('KJ-A', 'RM-A', 'Pasien A', 'RD-A', '2026-12-20');
    buatPermintaanAntreanRadiologi('KJ-B', 'RM-B', 'Pasien B', 'RD-B', '2026-12-20');
    $user = penggunaDenganIzin(['rad.antrean']);

    $this->actingAs($user)
        ->get(route('radiologi-antrean.index', ['tanggal' => '2026-12-20', 'q' => 'Pasien A']))
        ->assertOk()
        ->assertSee('RD-A')
        ->assertDontSee('RD-B');
});
