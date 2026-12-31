<?php

use App\Models\Master\Dokter;
use App\Models\Master\Nakes;
use App\Models\User;
use App\Services\IzinService;
use Database\Seeders\PenggunaUjiSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

test('seeder membuat akun untuk setiap peran', function () {
    $this->seed(PenggunaUjiSeeder::class);

    $akun = [
        'admin.uji' => 'admin',
        'resepsionis.uji' => 'resepsionis',
        'perawat.uji' => 'perawat',
        'dokter.ghofir' => 'dokter',
        'petugas_lab.uji' => 'petugas_lab',
        'apoteker.uji' => 'apoteker',
        'kasir.uji' => 'kasir',
    ];

    foreach ($akun as $username => $peran) {
        $user = User::where('username', $username)->first();

        expect($user)->not->toBeNull()
            ->and($user->peran->nama)->toBe($peran)
            ->and($user->aktif)->toBeTrue()
            ->and(Hash::check('password', $user->password))->toBeTrue();
    }

    $dokter = User::where('username', 'dokter.ghofir')->first();
    expect($dokter->dokter_id)->not->toBeNull()
        ->and(Dokter::find($dokter->dokter_id))->not->toBeNull();

    $dokterAsli = Dokter::find($dokter->dokter_id);
    expect($dokterAsli->nama)->toBe('dr. Abdul Ghofir, Sp. PD., M. MR')
        ->and($dokterAsli->spesialisasi)->toBe('Penyakit Dalam')
        ->and($dokterAsli->ihs_practitioner_id)->toBe('10018679438')
        ->and($dokterAsli->poli->kode)->toBe('INT');

    foreach (['perawat.uji' => 'perawat', 'petugas_lab.uji' => 'petugas_lab', 'apoteker.uji' => 'apoteker'] as $username => $jenis) {
        $user = User::where('username', $username)->first();

        expect($user->nakes)->not->toBeNull()
            ->and($user->nakes->jenis)->toBe($jenis)
            ->and($user->nakes->pengguna_id)->toBe($user->id);
    }

    $kasir = User::where('username', 'kasir.uji')->first();
    expect(IzinService::boleh($kasir, 'dasbor'))->toBeTrue()
        ->and(IzinService::boleh($kasir, 'apotek.kasir', 'tambah'))->toBeTrue()
        ->and(IzinService::boleh($kasir, 'lab.kasir', 'tambah'))->toBeTrue();
});

test('seeder akun uji idempoten', function () {
    $this->seed(PenggunaUjiSeeder::class);
    $this->seed(PenggunaUjiSeeder::class);

    expect(User::count())->toBe(7)
        ->and(Dokter::count())->toBe(1)
        ->and(Nakes::count())->toBe(3);
});
