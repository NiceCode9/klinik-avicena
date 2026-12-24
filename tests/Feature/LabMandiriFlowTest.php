<?php

use App\Models\Lab\Permintaan;
use App\Models\Master\Dokter;
use App\Models\Master\Pasien;
use App\Models\Master\PemeriksaanLab;
use App\Models\Master\Poli;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    buatMenu('dasbor', 'dashboard', 'Dasbor');
    buatMenu('pendaftaran.lab_mandiri', 'lab-mandiri.index', 'Pendaftaran Lab Mandiri');
});

function siapkanLabMandiri(): array
{
    $poliLab = Poli::factory()->create(['kode' => 'LAB', 'nama' => 'Poli Lab', 'aktif' => true]);
    $dokter = Dokter::factory()->create(['poli_id' => $poliLab->id, 'nama' => 'dr. Lab', 'aktif' => true]);
    $lab = PemeriksaanLab::create(['kode' => 'LAB01', 'nama' => 'Gula Darah', 'tarif' => 15000, 'aktif' => true]);

    return [$dokter, $lab];
}

test('pencarian NIK pasien terdaftar menampilkan pilihan dokter tanpa form pasien baru', function () {
    siapkanLabMandiri();
    $pasien = Pasien::factory()->create(['nik' => '3201234567890001', 'nama_lengkap' => 'Siti Aminah']);
    $user = penggunaDenganIzin(['dasbor', 'pendaftaran.lab_mandiri']);

    $this->actingAs($user)
        ->get(route('lab-mandiri.create', ['nik' => '3201234567890001']))
        ->assertOk()
        ->assertSee('Pasien ditemukan')
        ->assertSee('Siti Aminah')
        ->assertSee('name="pasien_id"', false)
        ->assertSee('value="'.$pasien->id.'"', false)
        ->assertSee('name="dokter_id"', false)
        ->assertDontSee('name="nama_lengkap"', false);
});

test('pencarian NIK tidak ditemukan menampilkan form pendaftaran pasien baru', function () {
    siapkanLabMandiri();
    $user = penggunaDenganIzin(['dasbor', 'pendaftaran.lab_mandiri']);

    $this->actingAs($user)
        ->get(route('lab-mandiri.create', ['nik' => '9999999999999999']))
        ->assertOk()
        ->assertSee('belum terdaftar')
        ->assertSee('name="nik" value="9999999999999999"', false)
        ->assertSee('name="nama_lengkap"', false)
        ->assertSee('name="dokter_id"', false);
});

test('NIK tidak valid ditolak saat pencarian', function () {
    siapkanLabMandiri();
    $user = penggunaDenganIzin(['dasbor', 'pendaftaran.lab_mandiri']);

    $this->actingAs($user)
        ->get(route('lab-mandiri.create', ['nik' => '123']))
        ->assertOk()
        ->assertSee('NIK harus 16 digit angka.')
        ->assertDontSee('name="dokter_id"', false);
});

test('pasien terdaftar hasil pencarian NIK langsung dibuatkan permintaan lab', function () {
    [$dokter, $lab] = siapkanLabMandiri();
    $pasien = Pasien::factory()->create(['nik' => '3201234567890001']);
    $user = penggunaDenganIzin(['dasbor', 'pendaftaran.lab_mandiri']);

    $this->actingAs($user)
        ->post(route('lab-mandiri.store'), [
            'pasien_id' => $pasien->id,
            'dokter_id' => $dokter->id,
            'pemeriksaan_lab_ids' => [$lab->id],
        ])
        ->assertRedirect(route('lab-mandiri.index'));

    expect(Pasien::count())->toBe(1)
        ->and(Permintaan::firstOrFail()->kunjungan->pasien_id)->toBe($pasien->id);
});

test('pasien baru hasil pencarian NIK didaftarkan sekaligus dibuatkan permintaan lab', function () {
    [$dokter, $lab] = siapkanLabMandiri();
    $user = penggunaDenganIzin(['dasbor', 'pendaftaran.lab_mandiri']);

    $this->actingAs($user)
        ->post(route('lab-mandiri.store'), [
            'nik' => '3201234567890002',
            'nama_lengkap' => 'Budi',
            'tanggal_lahir' => '1990-01-01',
            'jenis_kelamin' => 'L',
            'dokter_id' => $dokter->id,
            'pemeriksaan_lab_ids' => [$lab->id],
        ])
        ->assertRedirect(route('lab-mandiri.index'));

    $pasien = Pasien::where('nama_lengkap', 'Budi')->firstOrFail();

    expect($pasien->nik)->toBe('3201234567890002')
        ->and(Permintaan::firstOrFail()->kunjungan->pasien_id)->toBe($pasien->id);
});
