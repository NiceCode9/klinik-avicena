<?php

use App\Models\SatuSehat\Sinkronisasi;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('guests are redirected to login from the dashboard', function () {
    $respons = $this->get('/dashboard');

    $respons->assertRedirect(route('login'));
});

test('the dashboard page renders the admin layout when authenticated', function () {
    $this->withoutVite();

    $this->actingAs(penggunaDenganIzin(['dasbor']));

    $respons = $this->get('/dashboard');

    $respons->assertOk()
        ->assertViewIs('dashboard')
        ->assertSee('app-wrapper');
});

test('pengguna tanpa hak dasbor ditolak', function () {
    $this->actingAs(penggunaDenganIzin([]));

    $this->get('/dashboard')->assertForbidden();
});

test('badge gagal SATUSEHAT tampil untuk pengguna berizin monitor', function () {
    $this->withoutVite();

    Sinkronisasi::create([
        'jenis_resource' => 'Observation',
        'aksi' => 'POST',
        'referensi_tabel' => 'lab_hasil',
        'referensi_id' => 1,
        'sub_kunci' => '1',
        'status' => 'gagal',
        'pesan_galat' => 'Gagal uji.',
    ]);

    $this->actingAs(penggunaDenganIzin(['dasbor', 'satusehat.sinkronisasi']))
        ->get('/dashboard')
        ->assertOk()
        ->assertSee('1 sinkronisasi SATUSEHAT gagal.');
});
