<?php

use App\Models\SatuSehat\Sinkronisasi;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('satu baris sinkronisasi dapat bergantung pada banyak induk', function () {
    $buat = fn (string $jenis) => Sinkronisasi::create([
        'jenis_resource' => $jenis,
        'referensi_tabel' => 'reg_kunjungan',
        'referensi_id' => 1,
    ]);

    $encounter = $buat('Encounter');
    $condition = $buat('Condition');
    $composition = $buat('Composition');

    $composition->bergantungPada()->attach([$encounter->id, $condition->id]);

    expect($composition->bergantungPada()->count())->toBe(2)
        ->and($composition->bergantungPada->pluck('jenis_resource')->all())->toBe(['Encounter', 'Condition'])
        ->and($encounter->dependen()->count())->toBe(1);
});
