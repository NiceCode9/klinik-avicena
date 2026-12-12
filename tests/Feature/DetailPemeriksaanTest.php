<?php

use App\Models\Erm\Diagnosis;
use App\Models\Erm\Pemeriksaan;
use App\Models\Master\Dokter;
use App\Models\Master\Icd10;
use App\Models\Master\Pasien;
use App\Models\Master\Poli;
use App\Models\Registrasi\Kunjungan;
use App\Services\Erm\PemeriksaanService;
use App\Services\Registrasi\KunjunganService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    buatMenu('dasbor', 'dashboard', 'Dasbor');
    buatMenu('erm.pemeriksaan', 'pemeriksaan.index', 'Pemeriksaan (SOAP)');
});

function setupDetailPasien(): array
{
    $poli = Poli::factory()->create(['kode' => 'INT', 'nama' => 'Poli Penyakit Dalam', 'aktif' => true]);
    $dokter = Dokter::factory()->create(['poli_id' => $poli->id]);
    $pasien = Pasien::factory()->create([
        'nama_lengkap' => 'Budi Santoso',
        'tanggal_lahir' => '2000-01-15',
        'jenis_kelamin' => 'L',
        'no_rekam_medis' => 'RM-0001',
    ]);

    $saatIni = Kunjungan::factory()->create([
        'pasien_id' => $pasien->id,
        'no_kunjungan' => 'REG-SAAT-INI',
        'tanggal_kunjungan' => '2026-12-12',
        'status' => 'diperiksa',
    ]);
    $baru = Kunjungan::factory()->create([
        'pasien_id' => $pasien->id,
        'no_kunjungan' => 'REG-BARU',
        'tanggal_kunjungan' => '2026-12-20',
        'status' => 'selesai',
    ]);
    $lama = Kunjungan::factory()->create([
        'pasien_id' => $pasien->id,
        'no_kunjungan' => 'REG-LAMA',
        'tanggal_kunjungan' => '2026-11-01',
        'status' => 'selesai',
    ]);
    $kosong = Kunjungan::factory()->create([
        'pasien_id' => $pasien->id,
        'no_kunjungan' => 'REG-KOSONG',
        'tanggal_kunjungan' => '2026-10-01',
        'status' => 'selesai',
    ]);

    $pemeriksaanLama = Pemeriksaan::factory()->create([
        'kunjungan_id' => $lama->id,
        'poli_id' => $poli->id,
        'dokter_id' => $dokter->id,
    ]);
    $primer = Icd10::create(['kode' => 'J00', 'nama_diagnosis' => 'Nasofaringitis akut']);
    $sekunder = Icd10::create(['kode' => 'I10', 'nama_diagnosis' => 'Hipertensi esensial']);
    Diagnosis::create(['pemeriksaan_id' => $pemeriksaanLama->id, 'icd10_id' => $primer->id, 'jenis' => 'primer']);
    Diagnosis::create(['pemeriksaan_id' => $pemeriksaanLama->id, 'icd10_id' => $sekunder->id, 'jenis' => 'sekunder']);

    return [$pasien, $saatIni, $lama, $kosong, $pemeriksaanLama, $baru];
}

test('halaman detail menampilkan identitas pasien dan usia saat kunjungan', function () {
    [$pasien, $saatIni] = setupDetailPasien();
    $user = penggunaHanyaLihat('erm.pemeriksaan');

    $response = $this->actingAs($user)->get(route('pemeriksaan.detail', $saatIni))
        ->assertOk()
        ->assertSee('IDENTITAS PASIEN')
        ->assertSee('Budi Santoso')
        ->assertSee('15-01-2000')
        ->assertSee('26 tahun')
        ->assertSee('RM-0001')
        ->assertSee('REG-SAAT-INI')
        ->assertSee('data-icon="laki-laki"', false);

    // No. registrasi hanya tampil di tabel riwayat, bukan di card identitas.
    expect(substr_count($response->getContent(), 'REG-SAAT-INI'))->toBe(1);
});

test('riwayat menampilkan kunjungan saat ini paling atas dan hanya diagnosa primer', function () {
    [$pasien, $saatIni] = setupDetailPasien();
    $user = penggunaDenganIzin(['dasbor', 'erm.pemeriksaan']);

    $this->actingAs($user)->get(route('pemeriksaan.detail', $saatIni))
        ->assertOk()
        ->assertSeeInOrder(['Saat ini', 'REG-BARU', 'REG-LAMA', 'REG-KOSONG'])
        ->assertSee('J00 - Nasofaringitis akut')
        ->assertDontSee('Hipertensi esensial');
});

