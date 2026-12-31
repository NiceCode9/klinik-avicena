<?php

use App\Models\Master\Dokter;
use App\Models\Master\Nakes;
use App\Models\Master\Pasien;
use App\Services\NikHasher;
use Database\Seeders\SatuSehatDummySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;

uses(RefreshDatabase::class);

test('seeder hanya memuat pasien dummy resmi tanpa practitioner', function () {
    $this->seed(SatuSehatDummySeeder::class);

    expect(Pasien::count())->toBe(10)
        ->and(Dokter::count())->toBe(0)
        ->and(Nakes::count())->toBe(0);

    $pasien = Pasien::where('no_rekam_medis', 'RM-DUMMY-001')->first();

    expect($pasien)->not->toBeNull()
        ->and($pasien->nik)->toBe('9271060312000001')
        ->and($pasien->nik_hash)->toBe(NikHasher::hash('9271060312000001'))
        ->and($pasien->ihs_number)->toBe('P02478375538')
        ->and($pasien->jenis_kelamin)->toBe('L');
});

test('seeder tetap berjalan di environment production untuk testing klinik', function () {
    app()->instance('env', 'production');

    Artisan::call('db:seed', [
        '--class' => SatuSehatDummySeeder::class,
        '--force' => true,
    ]);

    expect(Pasien::count())->toBe(10);
});

test('seeder dapat dijalankan berulang tanpa menggandakan data', function () {
    $this->seed(SatuSehatDummySeeder::class);
    $this->seed(SatuSehatDummySeeder::class);

    expect(Pasien::count())->toBe(10)
        ->and(Dokter::count())->toBe(0)
        ->and(Nakes::count())->toBe(0);
});
