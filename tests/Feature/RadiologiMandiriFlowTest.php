<?php

use App\Models\Master\Dokter;
use App\Models\Master\Pasien;
use App\Models\Master\Poli;
use App\Models\Master\Radiologi as MasterRadiologi;
use App\Models\Rad\Permintaan;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    buatMenu('dasbor', 'dashboard', 'Dasbor');
    buatMenu('pendaftaran.radiologi_mandiri', 'radiologi-mandiri.index', 'Pendaftaran Radiologi Mandiri');
});

function siapkanRadiologiMandiri(): array
{
    $poliRad = Poli::factory()->create(['kode' => 'RAD', 'nama' => 'Radiologi', 'aktif' => true]);
    $dokter = Dokter::factory()->create(['poli_id' => $poliRad->id, 'nama' => 'dr. Radiologi', 'aktif' => true]);
    $rad = MasterRadiologi::create(['kode' => 'RAD01', 'nama' => 'Thorax PA', 'harga_umum' => 85000, 'aktif' => true]);

    return [$dokter, $rad];
}

test('pencarian NIK pasien terdaftar menampilkan pilihan dokter tanpa form pasien baru', function () {
    siapkanRadiologiMandiri();
    $pasien = Pasien::factory()->create(['nik' => '3201234567890001', 'nama_lengkap' => 'Siti Aminah']);
    $user = penggunaDenganIzin(['dasbor', 'pendaftaran.radiologi_mandiri']);

    $this->actingAs($user)
        ->get(route('radiologi-mandiri.create', ['nik' => '3201234567890001']))
        ->assertOk()
        ->assertSee('Pasien ditemukan')
        ->assertSee('Siti Aminah')
        ->assertSee('name="pasien_id"', false)
        ->assertSee('name="dokter_id"', false)
        ->assertDontSee('name="nama_lengkap"', false);
});

test('radiologi_ids duplikat ditolak validasi', function () {
    [$dokter, $rad] = siapkanRadiologiMandiri();
    $pasien = Pasien::factory()->create(['nik' => '3201234567890001']);
    $user = penggunaDenganIzin(['dasbor', 'pendaftaran.radiologi_mandiri']);

    $this->actingAs($user)
        ->post(route('radiologi-mandiri.store'), [
            'pasien_id' => $pasien->id,
            'dokter_id' => $dokter->id,
            'radiologi_ids' => [$rad->id, $rad->id],
        ])
        ->assertSessionHasErrors();
});

test('pasien terdaftar hasil pencarian NIK langsung dibuatkan permintaan radiologi', function () {
    [$dokter, $rad] = siapkanRadiologiMandiri();
    $pasien = Pasien::factory()->create(['nik' => '3201234567890001']);
    $user = penggunaDenganIzin(['dasbor', 'pendaftaran.radiologi_mandiri']);

    $this->actingAs($user)
        ->post(route('radiologi-mandiri.store'), [
            'pasien_id' => $pasien->id,
            'dokter_id' => $dokter->id,
            'radiologi_ids' => [$rad->id],
        ])
        ->assertRedirect(route('radiologi-mandiri.index'));

    expect(Pasien::count())->toBe(1)
        ->and(Permintaan::firstOrFail()->kunjungan->pasien_id)->toBe($pasien->id)
        ->and(Permintaan::firstOrFail()->sumber)->toBe('mandiri');
});
