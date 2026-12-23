<?php

use App\Models\Apotek\StokBatch;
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
use App\Models\Sys\HakAkses;
use App\Models\Sys\Peran;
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

test('form e-resep menampilkan stok dan tanpa harga', function () {
    [$pemeriksaan, $user] = setupPemeriksaanUntukResepUi();
    $obat = buatObatResepUi();
    StokBatch::create([
        'obat_id' => $obat->id, 'nomor_bets' => 'VALID',
        'tanggal_kedaluwarsa' => today()->addMonth(), 'jumlah_masuk' => 7, 'jumlah_sisa' => 7,
    ]);

    $this->actingAs($user)
        ->get(route('resep.create', ['pemeriksaan_id' => $pemeriksaan->id]))
        ->assertOk()
        ->assertSee('Paracetamol')
        ->assertSee('stok 7')
        ->assertSee('Tambah Obat')
        ->assertSee('Tambah Racikan')
        ->assertSee('Preset Signa')
        ->assertDontSee('Harga Satuan')
        ->assertDontSee('Subtotal');
});

test('form e-resep menampilkan tombol copy riwayat jika ada resep sebelumnya', function () {
    [$pemeriksaan, $user] = setupPemeriksaanUntukResepUi();
    $obat = buatObatResepUi();
    buatResepRiwayat($pemeriksaan, $obat, $user);

    $this->actingAs($user)
        ->get(route('resep.create', ['pemeriksaan_id' => $pemeriksaan->id]))
        ->assertOk()
        ->assertSee('Copy Riwayat e-Resep')
        ->assertSee('name="items[0][jenis]"', false);
});

test('detail resep tidak menampilkan harga dan menampilkan bahan racikan', function () {
    [$pemeriksaan, $user] = setupPemeriksaanUntukResepUi();
    $obat = buatObatResepUi();
    $resep = app(ResepService::class)->buatResep($pemeriksaan, $user);
    app(ResepService::class)->tambahItem($resep, [
        'jenis' => 'racikan', 'nama_racikan' => 'Puyer', 'jumlah' => 3,
        'dosis' => 1, 'satuan_dosis' => 'bungkus', 'frekuensi' => 2,
        'periode' => 1, 'satuan_periode' => 'hari', 'kode_rute' => 'PO', 'lama_hari' => 3,
        'bahan' => [['obat_id' => $obat->id, 'jumlah_bahan' => 1, 'satuan_id' => $obat->satuan_id]],
    ], $user);

    $this->actingAs($user)->get(route('resep.show', $resep))
        ->assertOk()
        ->assertSee('Puyer')
        ->assertSee('Paracetamol')
        ->assertDontSee('Harga Satuan')
        ->assertDontSee('Subtotal');
});

test('cetak resep memuat kop, R/, SIP dokter dan tanpa harga', function () {
    [$pemeriksaan, $user, $dokter, $pasien] = setupPemeriksaanUntukResepUi();
    $obat = buatObatResepUi();
    $resep = app(ResepService::class)->buatResep($pemeriksaan, $user);
    $item = app(ResepService::class)->tambahItem($resep, [
        'jenis' => 'reguler', 'obat_id' => $obat->id, 'jumlah' => 10,
        'dosis' => 1, 'satuan_dosis' => 'tablet', 'frekuensi' => 3,
        'periode' => 1, 'satuan_periode' => 'hari', 'kode_rute' => 'PO', 'lama_hari' => 5,
    ], $user);
    $item->update(['harga_satuan' => 5000]);

    $this->actingAs($user)
        ->get(route('resep.cetak', $resep))
        ->assertOk()
        ->assertSee('KLINIK AVICENA')
        ->assertSee('R/')
        ->assertSee($pasien->nama_lengkap)
        ->assertSee($dokter->nama)
        ->assertSee('SIP-123')
        ->assertSee($item->aturan_pakai)
        ->assertDontSee('Harga')
        ->assertDontSee('Subtotal')
        ->assertDontSee('5.000');

    $this->assertDatabaseHas('sys_log_aktivitas', [
        'aksi' => 'cetak_resep',
        'nama_tabel' => 'erm_resep',
        'data_id' => $resep->id,
    ]);
});

