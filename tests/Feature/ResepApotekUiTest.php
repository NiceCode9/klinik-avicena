<?php

use App\Models\Apotek\Penerimaan;
use App\Models\Apotek\PenerimaanDetail;
use App\Models\Apotek\StokBatch;
use App\Models\Billing\Tagihan;
use App\Models\Erm\Pemeriksaan;
use App\Models\Erm\Resep;
use App\Models\Master\Dokter;
use App\Models\Master\KategoriObat;
use App\Models\Master\Obat;
use App\Models\Master\Pasien;
use App\Models\Master\Poli;
use App\Models\Master\Satuan;
use App\Models\Master\Supplier;
use App\Models\Sys\Pengaturan;
use App\Models\User;
use App\Services\Apotek\ResepApotekService;
use App\Services\Apotek\StokService;
use App\Services\Erm\PemeriksaanService;
use App\Services\Erm\ResepService;
use App\Services\Registrasi\AntreanService;
use App\Services\Registrasi\KunjunganService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
});

function setupResepApotekUi(): array
{
    $poli = Poli::factory()->create(['kode' => 'INT', 'nama' => 'Poli Penyakit Dalam', 'aktif' => true]);
    $pasien = Pasien::factory()->create();
    $dokter = Dokter::factory()->create(['poli_id' => $poli->id, 'no_sip' => 'SIP-123']);
    $dokterUser = penggunaDenganIzin(['dasbor', 'erm.resep'], ['dokter_id' => $dokter->id]);
    $apoteker = penggunaDenganIzin(['dasbor', 'apotek.resep']);
    $kunjungan = app(KunjunganService::class)->buatKunjunganPoli($pasien, $poli, $dokter, $dokterUser);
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
    ], $dokterUser);
    $kunjungan->refresh();
    $antrean->refresh();
    app(AntreanService::class)->panggil($antrean);
    $antrean->refresh();
    $pemeriksaan = app(PemeriksaanService::class)->mulai($antrean, $dokter, $dokterUser);

    return [$pemeriksaan, $apoteker, $dokterUser];
}

function buatObatApotekUi(?string $margin = '20.00'): Obat
{
    $kategori = KategoriObat::firstOrCreate(['nama' => 'Umum']);
    $satuan = Satuan::firstOrCreate(['nama' => 'tablet']);

    return Obat::create([
        'kode' => 'OBT-'.Str::upper(Str::random(6)),
        'nama' => 'Paracetamol',
        'kategori_obat_id' => $kategori->id,
        'satuan_id' => $satuan->id,
        'golongan' => 'bebas',
        'margin_persen' => $margin,
        'aktif' => true,
    ]);
}

function buatBatchApotekUi(Obat $obat, string $jumlah, string $hna, ?string $ppn = null, ?string $kedaluwarsa = null): StokBatch
{
    $supplier = Supplier::firstOrCreate(['nama' => 'Supplier Uji']);
    $penerimaan = Penerimaan::create([
        'no_faktur' => 'F-'.Str::upper(Str::random(8)),
        'supplier_id' => $supplier->id,
        'tanggal_faktur' => today(),
        'tanggal_terima' => today(),
        'ppn_persen' => $ppn,
        'total' => '0',
    ]);
    $detail = PenerimaanDetail::create([
        'penerimaan_id' => $penerimaan->id,
        'obat_id' => $obat->id,
        'nomor_bets' => 'B-'.Str::upper(Str::random(6)),
        'tanggal_kedaluwarsa' => $kedaluwarsa ?? today()->addYear()->toDateString(),
        'jumlah' => $jumlah,
        'harga_beli' => $hna,
    ]);

    return app(StokService::class)->tambahBatch($detail);
}

function buatResepApotekUi(Pemeriksaan $pemeriksaan, User $oleh, array $items): Resep
{
    $resep = app(ResepService::class)->buatResep($pemeriksaan, $oleh);

    foreach ($items as $item) {
        app(ResepService::class)->tambahItem($resep, $item + ['jenis' => 'reguler'], $oleh);
    }

    return $resep->fresh(['resepItem.obat']);
}

