<?php

use App\Models\Sys\Pengaturan;
use App\Services\Rad\NomorRadiologiService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('NomorRadiologiService berurutan dan reset harian', function () {
    $layanan = app(NomorRadiologiService::class);
    $tanggal = now()->format('Ymd');

    expect($layanan->berikut())->toBe("RD-{$tanggal}-0001")
        ->and($layanan->berikut())->toBe("RD-{$tanggal}-0002");

    Pengaturan::where('kunci', 'no_permintaan_rad_terakhir')
        ->update(['nilai' => now()->subDay()->format('Ymd').':0042']);

    expect($layanan->berikut())->toBe("RD-{$tanggal}-0001");
});