test('cetak resep menandai setiap item dengan R/ dan tautan kembali', function () {
    [$pemeriksaan, $user] = setupPemeriksaanUntukResepUi();
    $obat = buatObatResepUi();
    $resep = app(ResepService::class)->buatResep($pemeriksaan, $user);
    app(ResepService::class)->tambahItem($resep, [
        'jenis' => 'reguler', 'obat_id' => $obat->id, 'jumlah' => 10,
        'dosis' => 1, 'satuan_dosis' => 'tablet', 'frekuensi' => 3,
        'periode' => 1, 'satuan_periode' => 'hari', 'kode_rute' => 'PO', 'lama_hari' => 5,
    ], $user);
    app(ResepService::class)->tambahItem($resep, [
        'jenis' => 'racikan', 'nama_racikan' => 'Puyer', 'jumlah' => 3,
        'dosis' => 1, 'satuan_dosis' => 'bungkus', 'frekuensi' => 2,
        'periode' => 1, 'satuan_periode' => 'hari', 'kode_rute' => 'PO', 'lama_hari' => 3,
        'bahan' => [['obat_id' => $obat->id, 'jumlah_bahan' => 1, 'satuan_id' => $obat->satuan_id]],
    ], $user);

    $respons = $this->actingAs($user)->get(route('resep.cetak', $resep->fresh()));

    $respons->assertOk()
        ->assertSee(route('resep.show', $resep), false);
    expect(substr_count($respons->getContent(), 'R/'))->toBe(2);
});

test('cetak resep ditolak tanpa izin lihat', function () {
    [$pemeriksaan] = setupPemeriksaanUntukResepUi();
    $resep = app(ResepService::class)->buatResep($pemeriksaan, User::factory()->create());

    $this->actingAs(penggunaHanyaLihat('dasbor'))
        ->get(route('resep.cetak', $resep))
        ->assertForbidden();
});

test('dokter lain tidak dapat mengakses resep pemeriksaan orang lain', function () {
    [$pemeriksaan, $user] = setupPemeriksaanUntukResepUi();
    $obat = buatObatResepUi();
    $dokterLain = Dokter::factory()->create();
    $userLain = penggunaDenganIzin(['dasbor', 'erm.resep'], ['dokter_id' => $dokterLain->id]);

    $this->actingAs($userLain)
        ->get(route('resep.create', ['pemeriksaan_id' => $pemeriksaan->id]))
        ->assertForbidden();
    $this->actingAs($userLain)
        ->getJson(route('resep.riwayat', ['pemeriksaan_id' => $pemeriksaan->id]))
        ->assertForbidden();
    $this->actingAs($userLain)->post(route('resep.store'), [
        'pemeriksaan_id' => $pemeriksaan->id,
        'items' => [[
            'jenis' => 'reguler', 'obat_id' => $obat->id, 'jumlah' => 1,
            'dosis' => 1, 'satuan_dosis' => 'tablet', 'frekuensi' => 1,
            'periode' => 1, 'satuan_periode' => 'hari', 'kode_rute' => 'PO', 'lama_hari' => 1,
        ]],
    ])->assertForbidden();

    expect(Resep::count())->toBe(0);
});

test('resep ditolak pada pemeriksaan terkunci', function () {
    [$pemeriksaan, $user] = setupPemeriksaanUntukResepUi();
    $obat = buatObatResepUi();
    $pemeriksaan->update(['dikunci' => true]);

    $this->actingAs($user)->post(route('resep.store'), [
        'pemeriksaan_id' => $pemeriksaan->id,
        'items' => [[
            'jenis' => 'reguler', 'obat_id' => $obat->id, 'jumlah' => 1,
            'dosis' => 1, 'satuan_dosis' => 'tablet', 'frekuensi' => 1,
            'periode' => 1, 'satuan_periode' => 'hari', 'kode_rute' => 'PO', 'lama_hari' => 1,
        ]],
    ])->assertForbidden();

    expect(Resep::count())->toBe(0);
});

test('racikan hanya punya satu input jumlah berlabel jumlah bungkus', function () {
    [$pemeriksaan, $user] = setupPemeriksaanUntukResepUi();

    $respons = $this->withSession(['_old_input' => ['items' => [[
        'jenis' => 'racikan', 'nama_racikan' => 'Puyer', 'jumlah' => 3,
        'dosis' => 1, 'satuan_dosis' => 'bungkus', 'frekuensi' => 2,
        'periode' => 1, 'satuan_periode' => 'hari', 'kode_rute' => 'PO', 'lama_hari' => 3,
    ]]]])->actingAs($user)
        ->get(route('resep.create', ['pemeriksaan_id' => $pemeriksaan->id]));

    $respons->assertOk()->assertSee('Jumlah Bungkus');
    expect(substr_count($respons->getContent(), 'name="items[0][jumlah]"'))->toBe(1);
});

