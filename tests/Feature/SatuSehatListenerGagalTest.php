<?php

use App\Events\KunjunganDidaftarkan;
use App\Listeners\SatuSehat\EncounterArrivedListener;
use App\Models\Registrasi\Kunjungan;
use App\Services\SatuSehat\SinkronisasiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;

uses(RefreshDatabase::class);

test('kegagalan listener dicatat ke jalur pemantauan', function () {
    $kunjungan = Kunjungan::factory()->create();

    $this->mock(SinkronisasiService::class, function (MockInterface $mock) {
        $mock->shouldReceive('buat')->once()->andThrow(new RuntimeException('db down'));
        $mock->shouldReceive('catatKegagalanListener')->once();
    });

    (new EncounterArrivedListener(app(SinkronisasiService::class)))
        ->handle(new KunjunganDidaftarkan($kunjungan));
});