test('baris dengan pemeriksaan menautkan ke form SOAP, baris tanpa pemeriksaan tidak', function () {
    [$pasien, $saatIni, $lama, $kosong, $pemeriksaanLama] = setupDetailPasien();
    $user = penggunaDenganIzin(['dasbor', 'erm.pemeriksaan']);

    $response = $this->actingAs($user)->get(route('pemeriksaan.detail', $saatIni))
        ->assertOk()
        ->assertSee(route('pemeriksaan.edit', $pemeriksaanLama))
        ->assertSee('target="_blank" rel="noopener"', false);

    // assertDontSee meng-escape HTML, jadi periksa konten mentah untuk pola tautan.
    expect($response->getContent())->not->toContain('>REG-KOSONG</a>');
});

test('pengguna tanpa izin lihat ditolak membuka halaman detail', function () {
    [$pasien, $saatIni] = setupDetailPasien();
    $user = penggunaDenganIzin(['dasbor']);

    $this->actingAs($user)->get(route('pemeriksaan.detail', $saatIni))
        ->assertForbidden();
});

test('kunjungan dengan diagnosa sekunder saja tidak menampilkan diagnosa utama', function () {
    [$pasien, $saatIni] = setupDetailPasien();
    $poli = Poli::where('kode', 'INT')->firstOrFail();
    $dokter = Dokter::firstOrFail();
    $kunjunganSekunder = Kunjungan::factory()->create([
        'pasien_id' => $pasien->id,
        'no_kunjungan' => 'REG-SEKUNDER',
        'tanggal_kunjungan' => '2026-09-01',
        'status' => 'selesai',
    ]);
    $pemeriksaanSekunder = Pemeriksaan::factory()->create([
        'kunjungan_id' => $kunjunganSekunder->id,
        'poli_id' => $poli->id,
        'dokter_id' => $dokter->id,
    ]);
    $icd10 = Icd10::create(['kode' => 'A01', 'nama_diagnosis' => 'Demam tifoid']);
    Diagnosis::create(['pemeriksaan_id' => $pemeriksaanSekunder->id, 'icd10_id' => $icd10->id, 'jenis' => 'sekunder']);

    $user = penggunaDenganIzin(['dasbor', 'erm.pemeriksaan']);

    $this->actingAs($user)->get(route('pemeriksaan.detail', $saatIni))
        ->assertOk()
        ->assertSee('REG-SEKUNDER')
        ->assertDontSee('Demam tifoid');
});

function setupKunjunganUntukDetail(): array
{
    $poli = Poli::factory()->create(['kode' => 'INT', 'nama' => 'Poli Penyakit Dalam', 'aktif' => true]);
    $pasien = Pasien::factory()->create();
    $dokter = Dokter::factory()->create(['poli_id' => $poli->id]);
    $user = penggunaDenganIzin(['dasbor', 'erm.pemeriksaan'], ['dokter_id' => $dokter->id]);
    $kunjungan = app(KunjunganService::class)->buatKunjunganPoli($pasien, $poli, $dokter, $user);
    app(KunjunganService::class)->simpanTtv($kunjungan, [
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
    ], $user);

    return [$kunjungan, $dokter, $user];
}

test('mulai mengalihkan ke halaman detail kunjungan bukan form SOAP', function () {
    [$kunjungan, $dokter, $user] = setupKunjunganUntukDetail();

    $this->actingAs($user)->post(route('pemeriksaan.mulai', $kunjungan))
        ->assertRedirect(route('pemeriksaan.detail', $kunjungan));
});

test('daftar antrean menautkan Lanjut ke halaman detail setelah dimulai', function () {
    [$kunjungan, $dokter, $user] = setupKunjunganUntukDetail();
    $antrean = $kunjungan->antrean()->latest('id')->firstOrFail();
    app(PemeriksaanService::class)->mulai($antrean, $dokter, $user);

    $this->actingAs($user)->get(route('pemeriksaan.index'))
        ->assertOk()
        ->assertSee(route('pemeriksaan.detail', $kunjungan));
});

test('bayi menampilkan usia dalam bulan', function () {
    $pasien = Pasien::factory()->create([
        'nama_lengkap' => 'Bayi Baru',
        'tanggal_lahir' => '2026-01-12',
    ]);
    $saatIni = Kunjungan::factory()->create([
        'pasien_id' => $pasien->id,
        'no_kunjungan' => 'REG-BAYI',
        'tanggal_kunjungan' => '2026-12-12',
        'status' => 'diperiksa',
    ]);
    $user = penggunaHanyaLihat('erm.pemeriksaan');

    $this->actingAs($user)->get(route('pemeriksaan.detail', $saatIni))
        ->assertOk()
        ->assertSee('11 bulan');
});