test('index bahan dinormalkan agar tidak bertabrakan setelah baris dihapus', function () {
    [$pemeriksaan, $user] = setupPemeriksaanUntukResepUi();
    $obat = buatObatResepUi();

    $respons = $this->withSession(['_old_input' => ['items' => [[
        'jenis' => 'racikan', 'nama_racikan' => 'Puyer', 'jumlah' => 3,
        'dosis' => 1, 'satuan_dosis' => 'bungkus', 'frekuensi' => 2,
        'periode' => 1, 'satuan_periode' => 'hari', 'kode_rute' => 'PO', 'lama_hari' => 3,
        'bahan' => [1 => ['obat_id' => $obat->id, 'jumlah_bahan' => 1, 'satuan_id' => $obat->satuan_id]],
    ]]]])->actingAs($user)
        ->get(route('resep.create', ['pemeriksaan_id' => $pemeriksaan->id]));

    $respons->assertOk()
        ->assertSee('name="items[0][bahan][0][obat_id]"', false)
        ->assertDontSee('name="items[0][bahan][1][obat_id]"', false);
});

test('nama obat tetap tampil di detail dan cetak setelah obat dihapus', function () {
    [$pemeriksaan, $user] = setupPemeriksaanUntukResepUi();
    $obat = buatObatResepUi();
    $resep = app(ResepService::class)->buatResep($pemeriksaan, $user);
    app(ResepService::class)->tambahItem($resep, [
        'jenis' => 'reguler', 'obat_id' => $obat->id, 'jumlah' => 10,
        'dosis' => 1, 'satuan_dosis' => 'tablet', 'frekuensi' => 3,
        'periode' => 1, 'satuan_periode' => 'hari', 'kode_rute' => 'PO', 'lama_hari' => 5,
    ], $user);

    $obat->delete();

    $this->actingAs($user)->get(route('resep.show', $resep))
        ->assertOk()
        ->assertSee('Paracetamol');
    $this->actingAs($user)->get(route('resep.cetak', $resep))
        ->assertOk()
        ->assertSee('Paracetamol');
});

test('validasi menolak bahan bukan array dan angka di luar batas', function () {
    [$pemeriksaan, $user] = setupPemeriksaanUntukResepUi();
    $obat = buatObatResepUi();

    $this->actingAs($user)->post(route('resep.store'), [
        'pemeriksaan_id' => $pemeriksaan->id,
        'items' => [[
            'jenis' => 'racikan', 'nama_racikan' => 'Puyer', 'jumlah' => 1,
            'dosis' => 1, 'satuan_dosis' => 'bungkus', 'frekuensi' => 70000,
            'periode' => 1, 'satuan_periode' => 'hari', 'kode_rute' => 'PO', 'lama_hari' => 1,
            'bahan' => 'foo',
        ]],
    ])->assertSessionHasErrors(['items.0.frekuensi', 'items.0.bahan']);

    expect(Resep::count())->toBe(0);
});

test('form e-resep menganggap kartu awal kosong meski select default terisi', function () {
    [$pemeriksaan, $user] = setupPemeriksaanUntukResepUi();

    $this->actingAs($user)
        ->get(route('resep.create', ['pemeriksaan_id' => $pemeriksaan->id]))
        ->assertOk()
        ->assertSee("if (el.type === 'hidden')", false)
        ->assertSee("return el.value !== '';", false);
});

function payloadUjiResepUi(Obat $obat, int $jumlah = 10): array
{
    return [
        'jenis' => 'reguler', 'obat_id' => $obat->id, 'jumlah' => $jumlah,
        'dosis' => 1, 'satuan_dosis' => 'tablet', 'frekuensi' => 3,
        'periode' => 1, 'satuan_periode' => 'hari', 'kode_rute' => 'PO', 'lama_hari' => 5,
    ];
}

function buatResepTerbitUntukUi(Pemeriksaan $pemeriksaan, Obat $obat, User $oleh): Resep
{
    return app(ResepService::class)->buatDenganItem($pemeriksaan, [payloadUjiResepUi($obat)], $oleh);
}

test('dokter pemilik dapat membuka form ubah resep diterbitkan', function () {
    [$pemeriksaan, $user] = setupPemeriksaanUntukResepUi();
    $obat = buatObatResepUi();
    $resep = buatResepTerbitUntukUi($pemeriksaan, $obat, $user);

    $this->actingAs($user)->get(route('resep.edit', $resep))
        ->assertOk()
        ->assertSee('Paracetamol');
});

