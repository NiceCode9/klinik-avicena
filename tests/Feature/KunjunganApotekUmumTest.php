<?php

use App\Models\Master\Pasien;
use App\Models\Registrasi\KunjunganRiwayatStatus;
use App\Models\Sys\LogAktivitas;
use App\Models\User;
use App\Services\Registrasi\KunjunganService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('buatKunjunganApotekUmum membuat kunjungan jenis apotek_umum', function () {
    $pasien = Pasien::factory()->create();
    $user = User::factory()->create();

    $kunjungan = app(KunjunganService::class)->buatKunjunganApotekUmum($pasien, $user);

    expect($kunjungan->jenis_kunjungan)->toBe('apotek_umum')
        ->and($kunjungan->status)->toBe('terdaftar')
        ->and($kunjungan->pasien_id)->toBe($pasien->id)
        ->and($kunjungan->no_kunjungan)->toMatch('/^KJ-\d{8}-\d{4}$/')
        ->and(KunjunganRiwayatStatus::where('kunjungan_id', $kunjungan->id)->where('status', 'terdaftar')->exists())->toBeTrue()
        ->and(LogAktivitas::where('nama_tabel', 'reg_kunjungan')->where('data_id', $kunjungan->id)->exists())->toBeTrue();
});

test('buatKunjunganLabMandiri tetap berjenis lab_mandiri', function () {
    $pasien = Pasien::factory()->create();
    $user = User::factory()->create();

    $kunjungan = app(KunjunganService::class)->buatKunjunganLabMandiri($pasien, $user);

    expect($kunjungan->jenis_kunjungan)->toBe('lab_mandiri');
});
