<?php

use App\Events\PemeriksaanDimulai;
use App\Events\PemeriksaanSelesai;
use App\Models\Billing\Tagihan;
use App\Models\Erm\Pemeriksaan;
use App\Models\Master\Dokter;
use App\Models\Master\Icd10;
use App\Models\Master\Pasien;
use App\Models\Master\Poli;
use App\Models\User;
use App\Services\Erm\Exceptions\DataTerkunciException;
use App\Services\Erm\PemeriksaanService;
use App\Services\Registrasi\KunjunganService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
});

function setupKunjunganMenunggu(): array
{
    $poli = Poli::factory()->create(['kode' => 'INT', 'nama' => 'Poli Penyakit Dalam', 'aktif' => true]);
    $pasien = Pasien::factory()->create();
    $dokter = Dokter::factory()->create(['poli_id' => $poli->id]);
    $user = User::factory()->create();
    $kunjungan = app(KunjunganService::class)->buatKunjunganPoli($pasien, $poli, $dokter, $user);
    app(KunjunganService::class)->simpanTtv($kunjungan, [
        'tekanan_darah_sistolik' => 120,
        'tekanan_darah_diastolik' => 80,
        'nadi' => 80,
        'frekuensi_napas' => 18,
        'suhu' => 36.5,
        'berat_badan' => 60.5,
        'tinggi_badan' => 170,
        'saturasi_oksigen' => 98,
        'gula_darah' => 110,
        'skala_nyeri' => 3,
    ], $user);
    $kunjungan->refresh();
    $antrean = $kunjungan->antrean()->latest('id')->firstOrFail();

    return [$kunjungan, $antrean, $dokter, $user, $poli];
}

test('mulai mengubah status kunjungan ke diperiksa dan antrean ke dilayani', function () {
    [$kunjungan, $antrean, $dokter, $user] = setupKunjunganMenunggu();

    Event::fake([PemeriksaanDimulai::class]);

    $pemeriksaan = app(PemeriksaanService::class)->mulai($antrean, $dokter, $user);

    expect($pemeriksaan)->toBeInstanceOf(Pemeriksaan::class);
    $kunjungan->refresh();
    $antrean->refresh();
    expect($kunjungan->status)->toBe('diperiksa')
        ->and($kunjungan->waktu_mulai)->not->toBeNull()
        ->and($antrean->status)->toBe('dilayani');

    Event::assertDispatched(PemeriksaanDimulai::class);
});

test('mulai dari Kunjungan juga berfungsi', function () {
    [$kunjungan, $antrean, $dokter, $user] = setupKunjunganMenunggu();

    $pemeriksaan = app(PemeriksaanService::class)->mulai($kunjungan, $dokter, $user);

    expect($pemeriksaan->kunjungan_id)->toBe($kunjungan->id);
    $kunjungan->refresh();
    expect($kunjungan->status)->toBe('diperiksa');
});

test('mulai memakai ERM yang dibuat saat pendaftaran tanpa membuat baris baru', function () {
    [$kunjungan, $antrean, $dokter, $user] = setupKunjunganMenunggu();
    $awal = Pemeriksaan::where('kunjungan_id', $kunjungan->id)->firstOrFail();

    $pemeriksaan = app(PemeriksaanService::class)->mulai($antrean, $dokter, $user);

    expect($pemeriksaan->id)->toBe($awal->id)
        ->and($pemeriksaan->antrean_id)->toBe($antrean->id)
        ->and($pemeriksaan->dokter_id)->toBe($dokter->id)
        ->and(Pemeriksaan::where('kunjungan_id', $kunjungan->id)->count())->toBe(1);
});

test('mulai menolak dokter yang tidak ditugaskan pada kunjungan', function () {
    [$kunjungan, $antrean, $dokter, $user] = setupKunjunganMenunggu();
    $dokterLain = Dokter::factory()->create();

    expect(fn () => app(PemeriksaanService::class)->mulai($antrean, $dokterLain, $user))
        ->toThrow(InvalidArgumentException::class);

    expect($kunjungan->fresh()->status)->toBe('menunggu')
        ->and(Pemeriksaan::where('kunjungan_id', $kunjungan->id)->count())->toBe(1);
});