test('dokter lain tidak dapat mengubah resep', function () {
    [$pemeriksaan, $user] = setupPemeriksaanUntukResepUi();
    $obat = buatObatResepUi();
    $resep = buatResepTerbitUntukUi($pemeriksaan, $obat, $user);
    $dokterLain = Dokter::factory()->create();
    $userLain = penggunaDenganIzin(['dasbor', 'erm.resep'], ['dokter_id' => $dokterLain->id]);

    $this->actingAs($userLain)->get(route('resep.edit', $resep))->assertForbidden();
    $this->actingAs($userLain)->put(route('resep.update', $resep), [
        'pemeriksaan_id' => $pemeriksaan->id,
        'items' => [payloadUjiResepUi($obat, 3)],
    ])->assertForbidden();
    $this->actingAs($userLain)->post(route('resep.batalkan', $resep), ['alasan' => 'Salah dosis'])
        ->assertForbidden();

    expect($resep->fresh()->status)->toBe('diterbitkan')
        ->and($resep->fresh()->resepItem->first()->jumlah)->toBe('10.000');
});

test('update resep meneruskan item baru ke layanan', function () {
    [$pemeriksaan, $user] = setupPemeriksaanUntukResepUi();
    $obat = buatObatResepUi();
    $obatBaru = Obat::create([
        'kode' => 'OBT-002',
        'nama' => 'Ibuprofen',
        'kategori_obat_id' => $obat->kategori_obat_id,
        'satuan_id' => $obat->satuan_id,
        'golongan' => 'bebas_terbatas',
        'aktif' => true,
    ]);
    $resep = buatResepTerbitUntukUi($pemeriksaan, $obat, $user);

    $this->actingAs($user)->put(route('resep.update', $resep), [
        'pemeriksaan_id' => $pemeriksaan->id,
        'items' => [payloadUjiResepUi($obatBaru, 5)],
    ])->assertRedirect(route('resep.show', $resep));

    expect($resep->fresh()->resepItem)->toHaveCount(1)
        ->and($resep->fresh()->resepItem->first()->obat_id)->toBe($obatBaru->id);
});

test('ubah resep ditolak pada pemeriksaan terkunci', function () {
    [$pemeriksaan, $user] = setupPemeriksaanUntukResepUi();
    $obat = buatObatResepUi();
    $resep = buatResepTerbitUntukUi($pemeriksaan, $obat, $user);
    $pemeriksaan->update(['dikunci' => true]);

    $this->actingAs($user)->get(route('resep.edit', $resep))->assertForbidden();
    $this->actingAs($user)->put(route('resep.update', $resep), [
        'pemeriksaan_id' => $pemeriksaan->id,
        'items' => [payloadUjiResepUi($obat, 3)],
    ])->assertForbidden();
    $this->actingAs($user)->post(route('resep.batalkan', $resep), ['alasan' => 'Salah dosis'])
        ->assertForbidden();

    expect($resep->fresh()->status)->toBe('diterbitkan');
});

test('batalkan resep dokter menyimpan alasan dan kembali ke daftar', function () {
    [$pemeriksaan, $user] = setupPemeriksaanUntukResepUi();
    $obat = buatObatResepUi();
    $resep = buatResepTerbitUntukUi($pemeriksaan, $obat, $user);

    $this->actingAs($user)->post(route('resep.batalkan', $resep), ['alasan' => 'Salah dosis'])
        ->assertRedirect(route('resep.index'));

    expect($resep->fresh()->status)->toBe('batal')
        ->and($resep->fresh()->catatan)->toBe('Salah dosis');
});

test('show resep menampilkan pesan sukses dan galat', function () {
    [$pemeriksaan, $user] = setupPemeriksaanUntukResepUi();
    $obat = buatObatResepUi();
    $resep = buatResepTerbitUntukUi($pemeriksaan, $obat, $user);

    $this->actingAs($user)->withSession(['sukses' => 'Resep diperbarui.'])
        ->get(route('resep.show', $resep))
        ->assertOk()
        ->assertSee('Resep diperbarui.');

});

