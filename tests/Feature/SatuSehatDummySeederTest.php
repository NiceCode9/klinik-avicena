<?php

use App\Models\Master\Dokter;
use App\Models\Master\Nakes;
use App\Models\Master\Pasien;
use App\Services\NikHasher;
use Database\Seeders\SatuSehatDummySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('seeder memuat pasien dan practitioner dummy resmi', function () {
    $this->seed(SatuSehatDummySeeder::class);

    expect(Pasien::count())->toBe(10)
        ->and(Dokter::count())->toBe(8)
        ->and(Nakes::count())->toBe(2);

    $pasien = Pasien::where('no_rekam_medis', 'RM-DUMMY-001')->first();
    $dokter = Dokter::where('ihs_practitioner_id', '10006926841')->first();
    $apoteker = Nakes::where('ihs_practitioner_id', '10001915884')->first();
    $perawat = Nakes::where('ihs_practitioner_id', '10014058550')->first();

    expect($pasien)->not->toBeNull()
        ->and($pasien->nik)->toBe('9271060312000001')
        ->and($pasien->nik_hash)->toBe(NikHasher::hash('9271060312000001'))
        ->and($pasien->ihs_number)->toBe('P02478375538')
        ->and($pasien->jenis_kelamin)->toBe('L')
        ->and($dokter)->not->toBeNull()
        ->and($dokter->nama)->toBe('dr. Yoga Yandika, Sp.A')
        ->and($dokter->nik)->toBe('3322071302900002')
        ->and($apoteker->jenis)->toBe('apoteker')
        ->and($apoteker->nik)->toBe('3578083008700010')
        ->and($perawat->jenis)->toBe('perawat');
});

test('seeder dapat dijalankan berulang tanpa menggandakan data', function () {
    $this->seed(SatuSehatDummySeeder::class);
    $this->seed(SatuSehatDummySeeder::class);

    expect(Pasien::count())->toBe(10)
        ->and(Dokter::count())->toBe(8)
        ->and(Nakes::count())->toBe(2);
});