test('mulai membuat ERM bila kunjungan lama belum memilikinya', function () {
    [$kunjungan, $antrean, $dokter, $user] = setupKunjunganMenunggu();
    Pemeriksaan::where('kunjungan_id', $kunjungan->id)->delete();

    $pemeriksaan = app(PemeriksaanService::class)->mulai($antrean, $dokter, $user);

    expect(Pemeriksaan::where('kunjungan_id', $kunjungan->id)->count())->toBe(1)
        ->and($pemeriksaan->poli_id)->toBe($dokter->poli_id)
        ->and($pemeriksaan->dokter_id)->toBe($dokter->id);
});

test('simpanDraf menyimpan SOAP dan diagnosis', function () {
    [$kunjungan, $antrean, $dokter, $user] = setupKunjunganMenunggu();
    $icd10 = Icd10::create(['kode' => 'A00', 'nama_diagnosis' => 'Kolera']);
    $pemeriksaan = app(PemeriksaanService::class)->mulai($antrean, $dokter, $user);

    $updated = app(PemeriksaanService::class)->simpanDraf($pemeriksaan, [
        'subjektif' => 'Keluhan',
        'objektif' => 'Obj',
        'asesmen' => 'Asesmen',
        'rencana' => 'Rencana',
        'diagnosis' => [['icd10_id' => $icd10->id, 'primer' => false]],
        'riwayat_kesehatan' => 'Hipertensi',
        'tarif_konsultasi' => '125000',
    ], $user);

    expect($updated->subjektif)->toBe('Keluhan')
        ->and($updated->diagnosis()->count())->toBe(1)
        ->and($updated->riwayat_kesehatan)->toBe('Hipertensi')
        ->and((string) $updated->tarif_konsultasi)->toBe('125000.00');
});

test('simpanFinal tanpa diagnosis primer ditolak', function () {
    [$kunjungan, $antrean, $dokter, $user] = setupKunjunganMenunggu();
    $icd10 = Icd10::create(['kode' => 'A00', 'nama_diagnosis' => 'Kolera']);
    $pemeriksaan = app(PemeriksaanService::class)->mulai($antrean, $dokter, $user);

    expect(fn () => app(PemeriksaanService::class)->simpanFinal($pemeriksaan, [
        'diagnosis' => [['icd10_id' => $icd10->id, 'primer' => false]],
        'kode_cara_keluar' => 'pulang',
    ], $user))->toThrow(InvalidArgumentException::class);
});

test('simpanFinal tanpa cara keluar ditolak', function () {
    [$kunjungan, $antrean, $dokter, $user] = setupKunjunganMenunggu();
    $icd10 = Icd10::create(['kode' => 'A00', 'nama_diagnosis' => 'Kolera']);
    $pemeriksaan = app(PemeriksaanService::class)->mulai($antrean, $dokter, $user);

    expect(fn () => app(PemeriksaanService::class)->simpanFinal($pemeriksaan, [
        'diagnosis' => [['icd10_id' => $icd10->id, 'primer' => true]],
    ], $user))->toThrow(InvalidArgumentException::class);
});

test('simpanFinal mengisi waktu_selesai dan memancarkan event setelah commit', function () {
    [$kunjungan, $antrean, $dokter, $user] = setupKunjunganMenunggu();
    $icd10 = Icd10::create(['kode' => 'A00', 'nama_diagnosis' => 'Kolera']);
    $pemeriksaan = app(PemeriksaanService::class)->mulai($antrean, $dokter, $user);

    Event::fake([PemeriksaanSelesai::class]);

    $final = app(PemeriksaanService::class)->simpanFinal($pemeriksaan, [
        'diagnosis' => [['icd10_id' => $icd10->id, 'primer' => true]],
        'kode_cara_keluar' => 'pulang',
    ], $user);

    $kunjungan->refresh();
    expect($kunjungan->waktu_selesai)->not->toBeNull()
        ->and($kunjungan->kode_cara_keluar)->toBe('pulang')
        ->and($kunjungan->nama_cara_keluar)->toBe('Pulang');

    Event::assertDispatched(PemeriksaanSelesai::class);
});

test('simpanFinal tanpa lab/resep menggerakkan kunjungan ke farmasi', function () {
    [$kunjungan, $antrean, $dokter, $user] = setupKunjunganMenunggu();
    $dokter->update(['tarif_konsultasi' => 75000]);
    $icd10 = Icd10::create(['kode' => 'A00', 'nama_diagnosis' => 'Kolera']);
    $pemeriksaan = app(PemeriksaanService::class)->mulai($antrean, $dokter, $user);

    app(PemeriksaanService::class)->simpanFinal($pemeriksaan, [
        'diagnosis' => [['icd10_id' => $icd10->id, 'primer' => true]],
        'kode_cara_keluar' => 'pulang',
    ], $user);

    $kunjungan->refresh();
    expect($kunjungan->status)->toBe('farmasi');
});