test('show resep menampilkan galat dari percobaan batalkan yang gagal', function () {
    [$pemeriksaan, $user] = setupPemeriksaanUntukResepUi();
    $obat = buatObatResepUi();
    $resep = buatResepTerbitUntukUi($pemeriksaan, $obat, $user);
    $resep->update(['status' => 'divalidasi']);

    $this->actingAs($user)
        ->followingRedirects()
        ->from(route('resep.show', $resep))
        ->post(route('resep.batalkan', $resep), ['alasan' => 'Salah dosis'])
        ->assertOk()
        ->assertSee('Resep berstatus divalidasi tidak dapat dibatalkan.');
});

test('pemilik melihat tombol ubah dan batalkan hanya pada resep diterbitkan', function () {
    [$pemeriksaan, $user] = setupPemeriksaanUntukResepUi();
    $obat = buatObatResepUi();
    $resep = buatResepTerbitUntukUi($pemeriksaan, $obat, $user);

    $this->actingAs($user)->get(route('resep.show', $resep))
        ->assertOk()
        ->assertSee('Ubah Resep')
        ->assertSee('Batalkan Resep');

    $resep->update(['status' => 'divalidasi']);

    $this->actingAs($user)->get(route('resep.show', $resep))
        ->assertOk()
        ->assertDontSee('Ubah Resep')
        ->assertDontSee('Batalkan Resep');
});

test('pemilik tanpa izin ubah tidak melihat tombol ubah dan batalkan', function () {
    [$pemeriksaan, $user] = setupPemeriksaanUntukResepUi();
    $obat = buatObatResepUi();
    $resep = buatResepTerbitUntukUi($pemeriksaan, $obat, $user);

    $peran = Peran::create(['nama' => 'peran_'.fake()->unique()->numerify('######')]);
    HakAkses::create([
        'peran_id' => $peran->id,
        'menu_id' => buatMenu('erm.resep')->id,
        'bisa_lihat' => true,
        'bisa_tambah' => true,
        'bisa_ubah' => false,
        'bisa_hapus' => false,
    ]);
    $pemilikLt = User::factory()->create([
        'peran_id' => $peran->id,
        'dokter_id' => $pemeriksaan->dokter_id,
    ]);

    $this->actingAs($pemilikLt)->get(route('resep.show', $resep))
        ->assertOk()
        ->assertDontSee('Ubah Resep')
        ->assertDontSee('Batalkan Resep');
});

test('show resep batal menampilkan alasan dan tanpa tautan cetak', function () {
    [$pemeriksaan, $user] = setupPemeriksaanUntukResepUi();
    $obat = buatObatResepUi();
    $resep = buatResepTerbitUntukUi($pemeriksaan, $obat, $user);
    $resep->update(['status' => 'batal', 'catatan' => 'Salah dosis, diganti resep baru']);

    $this->actingAs($user)->get(route('resep.show', $resep))
        ->assertOk()
        ->assertSee('Salah dosis, diganti resep baru')
        ->assertDontSee('Cetak Resep');
});

test('form soap menampilkan modal resep dengan panel entri dan tabel item', function () {
    [$pemeriksaan, , $dokter] = setupPemeriksaanUntukResepUi();
    $obat = buatObatResepUi();
    $user = penggunaDenganIzin(['dasbor', 'erm.pemeriksaan', 'erm.resep'], ['dokter_id' => $dokter->id]);

    $this->actingAs($user)->get(route('pemeriksaan.edit', $pemeriksaan))
        ->assertOk()
        ->assertSee('id="modal-resep"', false)
        ->assertDontSee('data-bs-target="#modal-list-obat"', false)
        ->assertSee('Preset Signa')
        ->assertSee('Nama Racikan')
        ->assertSee('Tambah Bahan')
        ->assertSee('Tambahkan')
        ->assertSee('Copy Riwayat e-Resep')
        ->assertSee($obat->nama);
});

