<?php

use App\Models\Master\Dokter;
use App\Models\Master\Nakes;
use App\Models\User;
use Database\Seeders\PenggunaProduksiSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

function setEnvProduksi(array $vars): void
{
    foreach ($vars as $kunci => $nilai) {
        $_ENV[$kunci] = $nilai;
        $_SERVER[$kunci] = $nilai;
        putenv("{$kunci}={$nilai}");
    }
}

function hapusEnvProduksi(array $kunciDaftar): void
{
    foreach ($kunciDaftar as $kunci) {
        unset($_ENV[$kunci], $_SERVER[$kunci]);
        putenv($kunci);
    }
}

test('seeder produksi membuat akun dokter dan staf dengan kata sandi default', function () {
    hapusEnvProduksi(['PENGGUNA_PRODUKSI_PASSWORD']);

    $this->seed(PenggunaProduksiSeeder::class);

    $akun = [
        'dokter.ghofir' => 'dokter',
        'neni' => 'perawat', 'eva' => 'perawat', 'dian' => 'perawat', 'lilip' => 'perawat',
        'ayu' => 'petugas_lab', 'dwi' => 'petugas_lab', 'mia' => 'petugas_lab', 'laila' => 'petugas_lab',
        'yuyun' => 'apoteker', 'ira' => 'apoteker', 'eka' => 'apoteker', 'titus' => 'apoteker', 'anis' => 'apoteker',
    ];

    foreach ($akun as $username => $peran) {
        $user = User::where('username', $username)->first();

        expect($user)->not->toBeNull()
            ->and($user->peran->nama)->toBe($peran)
            ->and(Hash::check('password', $user->password))->toBeTrue();
    }

    $dokter = User::where('username', 'dokter.ghofir')->first()->dokter;
    expect($dokter->nama)->toBe('dr. Abdul Ghofir, Sp. PD., M. MR')
        ->and($dokter->ihs_practitioner_id)->toBe('10018679438')
        ->and(Nakes::where('pengguna_id', User::where('username', 'ayu')->first()->id)->first()->jenis)
        ->toBe('petugas_lab');
});

test('kata sandi per akun menimpa kata sandi bersama', function () {
    setEnvProduksi([
        'PENGGUNA_PRODUKSI_PASSWORD' => 'sandi-bersama-kuat-123',
        'PENGGUNA_AYU_PASSWORD' => 'sandi-khusus-ayu-456',
    ]);

    try {
        $this->seed(PenggunaProduksiSeeder::class);

        $ayu = User::where('username', 'ayu')->first();
        $yuyun = User::where('username', 'yuyun')->first();

        expect(Hash::check('sandi-khusus-ayu-456', $ayu->password))->toBeTrue()
            ->and(Hash::check('sandi-bersama-kuat-123', $yuyun->password))->toBeTrue();
    } finally {
        hapusEnvProduksi(['PENGGUNA_PRODUKSI_PASSWORD', 'PENGGUNA_AYU_PASSWORD']);
    }
});

test('kata sandi bersama env dipakai bila diisi', function () {
    setEnvProduksi(['PENGGUNA_PRODUKSI_PASSWORD' => 'sandi-bersama-kuat-123']);

    try {
        $this->seed(PenggunaProduksiSeeder::class);

        $yuyun = User::where('username', 'yuyun')->first();
        expect(Hash::check('sandi-bersama-kuat-123', $yuyun->password))->toBeTrue();
    } finally {
        hapusEnvProduksi(['PENGGUNA_PRODUKSI_PASSWORD']);
    }
});

test('seeder produksi idempoten', function () {
    setEnvProduksi(['PENGGUNA_PRODUKSI_PASSWORD' => 'sandi-bersama-kuat-123']);

    try {
        $this->seed(PenggunaProduksiSeeder::class);
        $this->seed(PenggunaProduksiSeeder::class);

        expect(User::count())->toBe(14)
            ->and(Dokter::count())->toBe(1)
            ->and(Nakes::count())->toBe(13);
    } finally {
        hapusEnvProduksi(['PENGGUNA_PRODUKSI_PASSWORD']);
    }
});