test('index menampilkan resep menunggu dan menyembunyikan yang sudah diserahkan', function () {
    [$pemeriksaan, $apoteker, $dokterUser] = setupResepApotekUi();
    $obat = buatObatApotekUi();
    $menunggu = buatResepApotekUi($pemeriksaan, $dokterUser, [['obat_id' => $obat->id, 'jumlah' => 1]]);
    $selesai = buatResepApotekUi($pemeriksaan, $dokterUser, [['obat_id' => $obat->id, 'jumlah' => 1]]);
    $selesai->update(['status' => 'diserahkan']);

    $this->actingAs($apoteker)
        ->get(route('apotek-resep.index'))
        ->assertOk()
        ->assertSee($menunggu->no_resep)
        ->assertDontSee($selesai->no_resep);
});

test('show menampilkan tombol validasi dan status stok', function () {
    [$pemeriksaan, $apoteker, $dokterUser] = setupResepApotekUi();
    $obat = buatObatApotekUi();
    buatBatchApotekUi($obat, '5', '10000');
    $resep = buatResepApotekUi($pemeriksaan, $dokterUser, [['obat_id' => $obat->id, 'jumlah' => 10]]);

    $this->actingAs($apoteker)
        ->get(route('apotek-resep.show', $resep))
        ->assertOk()
        ->assertSee('Validasi Resep')
        ->assertSee('Kurang');
});

test('validasi lewat HTTP mengubah status', function () {
    [$pemeriksaan, $apoteker, $dokterUser] = setupResepApotekUi();
    $obat = buatObatApotekUi();
    buatBatchApotekUi($obat, '10', '10000');
    $resep = buatResepApotekUi($pemeriksaan, $dokterUser, [['obat_id' => $obat->id, 'jumlah' => 10]]);

    $this->actingAs($apoteker)
        ->post(route('apotek-resep.validasi', $resep))
        ->assertRedirect(route('apotek-resep.show', $resep))
        ->assertSessionHas('sukses');

    expect($resep->fresh()->status)->toBe('divalidasi')
        ->and($resep->fresh()->apoteker_id)->toBe($apoteker->id);
});

test('serahkan lewat HTTP membuat tagihan dan mengubah status', function () {
    [$pemeriksaan, $apoteker, $dokterUser] = setupResepApotekUi();
    $obat = buatObatApotekUi();
    buatBatchApotekUi($obat, '10', '10000');
    $resep = buatResepApotekUi($pemeriksaan, $dokterUser, [['obat_id' => $obat->id, 'jumlah' => 10]]);
    app(ResepApotekService::class)->validasi($resep, $apoteker);

    $this->actingAs($apoteker)
        ->post(route('apotek-resep.serahkan', $resep))
        ->assertRedirect(route('apotek-resep.show', $resep))
        ->assertSessionHas('sukses');

    expect($resep->fresh()->status)->toBe('diserahkan')
        ->and(Tagihan::where('kunjungan_id', $pemeriksaan->kunjungan_id)->where('jenis', 'farmasi')->exists())->toBeTrue();
});

test('pengguna hanya lihat tidak melihat tombol aksi dan tidak bisa memvalidasi', function () {
    [$pemeriksaan, $apoteker, $dokterUser] = setupResepApotekUi();
    $obat = buatObatApotekUi();
    buatBatchApotekUi($obat, '10', '10000');
    $resep = buatResepApotekUi($pemeriksaan, $dokterUser, [['obat_id' => $obat->id, 'jumlah' => 10]]);
    $hanyaLihat = penggunaHanyaLihat('apotek.resep');

    $this->actingAs($hanyaLihat)
        ->get(route('apotek-resep.show', $resep))
        ->assertOk()
        ->assertDontSee('Validasi Resep');

    app(ResepApotekService::class)->validasi($resep, $apoteker);

    $this->actingAs($hanyaLihat)
        ->get(route('apotek-resep.show', $resep))
        ->assertOk()
        ->assertDontSee('Serahkan Obat');

    $this->actingAs($hanyaLihat)->post(route('apotek-resep.validasi', $resep))->assertForbidden();
});

test('validasi stok kurang menampilkan pesan kesalahan', function () {
    [$pemeriksaan, $apoteker, $dokterUser] = setupResepApotekUi();
    $obat = buatObatApotekUi();
    buatBatchApotekUi($obat, '5', '10000');
    $resep = buatResepApotekUi($pemeriksaan, $dokterUser, [['obat_id' => $obat->id, 'jumlah' => 10]]);

    $this->actingAs($apoteker)
        ->from(route('apotek-resep.show', $resep))
        ->post(route('apotek-resep.validasi', $resep))
        ->assertRedirect(route('apotek-resep.show', $resep))
        ->assertSessionHasErrors('resep');

    expect($resep->fresh()->status)->toBe('diterbitkan');
});