test('endpoint daftar obat mengembalikan stok dan menopang pencarian serta paging', function () {
    [, $user] = setupPemeriksaanUntukResepUi();
    $obat = buatObatResepUi();
    $obat->update(['zat_aktif' => 'Parasetamol']);
    StokBatch::create([
        'obat_id' => $obat->id, 'nomor_bets' => 'VALID',
        'tanggal_kedaluwarsa' => today()->addMonth(), 'jumlah_masuk' => 7.5, 'jumlah_sisa' => 7.5,
    ]);
    $obatLain = Obat::create([
        'kode' => 'OBT-002', 'nama' => 'Ibuprofen',
        'kategori_obat_id' => $obat->kategori_obat_id, 'satuan_id' => $obat->satuan_id,
        'golongan' => 'bebas_terbatas', 'aktif' => true,
    ]);
    $obatKetiga = Obat::create([
        'kode' => 'OBT-003', 'nama' => 'Amoxicillin',
        'kategori_obat_id' => $obat->kategori_obat_id, 'satuan_id' => $obat->satuan_id,
        'golongan' => 'keras', 'aktif' => true,
    ]);
    unset($obatLain, $obatKetiga);

    for ($i = 4; $i <= 11; $i++) {
        Obat::create([
            'kode' => sprintf('OBT-%03d', $i), 'nama' => 'Obat Tambahan '.$i,
            'kategori_obat_id' => $obat->kategori_obat_id, 'satuan_id' => $obat->satuan_id,
            'golongan' => 'bebas', 'aktif' => true,
        ]);
    }

    $respons = $this->actingAs($user)->getJson(route('resep.obat', ['q' => 'paracetamol']))
        ->assertOk()
        ->assertJsonPath('total', 1)
        ->assertJsonPath('data.0.kode', 'OBT-001')
        ->assertJsonPath('data.0.zat_aktif', 'Parasetamol')
        ->assertJsonPath('data.0.stok_label', '7.5 tablet');

    expect($respons->json('data.0.stok'))->toBe(7.5);

    $this->actingAs($user)->getJson(route('resep.obat', ['per_page' => 10, 'page' => 2]))
        ->assertOk()
        ->assertJsonPath('total', 11)
        ->assertJsonPath('last_page', 2)
        ->assertJsonCount(1, 'data');
});

test('endpoint daftar obat menolak pengguna hanya lihat', function () {
    $user = penggunaHanyaLihat('erm.resep');

    $this->actingAs($user)->getJson(route('resep.obat'))->assertForbidden();
});

test('form soap menampilkan modal daftar obat untuk pemilih obat', function () {
    [$pemeriksaan, , $dokter] = setupPemeriksaanUntukResepUi();
    buatObatResepUi();
    $user = penggunaDenganIzin(['dasbor', 'erm.pemeriksaan', 'erm.resep'], ['dokter_id' => $dokter->id]);

    $this->actingAs($user)->get(route('pemeriksaan.edit', $pemeriksaan))
        ->assertOk()
        ->assertSee('id="modal-list-obat"', false)
        ->assertSee('List Obat')
        ->assertSee('Zat Aktif');
});

test('form soap dokter lain tidak menampilkan modal resep', function () {
    [$pemeriksaan] = setupPemeriksaanUntukResepUi();
    $dokterLain = Dokter::factory()->create();
    $userLain = penggunaDenganIzin(['dasbor', 'erm.pemeriksaan', 'erm.resep'], ['dokter_id' => $dokterLain->id]);

    $this->actingAs($userLain)->get(route('pemeriksaan.edit', $pemeriksaan))
        ->assertOk()
        ->assertDontSee('id="modal-resep"', false);
});

test('simpan resep dari modal form soap meneruskan modal untuk dibuka ulang saat galat', function () {
    [$pemeriksaan, , $dokter] = setupPemeriksaanUntukResepUi();
    $obat = buatObatResepUi();
    $user = penggunaDenganIzin(['dasbor', 'erm.pemeriksaan', 'erm.resep'], ['dokter_id' => $dokter->id]);

    $this->actingAs($user)
        ->from(route('pemeriksaan.edit', $pemeriksaan))
        ->post(route('resep.store'), [
            'pemeriksaan_id' => $pemeriksaan->id,
            'modal' => 'modal-resep',
            'items' => [[
                'jenis' => 'reguler', 'obat_id' => $obat->id, 'jumlah' => 1,
                'dosis' => 1, 'satuan_dosis' => 'tablet',
                'periode' => 1, 'satuan_periode' => 'hari', 'kode_rute' => 'PO', 'lama_hari' => 1,
            ]],
        ])
        ->assertRedirect(route('pemeriksaan.edit', $pemeriksaan))
        ->assertSessionHasErrors('items.0.frekuensi');

    expect(old('modal'))->toBe('modal-resep');

    expect(Resep::count())->toBe(0);
});

