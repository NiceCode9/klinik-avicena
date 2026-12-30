<?php

use App\Models\Lab\Permintaan;
use App\Models\Master\Dokter;
use App\Models\Master\Pasien;
use App\Models\Master\PemeriksaanLab;
use App\Models\Master\Poli;
use App\Models\Master\Radiologi as MasterRadiologi;
use App\Models\Registrasi\Antrean;
use App\Models\Registrasi\Kunjungan;
use App\Models\User;
use App\Services\Registrasi\PenunjangMandiriService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
});

function siapkanPenunjangMandiri(): array
{
    $poliLab = Poli::factory()->create(['kode' => 'LAB', 'nama' => 'Poli Lab', 'aktif' => true]);
    $poliRad = Poli::factory()->create(['kode' => 'RAD', 'nama' => 'Radiologi', 'aktif' => true]);
    $dokterLab = Dokter::factory()->create(['poli_id' => $poliLab->id, 'aktif' => true]);
    $dokterRad = Dokter::factory()->create(['poli_id' => $poliRad->id, 'aktif' => true]);
    $lab = PemeriksaanLab::create(['kode' => 'LAB01', 'nama' => 'Gula Darah', 'tarif' => 15000, 'aktif' => true]);
    $rad = MasterRadiologi::create(['kode' => 'RAD01', 'nama' => 'Thorax PA', 'harga_umum' => 85000, 'aktif' => true]);

    return [$dokterLab, $dokterRad, $lab, $rad];
}

test('kedua modalitas dalam satu kunjungan penunjang_mandiri dengan dua antrean', function () {
    [$dokterLab, $dokterRad, $lab, $rad] = siapkanPenunjangMandiri();
    $pasien = Pasien::factory()->create();
    $user = User::factory()->create();

    $kunjungan = app(PenunjangMandiriService::class)->daftarkan($user, [
        'pasien_id' => $pasien->id,
        'dokter_lab_id' => $dokterLab->id,
        'dokter_radiologi_id' => $dokterRad->id,
        'pemeriksaan_lab_ids' => [$lab->id],
        'radiologi_ids' => [$rad->id],
    ]);

    expect($kunjungan->jenis_kunjungan)->toBe('penunjang_mandiri')
        ->and($kunjungan->status)->toBe('radiologi')
        ->and($kunjungan->permintaan()->count())->toBe(1)
        ->and($kunjungan->permintaanRadiologi()->count())->toBe(1)
        ->and($kunjungan->permintaan()->first()->dokter_id)->toBe($dokterLab->id)
        ->and($kunjungan->permintaanRadiologi()->first()->dokter_id)->toBe($dokterRad->id)
        ->and(Antrean::where('kunjungan_id', $kunjungan->id)->count())->toBe(2);
});

test('hanya lab menghasilkan status lab dan tanpa permintaan radiologi', function () {
    [$dokterLab, , $lab] = siapkanPenunjangMandiri();
    $pasien = Pasien::factory()->create();
    $user = User::factory()->create();

    $kunjungan = app(PenunjangMandiriService::class)->daftarkan($user, [
        'pasien_id' => $pasien->id,
        'dokter_lab_id' => $dokterLab->id,
        'pemeriksaan_lab_ids' => [$lab->id],
    ]);

    expect($kunjungan->status)->toBe('lab')
        ->and($kunjungan->permintaanRadiologi()->count())->toBe(0);
});

test('hanya radiologi menghasilkan status radiologi dan tanpa permintaan lab', function () {
    [, $dokterRad, , $rad] = siapkanPenunjangMandiri();
    $pasien = Pasien::factory()->create();
    $user = User::factory()->create();

    $kunjungan = app(PenunjangMandiriService::class)->daftarkan($user, [
        'pasien_id' => $pasien->id,
        'dokter_radiologi_id' => $dokterRad->id,
        'radiologi_ids' => [$rad->id],
    ]);

    expect($kunjungan->status)->toBe('radiologi')
        ->and($kunjungan->permintaan()->count())->toBe(0);
});

test('kedua modalitas kosong ditolak tanpa kunjungan', function () {
    siapkanPenunjangMandiri();
    $pasien = Pasien::factory()->create();
    $user = User::factory()->create();

    expect(fn () => app(PenunjangMandiriService::class)->daftarkan($user, [
        'pasien_id' => $pasien->id,
    ]))->toThrow(InvalidArgumentException::class)
        ->and(Kunjungan::where('jenis_kunjungan', 'penunjang_mandiri')->count())->toBe(0);
});

test('dokter radiologi hilang saat radiologi dipilih ditolak tanpa kunjungan', function () {
    [$dokterLab, , $lab, $rad] = siapkanPenunjangMandiri();
    $pasien = Pasien::factory()->create();
    $user = User::factory()->create();

    expect(fn () => app(PenunjangMandiriService::class)->daftarkan($user, [
        'pasien_id' => $pasien->id,
        'dokter_lab_id' => $dokterLab->id,
        'pemeriksaan_lab_ids' => [$lab->id],
        'radiologi_ids' => [$rad->id],
    ]))->toThrow(InvalidArgumentException::class)
        ->and(Kunjungan::where('jenis_kunjungan', 'penunjang_mandiri')->count())->toBe(0);
});

test('radiologi nonaktif dalam gabungan membatalkan lab juga (atomik)', function () {
    [$dokterLab, $dokterRad, $lab] = siapkanPenunjangMandiri();
    $pasien = Pasien::factory()->create();
    $user = User::factory()->create();
    $radNonaktif = MasterRadiologi::create(['kode' => 'RAD99', 'nama' => 'Nonaktif', 'harga_umum' => 10000, 'aktif' => false]);

    expect(fn () => app(PenunjangMandiriService::class)->daftarkan($user, [
        'pasien_id' => $pasien->id,
        'dokter_lab_id' => $dokterLab->id,
        'dokter_radiologi_id' => $dokterRad->id,
        'pemeriksaan_lab_ids' => [$lab->id],
        'radiologi_ids' => [$radNonaktif->id],
    ]))->toThrow(InvalidArgumentException::class);

    expect(Kunjungan::where('jenis_kunjungan', 'penunjang_mandiri')->count())->toBe(0)
        ->and(Permintaan::count())->toBe(0);
});

test('pasien baru via NIK terdaftar sekali untuk kedua permintaan', function () {
    [$dokterLab, $dokterRad, $lab, $rad] = siapkanPenunjangMandiri();
    $user = User::factory()->create();
    $nik = '3201234567890007';

    $kunjungan = app(PenunjangMandiriService::class)->daftarkan($user, [
        'nik' => $nik,
        'nama_lengkap' => 'Budi',
        'tanggal_lahir' => '1990-01-01',
        'jenis_kelamin' => 'L',
        'dokter_lab_id' => $dokterLab->id,
        'dokter_radiologi_id' => $dokterRad->id,
        'pemeriksaan_lab_ids' => [$lab->id],
        'radiologi_ids' => [$rad->id],
    ]);

    expect(Pasien::count())->toBe(1)
        ->and($kunjungan->permintaan()->count())->toBe(1)
        ->and($kunjungan->permintaanRadiologi()->count())->toBe(1);
});