test('simpanFinal memakai tarif konsultasi dokter dan menyimpan riwayat kesehatan', function () {
    [$kunjungan, $antrean, $dokter, $user] = setupKunjunganMenunggu();
    $dokter->update(['tarif_konsultasi' => 75000]);
    $icd10 = Icd10::create(['kode' => 'A00', 'nama_diagnosis' => 'Kolera']);
    $pemeriksaan = app(PemeriksaanService::class)->mulai($antrean, $dokter, $user);

    $final = app(PemeriksaanService::class)->simpanFinal($pemeriksaan, [
        'diagnosis' => [['icd10_id' => $icd10->id, 'primer' => true]],
        'kode_cara_keluar' => 'pulang',
        'riwayat_kesehatan' => 'Hipertensi sejak 2020',
    ], $user);

    $tagihan = Tagihan::where('kunjungan_id', $kunjungan->id)->where('jenis', 'farmasi')->first();
    $konsultasi = $tagihan?->tagihanDetail()->where('komponen', 'konsultasi')->first();

    expect((string) $final->tarif_konsultasi)->toBe('75000.00')
        ->and($final->riwayat_kesehatan)->toBe('Hipertensi sejak 2020')
        ->and($tagihan)->not->toBeNull()
        ->and((string) $konsultasi?->harga_satuan)->toBe('75000.00');
});

test('simpanFinal memakai tarif konsultasi dari input dokter', function () {
    [$kunjungan, $antrean, $dokter, $user] = setupKunjunganMenunggu();
    $dokter->update(['tarif_konsultasi' => 75000]);
    $icd10 = Icd10::create(['kode' => 'A00', 'nama_diagnosis' => 'Kolera']);
    $pemeriksaan = app(PemeriksaanService::class)->mulai($antrean, $dokter, $user);

    $final = app(PemeriksaanService::class)->simpanFinal($pemeriksaan, [
        'diagnosis' => [['icd10_id' => $icd10->id, 'primer' => true]],
        'kode_cara_keluar' => 'pulang',
        'tarif_konsultasi' => '125000',
    ], $user);

    expect((string) $final->tarif_konsultasi)->toBe('125000.00');
});

test('simpanFinal menolak lebih dari satu diagnosis primer', function () {
    [$kunjungan, $antrean, $dokter, $user] = setupKunjunganMenunggu();
    $icd10 = Icd10::create(['kode' => 'A00', 'nama_diagnosis' => 'Kolera']);
    $icd10b = Icd10::create(['kode' => 'B00', 'nama_diagnosis' => 'Herpes']);
    $pemeriksaan = app(PemeriksaanService::class)->mulai($antrean, $dokter, $user);

    expect(fn () => app(PemeriksaanService::class)->simpanFinal($pemeriksaan, [
        'diagnosis' => [
            ['icd10_id' => $icd10->id, 'primer' => true],
            ['icd10_id' => $icd10b->id, 'primer' => true],
        ],
        'kode_cara_keluar' => 'pulang',
    ], $user))->toThrow(InvalidArgumentException::class);

    expect($pemeriksaan->fresh()->dikunci)->toBeFalse()
        ->and($kunjungan->fresh()->waktu_selesai)->toBeNull();
});

test('simpanFinal menyimpan satu primer dan sekunder tanpa batas', function () {
    [$kunjungan, $antrean, $dokter, $user] = setupKunjunganMenunggu();
    $primer = Icd10::create(['kode' => 'A00', 'nama_diagnosis' => 'Kolera']);
    $sekunder1 = Icd10::create(['kode' => 'B00', 'nama_diagnosis' => 'Herpes']);
    $sekunder2 = Icd10::create(['kode' => 'C00', 'nama_diagnosis' => 'Kanker']);
    $pemeriksaan = app(PemeriksaanService::class)->mulai($antrean, $dokter, $user);

    app(PemeriksaanService::class)->simpanFinal($pemeriksaan, [
        'diagnosis' => [
            ['icd10_id' => $primer->id, 'primer' => true],
            ['icd10_id' => $sekunder1->id, 'primer' => false],
            ['icd10_id' => $sekunder2->id, 'primer' => false],
        ],
        'kode_cara_keluar' => 'pulang',
    ], $user);

    expect($pemeriksaan->fresh()->diagnosis()->where('jenis', 'primer')->count())->toBe(1)
        ->and($pemeriksaan->fresh()->diagnosis()->where('jenis', 'sekunder')->count())->toBe(2);
});