test('resep racikan divalidasi, diracik, lalu diserahkan dari UI', function () {
    [$pemeriksaan, $apoteker, $dokterUser] = setupResepApotekUi();
    $obat = buatObatApotekUi();
    buatBatchApotekUi($obat, '10', '10000');
    Pengaturan::updateOrCreate(['kunci' => 'biaya_jasa_racik'], ['nilai' => '5000']);
    $resep = app(ResepService::class)->buatResep($pemeriksaan, $dokterUser);
    app(ResepService::class)->tambahItem($resep, [
        'jenis' => 'racikan',
        'nama_racikan' => 'Puyer',
        'jumlah' => 1,
        'bahan' => [['obat_id' => $obat->id, 'jumlah_bahan' => 1, 'satuan_id' => $obat->satuan_id]],
    ], $dokterUser);

    $this->actingAs($apoteker)
        ->get(route('apotek-resep.show', $resep))
        ->assertOk()
        ->assertSee('Validasi Resep')
        ->assertDontSee('tahap berikutnya');

    $this->actingAs($apoteker)->post(route('apotek-resep.validasi', $resep))
        ->assertRedirect(route('apotek-resep.show', $resep));

    $this->actingAs($apoteker)
        ->get(route('apotek-resep.show', $resep))
        ->assertSee('Selesai Diracik')
        ->assertDontSee('Serahkan Obat');

    $this->actingAs($apoteker)->post(route('apotek-resep.diracik', $resep))
        ->assertRedirect(route('apotek-resep.show', $resep))
        ->assertSessionHas('sukses');

    expect($resep->fresh()->status)->toBe('diracik');

    $this->actingAs($apoteker)
        ->get(route('apotek-resep.show', $resep))
        ->assertSee('Serahkan Obat')
        ->assertDontSee('Selesai Diracik');

    $this->actingAs($apoteker)->post(route('apotek-resep.serahkan', $resep))
        ->assertRedirect(route('apotek-resep.show', $resep));

    expect($resep->fresh()->status)->toBe('diserahkan');
});

test('show menampilkan bahan racikan dan stok agregat', function () {
    [$pemeriksaan, $apoteker, $dokterUser] = setupResepApotekUi();
    $obat = buatObatApotekUi();
    buatBatchApotekUi($obat, '10', '10000');
    $resep = app(ResepService::class)->buatResep($pemeriksaan, $dokterUser);
    app(ResepService::class)->tambahItem($resep, [
        'jenis' => 'reguler',
        'obat_id' => $obat->id,
        'jumlah' => 6,
    ], $dokterUser);
    app(ResepService::class)->tambahItem($resep, [
        'jenis' => 'racikan',
        'nama_racikan' => 'Puyer',
        'jumlah' => 1,
        'bahan' => [['obat_id' => $obat->id, 'jumlah_bahan' => 6, 'satuan_id' => $obat->satuan_id]],
    ], $dokterUser);

    $this->actingAs($apoteker)
        ->get(route('apotek-resep.show', $resep))
        ->assertOk()
        ->assertSee('Bahan racikan')
        ->assertSee('Kurang')
        ->assertDontSee('Cukup');
});

test('index menampilkan resep berstatus diracik di filter menunggu', function () {
    [$pemeriksaan, $apoteker, $dokterUser] = setupResepApotekUi();
    $obat = buatObatApotekUi();
    buatBatchApotekUi($obat, '10', '10000');
    $resep = buatResepApotekUi($pemeriksaan, $dokterUser, [['obat_id' => $obat->id, 'jumlah' => 1]]);
    $resep->update(['status' => 'diracik']);

    $this->actingAs($apoteker)
        ->get(route('apotek-resep.index'))
        ->assertOk()
        ->assertSee($resep->no_resep);
});

test('pengguna hanya lihat tidak bisa konfirmasi selesai diracik', function () {
    [$pemeriksaan, $apoteker, $dokterUser] = setupResepApotekUi();
    $obat = buatObatApotekUi();
    buatBatchApotekUi($obat, '10', '10000');
    $resep = app(ResepService::class)->buatResep($pemeriksaan, $dokterUser);
    app(ResepService::class)->tambahItem($resep, [
        'jenis' => 'racikan',
        'nama_racikan' => 'Puyer',
        'jumlah' => 1,
        'bahan' => [['obat_id' => $obat->id, 'jumlah_bahan' => 1, 'satuan_id' => $obat->satuan_id]],
    ], $dokterUser);
    app(ResepApotekService::class)->validasi($resep, $apoteker);
    $hanyaLihat = penggunaHanyaLihat('apotek.resep');

    $this->actingAs($hanyaLihat)
        ->post(route('apotek-resep.diracik', $resep))
        ->assertForbidden();
});

