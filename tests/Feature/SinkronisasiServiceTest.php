<?php

use App\Models\Master\Pasien;
use App\Models\SatuSehat\Sinkronisasi;
use App\Services\SatuSehat\SinkronisasiService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('membuat baris sinkronisasi dari model referensi', function () {
    $pasien = Pasien::factory()->create();

    $baris = app(SinkronisasiService::class)->buat('Encounter', 'post', $pasien, 'arrived');

    expect($baris->jenis_resource)->toBe('Encounter')
        ->and($baris->aksi)->toBe('POST')
        ->and($baris->referensi_tabel)->toBe('mtr_pasien')
        ->and($baris->referensi_id)->toBe($pasien->id)
        ->and($baris->sub_kunci)->toBe('arrived')
        ->and($baris->status)->toBe('menunggu');
});

test('panggilan ganda mengembalikan baris yang sama', function () {
    $pasien = Pasien::factory()->create();
    $layanan = app(SinkronisasiService::class);

    $satu = $layanan->buat('Encounter', 'POST', $pasien, 'arrived');
    $dua = $layanan->buat('Encounter', 'POST', $pasien, 'arrived');

    expect($dua->id)->toBe($satu->id)
        ->and(Sinkronisasi::count())->toBe(1);
});

test('sub kunci berbeda membuat baris terpisah', function () {
    $pasien = Pasien::factory()->create();
    $layanan = app(SinkronisasiService::class);

    $layanan->buat('Observation', 'POST', $pasien, 'tekanan_darah');
    $layanan->buat('Observation', 'POST', $pasien, 'suhu');

    expect(Sinkronisasi::count())->toBe(2);
});

test('semua induk dicatat tanpa duplikat', function () {
    $pasien = Pasien::factory()->create();
    $layanan = app(SinkronisasiService::class);

    $encounter = $layanan->buat('Encounter', 'POST', $pasien, 'arrived');
    $condition = $layanan->buat('Condition', 'POST', $pasien, 'diag-1');

    $composition = $layanan->buat('Composition', 'POST', $pasien, '', [$encounter, $condition]);
    $layanan->buat('Composition', 'POST', $pasien, '', [$encounter]);

    expect($composition->bergantungPada()->get()->pluck('id')->sort()->values()->all())
        ->toBe([$encounter->id, $condition->id])
        ->and($composition->bergantungPada()->count())->toBe(2);
});

test('baris yang sudah berhasil tidak direset', function () {
    $pasien = Pasien::factory()->create();
    $layanan = app(SinkronisasiService::class);

    $baris = $layanan->buat('Encounter', 'POST', $pasien, 'arrived');
    $baris->update(['status' => 'berhasil', 'ihs_id' => 'enc-1']);

    $lagi = $layanan->buat('Encounter', 'POST', $pasien, 'arrived');

    expect($lagi->status)->toBe('berhasil')
        ->and($lagi->ihs_id)->toBe('enc-1');
});
