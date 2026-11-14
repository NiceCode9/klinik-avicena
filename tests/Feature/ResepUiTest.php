<?php

use App\Models\Erm\Pemeriksaan;
use App\Models\Erm\Resep;
use App\Models\Erm\ResepItem;
use App\Models\Master\Dokter;
use App\Models\Master\KategoriObat;
use App\Models\Master\Obat;
use App\Models\Master\Pasien;
use App\Models\Master\Poli;
use App\Models\Master\Satuan;
use App\Models\Registrasi\Kunjungan;
use App\Models\User;
use App\Services\Erm\PemeriksaanService;
use App\Services\Erm\ResepService;
use App\Services\Registrasi\AntreanService;
use App\Services\Registrasi\KunjunganService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
});

function setupPemeriksaanUntukResepUi(): array
{
    $poli = Poli::factory()->create(['kode' => 'INT', 'nama' => 'Poli Penyakit Dalam', 'aktif' => true]);
    $pasien = Pasien::factory()->create();
    $dokter = Dokter::factory()->create(['poli_id' => $poli->id, 'no_sip' => 'SIP-123']);
    $user = penggunaDenganIzin(['dasbor', 'erm.resep'], ['dokter_id' => $dokter->id]);
    $kunjungan = app(KunjunganService::class)->buatKunjunganPoli($pasien, $poli, $dokter, $user);
    $antrean = app(AntreanService::class)->ambilNomor($poli, $kunjungan);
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
    $antrean->refresh();
    app(AntreanService::class)->panggil($antrean);
    $antrean->refresh();
    $pemeriksaan = app(PemeriksaanService::class)->mulai($antrean, $dokter, $user);

    return [$pemeriksaan, $user, $dokter, $pasien];
}

function buatObatResepUi(): Obat
{
    $kategori = KategoriObat::firstOrCreate(['nama' => 'Umum']);
    $satuan = Satuan::firstOrCreate(['nama' => 'tablet']);

    return Obat::create([
        'kode' => 'OBT-001',
        'nama' => 'Paracetamol',
        'kategori_obat_id' => $kategori->id,
        'satuan_id' => $satuan->id,
        'golongan' => 'bebas',
        'aktif' => true,
    ]);
}

function buatResepRiwayat(Pemeriksaan $pemeriksaan, Obat $obat, User $oleh): Resep
{
    $pasien = $pemeriksaan->kunjungan->pasien;
    $kunjunganLama = Kunjungan::factory()->create(['pasien_id' => $pasien->id]);
    $pemeriksaanLama = Pemeriksaan::factory()->create([
        'kunjungan_id' => $kunjunganLama->id,
        'poli_id' => $pemeriksaan->poli_id,
        'dokter_id' => $pemeriksaan->dokter_id,
    ]);
    $resepLama = Resep::factory()->create([
        'pemeriksaan_id' => $pemeriksaanLama->id,
        'dokter_id' => $pemeriksaan->dokter_id,
    ]);
    app(ResepService::class)->tambahItem($resepLama, [
        'jenis' => 'reguler', 'obat_id' => $obat->id, 'jumlah' => 10,
        'dosis' => 1, 'satuan_dosis' => 'tablet', 'frekuensi' => 3,
        'periode' => 1, 'satuan_periode' => 'hari', 'kode_rute' => 'PO', 'lama_hari' => 5,
    ], $oleh);

    return $resepLama;
}

test('endpoint riwayat mengembalikan item kunjungan sebelumnya tanpa harga', function () {
    [$pemeriksaan, $user] = setupPemeriksaanUntukResepUi();
    $obat = buatObatResepUi();
    buatResepRiwayat($pemeriksaan, $obat, $user);

    $this->actingAs($user)
        ->getJson(route('resep.riwayat', ['pemeriksaan_id' => $pemeriksaan->id]))
        ->assertOk()
        ->assertJsonCount(1, 'items')
        ->assertJsonPath('items.0.obat_id', $obat->id)
        ->assertJsonPath('items.0.kode_rute', 'PO')
        ->assertJsonMissingPath('items.0.harga_satuan')
        ->assertJsonMissingPath('items.0.biaya_jasa_racik');
});

