<?php

use App\Models\Master\Dokter;
use App\Models\Master\Pasien;
use App\Models\Master\Poli;
use App\Models\Master\Radiologi as MasterRadiologi;
use App\Models\Rad\Permintaan;
use App\Models\Registrasi\Antrean;
use App\Models\Registrasi\Kunjungan;
use App\Models\User;
use App\Services\NikHasher;
use App\Services\Rad\RadiologiMandiriService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
});

test('daftarkan mandiri membuat kunjungan radiologi_mandiri, antrean RAD, permintaan, dan snapshot tarif', function () {
    $poliRad = Poli::factory()->create(['kode' => 'RAD', 'nama' => 'Radiologi', 'aktif' => true]);
    $pasien = Pasien::factory()->create();
    $dokter = Dokter::factory()->create(['poli_id' => $poliRad->id, 'aktif' => true]);
    $user = User::factory()->create();
    $rad = MasterRadiologi::create(['kode' => 'RAD01', 'nama' => 'Thorax PA', 'harga_umum' => 85000, 'aktif' => true]);

    $permintaan = app(RadiologiMandiriService::class)->daftarkan($user, [
        'pasien_id' => $pasien->id,
        'dokter_id' => $dokter->id,
        'radiologi_ids' => [$rad->id],
    ]);

    expect($permintaan->sumber)->toBe('mandiri')
        ->and($permintaan->rujukan_radiologi_id)->toBeNull()
        ->and($permintaan->dokter_id)->toBe($dokter->id)
        ->and($permintaan->permintaanDetail()->count())->toBe(1)
        ->and((float) $permintaan->permintaanDetail()->first()->tarif)->toBe(85000.0);

    $antreanRad = Antrean::where('kunjungan_id', $permintaan->kunjungan_id)
        ->whereHas('poli', fn ($q) => $q->where('kode', 'RAD'))->first();
    expect($antreanRad)->not->toBeNull()
        ->and($antreanRad->nomor_antrean)->toMatch('/^RAD-\d{3}$/');

    $permintaan->kunjungan->refresh();
    expect($permintaan->kunjungan->jenis_kunjungan)->toBe('radiologi_mandiri')
        ->and($permintaan->kunjungan->status)->toBe('radiologi');
});

test('daftarkan tanpa dokter ditolak', function () {
    $pasien = Pasien::factory()->create();
    $user = User::factory()->create();
    $rad = MasterRadiologi::create(['kode' => 'RAD01', 'nama' => 'Thorax PA', 'harga_umum' => 85000, 'aktif' => true]);

    expect(fn () => app(RadiologiMandiriService::class)->daftarkan($user, [
        'pasien_id' => $pasien->id,
        'radiologi_ids' => [$rad->id],
    ]))->toThrow(InvalidArgumentException::class);
});

test('radiologi nonaktif ditolak tanpa kunjungan atau antrean yatim', function () {
    $poliRad = Poli::factory()->create(['kode' => 'RAD', 'nama' => 'Radiologi', 'aktif' => true]);
    $pasien = Pasien::factory()->create();
    $dokter = Dokter::factory()->create(['poli_id' => $poliRad->id, 'aktif' => true]);
    $user = User::factory()->create();
    $radNonaktif = MasterRadiologi::create(['kode' => 'RAD99', 'nama' => 'Nonaktif', 'harga_umum' => 10000, 'aktif' => false]);

    expect(fn () => app(RadiologiMandiriService::class)->daftarkan($user, [
        'pasien_id' => $pasien->id,
        'dokter_id' => $dokter->id,
        'radiologi_ids' => [$radNonaktif->id],
    ]))->toThrow(InvalidArgumentException::class);

    expect(Kunjungan::where('jenis_kunjungan', 'radiologi_mandiri')->count())->toBe(0)
        ->and(Antrean::count())->toBe(0)
        ->and(Permintaan::count())->toBe(0);
});

test('pendaftaran pasien baru terpakai (cari NIK)', function () {
    $poliRad = Poli::factory()->create(['kode' => 'RAD', 'nama' => 'Radiologi', 'aktif' => true]);
    $dokter = Dokter::factory()->create(['poli_id' => $poliRad->id, 'aktif' => true]);
    $user = User::factory()->create();
    $rad = MasterRadiologi::create(['kode' => 'RAD01', 'nama' => 'Thorax PA', 'harga_umum' => 85000, 'aktif' => true]);

    $nik = '1234567890123456';
    $permintaan = app(RadiologiMandiriService::class)->daftarkan($user, [
        'nik' => $nik,
        'nama_lengkap' => 'Budi',
        'tanggal_lahir' => '1990-01-01',
        'jenis_kelamin' => 'L',
        'dokter_id' => $dokter->id,
        'radiologi_ids' => [$rad->id],
    ]);

    expect(Pasien::where('nik_hash', NikHasher::hash($nik))->exists())->toBeTrue();

    $permintaan2 = app(RadiologiMandiriService::class)->daftarkan($user, [
        'nik' => $nik,
        'dokter_id' => $dokter->id,
        'radiologi_ids' => [$rad->id],
    ]);
    expect($permintaan2->kunjungan->pasien_id)->toBe($permintaan->kunjungan->pasien_id);
});
