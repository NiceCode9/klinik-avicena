<?php

use App\Models\Lab\Permintaan;
use App\Models\Master\Pasien;
use App\Models\Registrasi\Kunjungan;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    buatMenu('dasbor', 'dashboard', 'Dasbor');
    buatMenu('lab.antrean', 'lab-antrean.index', 'Antrean Lab');
});

function buatPermintaanAntrean(string $noKunjungan, string $noRm, string $nama, string $noPermintaan, string $tanggal): Permintaan
{
    $pasien = Pasien::factory()->create(['no_rekam_medis' => $noRm, 'nama_lengkap' => $nama]);
    $kunjungan = Kunjungan::create([
        'no_kunjungan' => $noKunjungan,
        'pasien_id' => $pasien->id,
        'tanggal_kunjungan' => $tanggal,
        'jenis_kunjungan' => 'poli',
        'status' => 'lab',
    ]);

    return Permintaan::create([
        'no_permintaan' => $noPermintaan,
        'kunjungan_id' => $kunjungan->id,
        'sumber' => 'rujukan',
        'status' => 'menunggu',
        'dikunci' => false,
    ]);
}

test('antrean lab default menampilkan hari ini beserta kolom noreg dan nrm', function () {
    buatPermintaanAntrean('KJ-HARI-INI', 'RM-001', 'Budi Hari Ini', 'LP-HARI-INI', today()->toDateString());
    buatPermintaanAntrean('KJ-KEMARIN', 'RM-002', 'Siti Kemarin', 'LP-KEMARIN', today()->subDay()->toDateString());
    $user = penggunaDenganIzin(['dasbor', 'lab.antrean']);

    $this->actingAs($user)
        ->get(route('lab-antrean.index'))
        ->assertOk()
        ->assertSee('Noreg')
        ->assertSee('NRM')
        ->assertSee('KJ-HARI-INI')
        ->assertSee('RM-001')
        ->assertSee('Budi Hari Ini')
        ->assertSee('LP-HARI-INI')
        ->assertDontSee('LP-KEMARIN')
        ->assertDontSee('Siti Kemarin');
});

test('filter tanggal menampilkan data pada tanggal yang dipilih', function () {
    buatPermintaanAntrean('KJ-A', 'RM-A', 'Pasien A', 'LP-A', '2026-12-20');
    buatPermintaanAntrean('KJ-B', 'RM-B', 'Pasien B', 'LP-B', '2026-12-21');
    $user = penggunaDenganIzin(['dasbor', 'lab.antrean']);

    $this->actingAs($user)
        ->get(route('lab-antrean.index', ['tanggal' => '2026-12-20']))
        ->assertOk()
        ->assertSee('LP-A')
        ->assertDontSee('LP-B');
});

test('pencarian noreg nrm nama dan no lab dibatasi tanggal filter', function () {
    buatPermintaanAntrean('KJ-1', 'RM-111', 'Andi', 'LP-111', '2026-12-20');
    buatPermintaanAntrean('KJ-2', 'RM-222', 'Budi', 'LP-222', '2026-12-21');
    $user = penggunaDenganIzin(['dasbor', 'lab.antrean']);

    foreach (['KJ-1', 'RM-111', 'Andi', 'LP-111'] as $kataKunci) {
        $this->actingAs($user)
            ->get(route('lab-antrean.index', ['tanggal' => '2026-12-20', 'q' => $kataKunci]))
            ->assertOk()
            ->assertSee('LP-111')
            ->assertDontSee('LP-222');
    }

    $this->actingAs($user)
        ->get(route('lab-antrean.index', ['tanggal' => '2026-12-20', 'q' => 'KJ-2']))
        ->assertOk()
        ->assertDontSee('LP-111')
        ->assertDontSee('LP-222');
});