test('store resep menyimpan harga nol dan aturan pakai otomatis', function () {
    [$pemeriksaan, $user] = setupPemeriksaanUntukResepUi();
    $obat = buatObatResepUi();

    $this->actingAs($user)->post(route('resep.store'), [
        'pemeriksaan_id' => $pemeriksaan->id,
        'items' => [[
            'jenis' => 'reguler', 'obat_id' => $obat->id, 'jumlah' => 10,
            'dosis' => 1, 'satuan_dosis' => 'tablet', 'frekuensi' => 3,
            'periode' => 1, 'satuan_periode' => 'hari', 'kode_rute' => 'PO', 'lama_hari' => 5,
        ]],
    ])->assertRedirect(route('resep.show', Resep::first()));

    $item = ResepItem::firstOrFail();
    expect((float) $item->harga_satuan)->toBe(0.0)
        ->and((float) $item->biaya_jasa_racik)->toBe(0.0)
        ->and($item->aturan_pakai)->toContain('1 tablet');
});

test('store resep menolak harga yang dikirim dari luar form', function () {
    [$pemeriksaan, $user] = setupPemeriksaanUntukResepUi();
    $obat = buatObatResepUi();

    $this->actingAs($user)->post(route('resep.store'), [
        'pemeriksaan_id' => $pemeriksaan->id,
        'items' => [[
            'jenis' => 'reguler', 'obat_id' => $obat->id, 'jumlah' => 1,
            'dosis' => 1, 'satuan_dosis' => 'tablet', 'frekuensi' => 1,
            'periode' => 1, 'satuan_periode' => 'hari', 'kode_rute' => 'PO', 'lama_hari' => 1,
            'harga_satuan' => 99999, 'biaya_jasa_racik' => 5000,
        ]],
    ])->assertSessionHasErrors(['items.0.harga_satuan', 'items.0.biaya_jasa_racik']);

    expect(Resep::count())->toBe(0);
});

test('store resep menolak racikan tanpa bahan', function () {
    [$pemeriksaan, $user] = setupPemeriksaanUntukResepUi();

    $this->actingAs($user)->post(route('resep.store'), [
        'pemeriksaan_id' => $pemeriksaan->id,
        'items' => [[
            'jenis' => 'racikan', 'nama_racikan' => 'Puyer', 'jumlah' => 1,
            'dosis' => 1, 'satuan_dosis' => 'bungkus', 'frekuensi' => 1,
            'periode' => 1, 'satuan_periode' => 'hari', 'kode_rute' => 'PO', 'lama_hari' => 1,
            'bahan' => [],
        ]],
    ])->assertSessionHasErrors('items.0.bahan');

    expect(Resep::count())->toBe(0);
});

test('store resep menolak obat yang sudah dihapus', function () {
    [$pemeriksaan, $user] = setupPemeriksaanUntukResepUi();
    $obat = buatObatResepUi();
    $obat->delete();

    $this->actingAs($user)->post(route('resep.store'), [
        'pemeriksaan_id' => $pemeriksaan->id,
        'items' => [[
            'jenis' => 'reguler', 'obat_id' => $obat->id, 'jumlah' => 1,
            'dosis' => 1, 'satuan_dosis' => 'tablet', 'frekuensi' => 1,
            'periode' => 1, 'satuan_periode' => 'hari', 'kode_rute' => 'PO', 'lama_hari' => 1,
        ]],
    ])->assertSessionHasErrors('items.0.obat_id');

    expect(Resep::count())->toBe(0);
});

test('store resep menolak bahan racikan yang dobel', function () {
    [$pemeriksaan, $user] = setupPemeriksaanUntukResepUi();
    $obat = buatObatResepUi();

    $this->actingAs($user)->post(route('resep.store'), [
        'pemeriksaan_id' => $pemeriksaan->id,
        'items' => [[
            'jenis' => 'racikan', 'nama_racikan' => 'Puyer', 'jumlah' => 1,
            'dosis' => 1, 'satuan_dosis' => 'bungkus', 'frekuensi' => 1,
            'periode' => 1, 'satuan_periode' => 'hari', 'kode_rute' => 'PO', 'lama_hari' => 1,
            'bahan' => [
                ['obat_id' => $obat->id, 'jumlah_bahan' => 1, 'satuan_id' => $obat->satuan_id],
                ['obat_id' => $obat->id, 'jumlah_bahan' => 2, 'satuan_id' => $obat->satuan_id],
            ],
        ]],
    ])->assertSessionHasErrors('items.0.bahan');

    expect(Resep::count())->toBe(0);
});
