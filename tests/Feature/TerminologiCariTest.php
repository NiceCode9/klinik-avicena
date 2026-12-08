<?php

use App\Models\Master\Terminologi;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    buatMenu('dasbor', 'dashboard', 'Dasbor');
    buatMenu('satusehat.pemetaan', 'satusehat-pemetaan.index', 'Pemetaan Terminologi');
});

test('cari mengembalikan kode sesuai sistem dan kata kunci', function () {
    Terminologi::create(['sistem' => 'loinc', 'kode' => '718-7', 'display' => 'Hemoglobin']);
    Terminologi::create(['sistem' => 'loinc', 'kode' => '718-8', 'display' => 'Hemoglobin A']);
    Terminologi::create(['sistem' => 'snomed', 'kode' => '119297000', 'display' => 'Blood specimen']);

    $user = penggunaDenganIzin(['dasbor', 'satusehat.pemetaan']);

    $this->actingAs($user)
        ->getJson(route('satusehat-terminologi.cari', ['sistem' => 'loinc', 'q' => 'hemo']))
        ->assertOk()
        ->assertJsonCount(2)
        ->assertJsonFragment(['kode' => '718-7']);

    $this->actingAs($user)
        ->getJson(route('satusehat-terminologi.cari', ['sistem' => 'snomed', 'q' => 'blood']))
        ->assertOk()
        ->assertJsonCount(1)
        ->assertJsonFragment(['kode' => '119297000']);
});

test('kode nonaktif tidak muncul', function () {
    Terminologi::create(['sistem' => 'loinc', 'kode' => '718-7', 'display' => 'Hemoglobin']);
    Terminologi::create(['sistem' => 'loinc', 'kode' => '999-9', 'display' => 'Hemoglobin nonaktif', 'aktif' => false]);

    $this->actingAs(penggunaDenganIzin(['dasbor', 'satusehat.pemetaan']))
        ->getJson(route('satusehat-terminologi.cari', ['sistem' => 'loinc', 'q' => 'hemo']))
        ->assertOk()
        ->assertJsonCount(1)
        ->assertJsonMissing(['kode' => '999-9']);
});

test('kata kunci minimal dua huruf dan sistem harus dikenal', function () {
    $user = penggunaDenganIzin(['dasbor', 'satusehat.pemetaan']);

    $this->actingAs($user)
        ->getJson(route('satusehat-terminologi.cari', ['sistem' => 'loinc', 'q' => 'h']))
        ->assertUnprocessable();

    $this->actingAs($user)
        ->getJson(route('satusehat-terminologi.cari', ['sistem' => 'xxx', 'q' => 'hemo']))
        ->assertUnprocessable();
});

test('hasil dibatasi dua puluh', function () {
    foreach (range(1, 25) as $i) {
        Terminologi::create(['sistem' => 'loinc', 'kode' => "T-{$i}", 'display' => "Tes {$i}"]);
    }

    $this->actingAs(penggunaDenganIzin(['dasbor', 'satusehat.pemetaan']))
        ->getJson(route('satusehat-terminologi.cari', ['sistem' => 'loinc', 'q' => 'tes']))
        ->assertOk()
        ->assertJsonCount(20);
});

test('pengguna tanpa izin pemetaan ditolak', function () {
    $this->actingAs(penggunaDenganIzin(['dasbor']))
        ->getJson(route('satusehat-terminologi.cari', ['sistem' => 'loinc', 'q' => 'hemo']))
        ->assertForbidden();
});
