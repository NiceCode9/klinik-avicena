<?php

use App\Models\User;

test('halaman welcome menampilkan info klinik kepada tamu', function () {
    $this->withoutVite();
    config(['app.name' => 'Aplikasi Contoh Uji']);

    $respons = $this->get('/');

    $respons->assertOk()
        ->assertSee('Aplikasi Contoh Uji')
        ->assertDontSee('Dr. Abdul Ghofir')
        ->assertSee('06.30-20.00')
        ->assertSee('Masuk ke Sistem')
        ->assertSee(route('login'));

    // Nama dari APP_NAME harus dipakai di judul tab, header, judul besar, dan footer.
    expect(substr_count($respons->getContent(), 'Aplikasi Contoh Uji'))->toBeGreaterThan(1);
});

test('tombol di welcome menjadi Buka Aplikasi ketika sudah login', function () {
    $this->withoutVite();
    $this->actingAs(User::factory()->create());

    $respons = $this->get('/');

    $respons->assertOk()->assertSee('Buka Aplikasi');
});