test('simpanFinal menolak kode cara pulang yang tidak dikenal', function () {
    [$kunjungan, $antrean, $dokter, $user] = setupKunjunganMenunggu();
    $icd10 = Icd10::create(['kode' => 'A00', 'nama_diagnosis' => 'Kolera']);
    $pemeriksaan = app(PemeriksaanService::class)->mulai($antrean, $dokter, $user);

    expect(fn () => app(PemeriksaanService::class)->simpanFinal($pemeriksaan, [
        'diagnosis' => [['icd10_id' => $icd10->id, 'primer' => true]],
        'kode_cara_keluar' => '1',
    ], $user))->toThrow(InvalidArgumentException::class);

    expect($kunjungan->fresh()->kode_cara_keluar)->toBeNull();
});

test('simpanFinal menurunkan nama cara pulang dari kode', function (string $kode, string $nama) {
    [$kunjungan, $antrean, $dokter, $user] = setupKunjunganMenunggu();
    $icd10 = Icd10::create(['kode' => 'A00', 'nama_diagnosis' => 'Kolera']);
    $pemeriksaan = app(PemeriksaanService::class)->mulai($antrean, $dokter, $user);

    app(PemeriksaanService::class)->simpanFinal($pemeriksaan, [
        'diagnosis' => [['icd10_id' => $icd10->id, 'primer' => true]],
        'kode_cara_keluar' => $kode,
    ], $user);

    $kunjungan->refresh();
    expect($kunjungan->kode_cara_keluar)->toBe($kode)
        ->and($kunjungan->nama_cara_keluar)->toBe($nama);
})->with([
    'pulang' => ['pulang', 'Pulang'],
    'dirujuk' => ['dirujuk', 'Dirujuk'],
    'kontrol lagi' => ['kontrol_lagi', 'Kontrol Lagi'],
]);

test('simpanDraf memperbarui TTV bila dokter mengubahnya', function () {
    [$kunjungan, $antrean, $dokter, $user] = setupKunjunganMenunggu();
    $pemeriksaan = app(PemeriksaanService::class)->mulai($antrean, $dokter, $user);

    app(PemeriksaanService::class)->simpanDraf($pemeriksaan, [
        'subjektif' => 'Keluhan',
        'ttv' => [
            'tekanan_darah_sistolik' => 130,
            'tekanan_darah_diastolik' => 85,
            'nadi' => 92,
            'frekuensi_napas' => 20,
            'suhu' => 37.2,
            'berat_badan' => 61.5,
            'tinggi_badan' => 170,
            'saturasi_oksigen' => 97,
            'gula_darah' => 145,
            'skala_nyeri' => 4,
        ],
    ], $user);

    $ttv = $kunjungan->fresh()->ttv;
    expect($ttv->nadi)->toBe(92)
        ->and($ttv->frekuensi_napas)->toBe(20)
        ->and($ttv->skala_nyeri)->toBe(4)
        ->and((float) $ttv->gula_darah)->toBe(145.0);
});

test('pemeriksaan terkunci menolak ubah', function () {
    [$kunjungan, $antrean, $dokter, $user] = setupKunjunganMenunggu();
    $pemeriksaan = app(PemeriksaanService::class)->mulai($antrean, $dokter, $user);
    $pemeriksaan->update(['dikunci' => true, 'dikunci_pada' => now()]);

    expect(fn () => app(PemeriksaanService::class)->simpanDraf($pemeriksaan, ['subjektif' => 'x'], $user))
        ->toThrow(DataTerkunciException::class);
});

test('event tidak terpancar jika transaksi gagal', function () {
    [$kunjungan, $antrean, $dokter, $user] = setupKunjunganMenunggu();
    $icd10 = Icd10::create(['kode' => 'A00', 'nama_diagnosis' => 'Kolera']);
    $pemeriksaan = app(PemeriksaanService::class)->mulai($antrean, $dokter, $user);

    Event::fake([PemeriksaanSelesai::class]);

    // force failure: invalid icd10_id (non-existent) should fail FK
    try {
        app(PemeriksaanService::class)->simpanFinal($pemeriksaan, [
            'diagnosis' => [['icd10_id' => 999999, 'primer' => true]],
            'kode_cara_keluar' => 'pulang',
        ], $user);
    } catch (Throwable $e) {
        // expected
    }

    Event::assertNotDispatched(PemeriksaanSelesai::class);
});