test('halaman detail resep farmasi menampilkan tombol batalkan validasi pada resep divalidasi', function () {
    [$pemeriksaan, $apoteker, $dokterUser] = setupResepApotekUi();
    $obat = buatObatApotekUi();
    buatBatchApotekUi($obat, '10', '10000');
    $resepDivalidasi = buatResepApotekUi($pemeriksaan, $dokterUser, [['obat_id' => $obat->id, 'jumlah' => 1]]);
    app(ResepApotekService::class)->validasi($resepDivalidasi, $apoteker);

    $this->actingAs($apoteker)
        ->get(route('apotek-resep.show', $resepDivalidasi))
        ->assertOk()
        ->assertSee('Batalkan Validasi');
});

test('batalkan validasi lewat HTTP mengembalikan status diterbitkan', function () {
    [$pemeriksaan, $apoteker, $dokterUser] = setupResepApotekUi();
    $obat = buatObatApotekUi();
    buatBatchApotekUi($obat, '10', '10000');
    $resep = buatResepApotekUi($pemeriksaan, $dokterUser, [['obat_id' => $obat->id, 'jumlah' => 1]]);
    app(ResepApotekService::class)->validasi($resep, $apoteker);

    $this->actingAs($apoteker)
        ->post(route('apotek-resep.batalkan-validasi', $resep))
        ->assertRedirect(route('apotek-resep.show', $resep))
        ->assertSessionHas('sukses');

    expect($resep->fresh()->status)->toBe('diterbitkan');
});

test('batalkan resep lewat HTTP menyimpan alasan', function () {
    [$pemeriksaan, $apoteker, $dokterUser] = setupResepApotekUi();
    $obat = buatObatApotekUi();
    buatBatchApotekUi($obat, '10', '10000');
    $resep = buatResepApotekUi($pemeriksaan, $dokterUser, [['obat_id' => $obat->id, 'jumlah' => 1]]);
    app(ResepApotekService::class)->validasi($resep, $apoteker);

    $this->actingAs($apoteker)
        ->post(route('apotek-resep.batalkan', $resep), ['alasan' => 'Stok habis'])
        ->assertRedirect(route('apotek-resep.show', $resep))
        ->assertSessionHas('sukses');

    expect($resep->fresh()->status)->toBe('batal')
        ->and($resep->fresh()->catatan)->toBe('Stok habis');
});

test('pengguna hanya lihat tidak bisa membatalkan validasi dan resep', function () {
    [$pemeriksaan, $apoteker, $dokterUser] = setupResepApotekUi();
    $obat = buatObatApotekUi();
    buatBatchApotekUi($obat, '10', '10000');
    $resep = buatResepApotekUi($pemeriksaan, $dokterUser, [['obat_id' => $obat->id, 'jumlah' => 1]]);
    app(ResepApotekService::class)->validasi($resep, $apoteker);
    $hanyaLihat = penggunaHanyaLihat('apotek.resep');

    $this->actingAs($hanyaLihat)->post(route('apotek-resep.batalkan-validasi', $resep))->assertForbidden();
    $this->actingAs($hanyaLihat)->post(route('apotek-resep.batalkan', $resep), ['alasan' => 'Salah resep'])->assertForbidden();

    expect($resep->fresh()->status)->toBe('divalidasi');
});

test('tombol batalkan validasi sembunyi bila pemeriksaan terkunci', function () {
    [$pemeriksaan, $apoteker, $dokterUser] = setupResepApotekUi();
    $obat = buatObatApotekUi();
    buatBatchApotekUi($obat, '10', '10000');
    $resep = buatResepApotekUi($pemeriksaan, $dokterUser, [['obat_id' => $obat->id, 'jumlah' => 1]]);
    app(ResepApotekService::class)->validasi($resep, $apoteker);
    $pemeriksaan->update(['dikunci' => true]);

    $this->actingAs($apoteker)
        ->get(route('apotek-resep.show', $resep))
        ->assertOk()
        ->assertDontSee('Batalkan Validasi')
        ->assertSee('Batalkan Resep');
});