test('store resep menerima dosis dan satuan dosis kosong', function () {
    [$pemeriksaan, $user] = setupPemeriksaanUntukResepUi();
    $obat = buatObatResepUi();

    $this->actingAs($user)->post(route('resep.store'), [
        'pemeriksaan_id' => $pemeriksaan->id,
        'items' => [
            [
                'jenis' => 'reguler', 'obat_id' => $obat->id, 'jumlah' => 2,
                'frekuensi' => 3, 'periode' => 1, 'satuan_periode' => 'hari', 'kode_rute' => 'PO', 'lama_hari' => 5,
                'aturan_tambahan' => 'sesudah makan',
            ],
            [
                'jenis' => 'reguler', 'obat_id' => $obat->id, 'jumlah' => 1,
                'dosis' => 1,
                'frekuensi' => 2, 'periode' => 1, 'satuan_periode' => 'hari', 'kode_rute' => 'PO', 'lama_hari' => 3,
            ],
        ],
    ])->assertRedirect(route('resep.show', Resep::first()));

    $items = Resep::firstOrFail()->fresh()->resepItem;

    expect($items)->toHaveCount(2)
        ->and($items[0]->dosis)->toBeNull()
        ->and($items[0]->satuan_dosis)->toBeNull()
        ->and($items[0]->aturan_pakai)->toContain('sesudah makan')
        ->and($items[1]->dosis)->toBe('1.000')
        ->and($items[1]->satuan_dosis)->toBeNull()
        ->and($items[1]->aturan_pakai)->not->toContain('Dosis');
});

test('e-resep via AJAX membalas JSON 201 dan tanpa item membalas 422', function () {
    [$pemeriksaan, $user] = setupPemeriksaanUntukResepUi();
    $obat = buatObatResepUi();

    $this->actingAs($user)
        ->postJson(route('resep.store'), [
            'pemeriksaan_id' => $pemeriksaan->id,
            'items' => [payloadUjiResepUi($obat)],
        ])
        ->assertCreated()
        ->assertJsonPath('pesan', 'Resep dibuat.')
        ->assertJsonStructure(['pesan', 'id'])
        ->assertJsonPath('id', Resep::firstOrFail()->id);

    $this->actingAs($user)
        ->postJson(route('resep.store'), [
            'pemeriksaan_id' => $pemeriksaan->id,
            'items' => [],
        ])
        ->assertUnprocessable();
});

test('pratinjau resep hanya menampilkan resep pemeriksaan ini', function () {
    [$pemeriksaan, $user] = setupPemeriksaanUntukResepUi();
    $obat = buatObatResepUi();
    $resep = buatResepTerbitUntukUi($pemeriksaan, $obat, $user);

    // kunjungan lain (pasien sama) punya resep lebih baru: tidak boleh ikut
    $kunjunganLain = Kunjungan::factory()->create(['pasien_id' => $pemeriksaan->kunjungan->pasien_id]);
    $pemeriksaanLain = Pemeriksaan::factory()->create([
        'kunjungan_id' => $kunjunganLain->id,
        'poli_id' => $pemeriksaan->poli_id,
        'dokter_id' => $pemeriksaan->dokter_id,
    ]);
    buatResepTerbitUntukUi($pemeriksaanLain, $obat, $user);

    $this->actingAs($user)->getJson(route('resep.pratinjau', ['pemeriksaan_id' => $pemeriksaan->id]))
        ->assertOk()
        ->assertJsonPath('no_resep', $resep->no_resep)
        ->assertJsonPath('items.0.nama_obat', 'Paracetamol');
});

test('pratinjau resep mengabaikan resep batal', function () {
    [$pemeriksaan, $user] = setupPemeriksaanUntukResepUi();
    $obat = buatObatResepUi();
    $resepValid = buatResepTerbitUntukUi($pemeriksaan, $obat, $user);
    // resep batal dibuat langsung: service kini menolak resep kedua saat resep aktif ada
    $resepBatal = Resep::factory()->create([
        'pemeriksaan_id' => $pemeriksaan->id,
        'dokter_id' => $pemeriksaan->dokter_id,
        'status' => 'batal',
    ]);

    // batal terbaru -> pratinjau mengembalikan resep valid yang lebih lama
    $this->actingAs($user)->getJson(route('resep.pratinjau', ['pemeriksaan_id' => $pemeriksaan->id]))
        ->assertOk()
        ->assertJsonPath('no_resep', $resepValid->no_resep);

    // hanya resep batal -> kosong
    $resepValid->update(['status' => 'batal']);
    $this->actingAs($user)->getJson(route('resep.pratinjau', ['pemeriksaan_id' => $pemeriksaan->id]))
        ->assertOk()
        ->assertJsonPath('no_resep', null)
        ->assertJsonPath('items', []);
});

