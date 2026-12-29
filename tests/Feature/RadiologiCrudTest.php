<?php

use App\Models\Master\Radiologi;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    buatMenu('master.radiologi', 'radiologi.index', 'Radiologi');
});

test('membuat dan mengubah master radiologi', function () {
    $user = penggunaDenganIzin(['master.radiologi']);

    $this->actingAs($user)
        ->post(route('radiologi.store'), [
            'kode' => 'RADX',
            'nama' => 'Thorax PA',
            'bidang' => 'XRAY',
            'harga_umum' => 85000,
            'aktif' => 1,
        ])
        ->assertRedirect(route('radiologi.index'))
        ->assertSessionHas('sukses');

    $this->assertDatabaseHas('mtr_radiologi', [
        'kode' => 'RADX',
        'nama' => 'Thorax PA',
        'bidang' => 'XRAY',
        'harga_umum' => '85000.00',
    ]);

    $radiologi = Radiologi::where('kode', 'RADX')->firstOrFail();

    $this->actingAs($user)
        ->put(route('radiologi.update', $radiologi), [
            'kode' => 'RADX',
            'nama' => 'Thorax PA',
            'bidang' => 'XRAY',
            'harga_umum' => 90000,
            'aktif' => 1,
        ])
        ->assertRedirect(route('radiologi.index'));

    $this->assertDatabaseHas('mtr_radiologi', ['kode' => 'RADX', 'harga_umum' => '90000.00']);
});

test('tanpa izin tambah mendapat 403', function () {
    $user = penggunaHanyaLihat('master.radiologi');

    $this->actingAs($user)
        ->post(route('radiologi.store'), [
            'kode' => 'RADY',
            'nama' => 'Thorax AP',
            'harga_umum' => 85000,
        ])
        ->assertForbidden();

    $this->assertDatabaseMissing('mtr_radiologi', ['kode' => 'RADY']);
});

test('kode kembar ditolak', function () {
    Radiologi::create(['kode' => 'RADX', 'nama' => 'Thorax PA', 'harga_umum' => 85000, 'aktif' => true]);
    $user = penggunaDenganIzin(['master.radiologi']);

    $this->actingAs($user)
        ->post(route('radiologi.store'), [
            'kode' => 'RADX',
            'nama' => 'Duplikat',
            'harga_umum' => 10000,
        ])
        ->assertSessionHasErrors('kode');
});
