<?php

use App\Models\Erm\Pemeriksaan;
use App\Models\Master\Dokter;
use App\Models\Master\Pasien;
use App\Models\Master\Poli;
use App\Models\Registrasi\Antrean;
use App\Models\Registrasi\Kunjungan;
use App\Services\Registrasi\KunjunganService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    buatMenu('dasbor', 'dashboard', 'Dasbor');
    buatMenu('pendaftaran.kunjungan', 'kunjungan.index', 'Kunjungan & Antrean');
    buatMenu('pendaftaran.ttv', 'ttv.index', 'Pemeriksaan TTV');
    buatMenu('pendaftaran.pasien', 'pasien.index', 'Data Pasien');
});

function dataTtvLengkap2(array $ganti = []): array
{
    return $ganti + [
        'tekanan_darah_sistolik' => 120,
        'tekanan_darah_diastolik' => 80,
        'nadi' => 80,
        'frekuensi_napas' => 18,
        'suhu' => 36.5,
        'berat_badan' => 60.5,
        'tinggi_badan' => 170,
        'saturasi_oksigen' => 98,
        'gula_darah' => 110,
        'skala_nyeri' => 3,
    ];
}

test('alur lengkap: cari pasien, buat kunjungan, input TTV, terbit nomor antrean', function () {
    $pasien = Pasien::factory()->create(['nik' => '3201234567890001', 'nama_lengkap' => 'Siti Aminah']);
    $poli = Poli::factory()->create(['kode' => 'INT', 'nama' => 'Poli Penyakit Dalam', 'aktif' => true]);
    $dokter = Dokter::factory()->create(['poli_id' => $poli->id, 'nama' => 'dr. Ayu']);

    $user = penggunaDenganIzin(['dasbor', 'pendaftaran.kunjungan', 'pendaftaran.ttv']);

    $this->actingAs($user)
        ->get(route('kunjungan.create', ['nik' => '3201234567890001']))
        ->assertOk()
        ->assertSee('Siti Aminah')
        ->assertSee('Poli Penyakit Dalam')
        ->assertSee('dr. Ayu');

    $this->actingAs($user)
        ->post(route('kunjungan.store'), [
            'pasien_id' => $pasien->id,
            'poli_id' => $poli->id,
            'dokter_id' => $dokter->id,
        ])
        ->assertRedirect();

    $kunjungan = Kunjungan::where('pasien_id', $pasien->id)->firstOrFail();
    $pemeriksaan = Pemeriksaan::where('kunjungan_id', $kunjungan->id)->firstOrFail();

    expect($pemeriksaan->poli_id)->toBe($poli->id)
        ->and($pemeriksaan->dokter_id)->toBe($dokter->id);

    $this->actingAs($user)
        ->get(route('ttv.create', $kunjungan))
        ->assertOk()
        ->assertSee('dr. Ayu');

    $this->actingAs($user)
        ->post(route('ttv.store', $kunjungan), dataTtvLengkap2())
        ->assertRedirect(route('kunjungan.cetak', $kunjungan));

    $antrean = Antrean::where('kunjungan_id', $kunjungan->id)->firstOrFail();
    expect($antrean->nomor_antrean)->toMatch('/^INT-\d{3}$/');

    $this->actingAs($user)
        ->get(route('kunjungan.cetak', $kunjungan))
        ->assertOk()
        ->assertSee($antrean->nomor_antrean);
});

test('dokter dari poli lain ditolak saat pendaftaran', function () {
    $pasien = Pasien::factory()->create(['nik' => '3201234567890004']);
    $poli = Poli::factory()->create(['kode' => 'INT', 'nama' => 'Poli Penyakit Dalam', 'aktif' => true]);
    $poliLain = Poli::factory()->create(['kode' => 'GIG', 'nama' => 'Poli Gigi', 'aktif' => true]);
    $dokter = Dokter::factory()->create(['poli_id' => $poliLain->id]);
    $user = penggunaDenganIzin(['dasbor', 'pendaftaran.kunjungan', 'pendaftaran.ttv']);

    $this->actingAs($user)
        ->post(route('kunjungan.store'), [
            'pasien_id' => $pasien->id,
            'poli_id' => $poli->id,
            'dokter_id' => $dokter->id,
        ])
        ->assertSessionHasErrors('dokter_id');

    expect(Kunjungan::count())->toBe(0)
        ->and(Pemeriksaan::count())->toBe(0);
});

test('TTV tidak lengkap ditolak', function () {
    $pasien = Pasien::factory()->create(['nik' => '3201234567890002']);
    $poli = Poli::factory()->create(['kode' => 'INT', 'nama' => 'Poli Penyakit Dalam', 'aktif' => true]);
    $dokter = Dokter::factory()->create(['poli_id' => $poli->id]);
    $user = penggunaDenganIzin(['dasbor', 'pendaftaran.kunjungan', 'pendaftaran.ttv']);

    $kunjungan = app(KunjunganService::class)->buatKunjunganPoli($pasien, $poli, $dokter, $user);

    $this->actingAs($user)
        ->post(route('ttv.store', $kunjungan), [])
        ->assertSessionHasErrors();
});

test('resepsionis tanpa hak TTV mendapat 403 pada halaman input TTV', function () {
    $pasien = Pasien::factory()->create(['nik' => '3201234567890003']);
    $poli = Poli::factory()->create(['kode' => 'INT', 'nama' => 'Poli Penyakit Dalam', 'aktif' => true]);
    $dokter = Dokter::factory()->create(['poli_id' => $poli->id]);
    $user = penggunaDenganIzin(['dasbor', 'pendaftaran.kunjungan']);

    $kunjungan = app(KunjunganService::class)->buatKunjunganPoli($pasien, $poli, $dokter, $user);

    $this->actingAs($user)
        ->get(route('ttv.create', $kunjungan))
        ->assertForbidden();
});

test('pasien tidak ditemukan menampilkan tautan tambah pasien', function () {
    $user = penggunaDenganIzin(['dasbor', 'pendaftaran.kunjungan']);

    $this->actingAs($user)
        ->get(route('kunjungan.create', ['nik' => '9999999999999999']))
        ->assertOk()
        ->assertSee('Tambah pasien baru');
});