test('pratinjau resep kosong dan tanpa izin lihat', function () {
    [$pemeriksaan, $user] = setupPemeriksaanUntukResepUi();

    $this->actingAs($user)->getJson(route('resep.pratinjau', ['pemeriksaan_id' => $pemeriksaan->id]))
        ->assertOk()
        ->assertJsonPath('no_resep', null)
        ->assertJsonPath('items', []);

    $userTanpaIzin = penggunaDenganIzin(['dasbor']);
    $this->actingAs($userTanpaIzin)->getJson(route('resep.pratinjau', ['pemeriksaan_id' => $pemeriksaan->id]))
        ->assertForbidden();
});

test('simpan kedua saat resep masih diterbitkan memperbarui resep yang sama', function () {
    [$pemeriksaan, $user] = setupPemeriksaanUntukResepUi();
    $obat = buatObatResepUi();
    $pertama = buatResepTerbitUntukUi($pemeriksaan, $obat, $user);

    $payloadUbah = payloadUjiResepUi($obat, 5);
    $this->actingAs($user)
        ->postJson(route('resep.store'), [
            'pemeriksaan_id' => $pemeriksaan->id,
            'items' => [$payloadUbah],
        ])
        ->assertCreated()
        ->assertJsonPath('id', $pertama->id);

    expect(Resep::where('pemeriksaan_id', $pemeriksaan->id)->count())->toBe(1)
        ->and((float) $pertama->fresh()->resepItem->first()->jumlah)->toBe(5.0);
});

test('simpan ditolak setelah resep divalidasi farmasi', function () {
    [$pemeriksaan, $user] = setupPemeriksaanUntukResepUi();
    $obat = buatObatResepUi();
    $resep = buatResepTerbitUntukUi($pemeriksaan, $obat, $user);
    $resep->update(['status' => 'divalidasi']);

    $this->actingAs($user)
        ->postJson(route('resep.store'), [
            'pemeriksaan_id' => $pemeriksaan->id,
            'items' => [payloadUjiResepUi($obat)],
        ])
        ->assertStatus(422)
        ->assertJsonPath('message', fn ($v) => is_string($v) && str_contains($v, 'sudah memiliki resep aktif'));

    expect(Resep::where('pemeriksaan_id', $pemeriksaan->id)->count())->toBe(1);

    // jalur biasa pun ditolak dengan error, bukan diam-diam membuat resep
    $mulai = $this->actingAs($user)->from(route('pemeriksaan.edit', $pemeriksaan))
        ->post(route('resep.store'), [
            'pemeriksaan_id' => $pemeriksaan->id,
            'modal' => 'modal-resep',
            'items' => [payloadUjiResepUi($obat)],
        ]);
    $mulai->assertRedirect(route('pemeriksaan.edit', $pemeriksaan))
        ->assertSessionHasErrors('resep');
    expect(session('errors')->first('resep'))->toContain('sudah memiliki resep aktif')
        ->and(Resep::where('pemeriksaan_id', $pemeriksaan->id)->count())->toBe(1);
});

test('resep kedua ditolak selama resep aktif masih ada dan diizinkan setelah dibatalkan', function () {
    [$pemeriksaan, $user] = setupPemeriksaanUntukResepUi();
    $obat = buatObatResepUi();
    $pertama = buatResepTerbitUntukUi($pemeriksaan, $obat, $user);

    expect(fn () => buatResepTerbitUntukUi($pemeriksaan, $obat, $user))
        ->toThrow(InvalidArgumentException::class, 'sudah memiliki resep aktif');
    expect(Resep::where('pemeriksaan_id', $pemeriksaan->id)->count())->toBe(1);

    // status divalidasi pun tetap menolak
    $pertama->update(['status' => 'divalidasi']);
    expect(fn () => buatResepTerbitUntukUi($pemeriksaan, $obat, $user))
        ->toThrow(InvalidArgumentException::class);

    // batal membuka pembuatan pengganti
    $pertama->update(['status' => 'batal']);
    $pengganti = buatResepTerbitUntukUi($pemeriksaan, $obat, $user);
    expect($pengganti->id)->not->toBe($pertama->id);
});

test('cetak resep batal menampilkan tanda batal', function () {
    [$pemeriksaan, $user] = setupPemeriksaanUntukResepUi();
    $obat = buatObatResepUi();
    $resep = buatResepTerbitUntukUi($pemeriksaan, $obat, $user);
    $resep->update(['status' => 'batal', 'catatan' => 'Salah dosis']);

    $this->actingAs($user)->get(route('resep.cetak', $resep))
        ->assertOk()
        ->assertSee('Resep ini telah dibatalkan');
});
