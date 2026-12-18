<?php

use App\Events\ResepDiserahkan;
use App\Models\Apotek\Penerimaan;
use App\Models\Apotek\PenerimaanDetail;
use App\Models\Apotek\PengeluaranResep;
use App\Models\Apotek\StokBatch;
use App\Models\Billing\Tagihan;
use App\Models\Erm\Pemeriksaan;
use App\Models\Erm\Resep;
use App\Models\Erm\ResepItem;
use App\Models\Master\Dokter;
use App\Models\Master\KategoriObat;
use App\Models\Master\Obat;
use App\Models\Master\Pasien;
use App\Models\Master\Poli;
use App\Models\Master\Satuan;
use App\Models\Master\Supplier;
use App\Models\Sys\Pengaturan;
use App\Models\User;
use App\Services\Apotek\Exceptions\StokTidakCukupException;
use App\Services\Apotek\ResepApotekService;
use App\Services\Apotek\StokService;
use App\Services\Billing\TagihanService;
use App\Services\Erm\PemeriksaanService;
use App\Services\Erm\ResepService;
use App\Services\Registrasi\AntreanService;
use App\Services\Registrasi\KunjunganService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
});

function setupResepApotekService(): array
{
    $poli = Poli::factory()->create(['kode' => 'INT', 'nama' => 'Poli Penyakit Dalam', 'aktif' => true]);
    $pasien = Pasien::factory()->create();
    $dokter = Dokter::factory()->create(['poli_id' => $poli->id]);
    $user = User::factory()->create();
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

    return [$pemeriksaan, $user];
}

function buatObatApotek(?string $margin = '20.00'): Obat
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

function buatBatchApotek(Obat $obat, string $jumlah, string $hna, ?string $ppn = null, ?string $kedaluwarsa = null): StokBatch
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

function buatResepReguler(Pemeriksaan $pemeriksaan, User $oleh, array $items): Resep
{
    $resep = app(ResepService::class)->buatResep($pemeriksaan, $oleh);

    foreach ($items as $item) {
        app(ResepService::class)->tambahItem($resep, $item + ['jenis' => 'reguler'], $oleh);
    }

    return $resep->fresh(['resepItem.obat']);
}

function buatResepApotekRacikan(Pemeriksaan $pemeriksaan, User $oleh, array $items): Resep
{
    $resep = app(ResepService::class)->buatResep($pemeriksaan, $oleh);

    foreach ($items as $item) {
        app(ResepService::class)->tambahItem($resep, $item + ['jenis' => 'racikan'], $oleh);
    }

    return $resep->fresh(['resepItem.resepRacikanBahan.obat']);
}

test('stokPerItem hanya menjumlahkan batch belum kedaluwarsa', function () {
    [$pemeriksaan, $user] = setupResepApotekService();
    $obat = buatObatApotek();
    buatBatchApotek($obat, '5', '10000', null, today()->subDay()->toDateString());
    buatBatchApotek($obat, '7', '10000', null, today()->addMonth()->toDateString());

    $resep = buatResepReguler($pemeriksaan, $user, [
        ['obat_id' => $obat->id, 'jumlah' => 1],
    ]);

    $stok = app(ResepApotekService::class)->stokPerItem($resep);

    expect($stok[$obat->id])->toBe('7.000');
});

test('validasi mengubah status dan mencatat apoteker', function () {
    [$pemeriksaan, $user] = setupResepApotekService();
    $obat = buatObatApotek();
    buatBatchApotek($obat, '10', '10000');
    $resep = buatResepReguler($pemeriksaan, $user, [
        ['obat_id' => $obat->id, 'jumlah' => 10],
    ]);

    $hasil = app(ResepApotekService::class)->validasi($resep, $user);

    expect($hasil->status)->toBe('divalidasi')
        ->and($hasil->apoteker_id)->toBe($user->id)
        ->and($hasil->divalidasi_pada)->not->toBeNull()
        ->and(StokBatch::first()->jumlah_sisa)->toBe('10.000');
});

test('validasi menolak stok kurang tanpa mengubah status', function () {
    [$pemeriksaan, $user] = setupResepApotekService();
    $obat = buatObatApotek();
    buatBatchApotek($obat, '5', '10000');
    $resep = buatResepReguler($pemeriksaan, $user, [
        ['obat_id' => $obat->id, 'jumlah' => 10],
    ]);

    expect(fn () => app(ResepApotekService::class)->validasi($resep, $user))
        ->toThrow(StokTidakCukupException::class);

    expect($resep->fresh()->status)->toBe('diterbitkan');
});

test('validasi menjumlahkan kebutuhan obat yang muncul di beberapa item', function () {
    [$pemeriksaan, $user] = setupResepApotekService();
    $obat = buatObatApotek();
    buatBatchApotek($obat, '8', '10000');
    $resep = buatResepReguler($pemeriksaan, $user, [
        ['obat_id' => $obat->id, 'jumlah' => 5],
        ['obat_id' => $obat->id, 'jumlah' => 5],
    ]);

    expect(fn () => app(ResepApotekService::class)->validasi($resep, $user))
        ->toThrow(StokTidakCukupException::class);

    expect($resep->fresh()->status)->toBe('diterbitkan');
});

test('validasi menolak resep tanpa item', function () {
    [$pemeriksaan, $user] = setupResepApotekService();

    $kosong = buatResepReguler($pemeriksaan, $user, []);

    expect(fn () => app(ResepApotekService::class)->validasi($kosong, $user))
        ->toThrow(InvalidArgumentException::class, 'Resep tidak memiliki item.');
});

test('validasi menerima racikan dan memeriksa stok bahan', function () {
    [$pemeriksaan, $user] = setupResepApotekService();
    $obat = buatObatApotek();
    buatBatchApotek($obat, '10', '10000');
    $resep = buatResepApotekRacikan($pemeriksaan, $user, [[
        'nama_racikan' => 'Puyer',
        'jumlah' => 10,
        'bahan' => [['obat_id' => $obat->id, 'jumlah_bahan' => 3, 'satuan_id' => $obat->satuan_id]],
    ]]);

    $hasil = app(ResepApotekService::class)->validasi($resep, $user);

    expect($hasil->status)->toBe('divalidasi')
        ->and((float) StokBatch::first()->jumlah_sisa)->toBe(10.0);
});

test('validasi menolak bahan racikan yang kurang tanpa mengubah status', function () {
    [$pemeriksaan, $user] = setupResepApotekService();
    $obat = buatObatApotek();
    buatBatchApotek($obat, '5', '10000');
    $resep = buatResepApotekRacikan($pemeriksaan, $user, [[
        'nama_racikan' => 'Puyer',
        'jumlah' => 10,
        'bahan' => [['obat_id' => $obat->id, 'jumlah_bahan' => 10, 'satuan_id' => $obat->satuan_id]],
    ]]);

    expect(fn () => app(ResepApotekService::class)->validasi($resep, $user))
        ->toThrow(StokTidakCukupException::class);

    expect($resep->fresh()->status)->toBe('diterbitkan')
        ->and((float) StokBatch::first()->jumlah_sisa)->toBe(5.0);
});

test('validasi menjumlahkan kebutuhan reguler dan bahan racikan', function () {
    [$pemeriksaan, $user] = setupResepApotekService();
    $obat = buatObatApotek();
    buatBatchApotek($obat, '10', '10000');
    $resep = app(ResepService::class)->buatResep($pemeriksaan, $user);
    app(ResepService::class)->tambahItem($resep, [
        'jenis' => 'reguler',
        'obat_id' => $obat->id,
        'jumlah' => 5,
    ], $user);
    app(ResepService::class)->tambahItem($resep, [
        'jenis' => 'racikan',
        'nama_racikan' => 'Puyer',
        'jumlah' => 10,
        'bahan' => [['obat_id' => $obat->id, 'jumlah_bahan' => 6, 'satuan_id' => $obat->satuan_id]],
    ], $user);

    expect(fn () => app(ResepApotekService::class)->validasi($resep, $user))
        ->toThrow(StokTidakCukupException::class);

    expect($resep->fresh()->status)->toBe('diterbitkan');
});

test('stokPerItem menyertakan obat bahan racikan', function () {
    [$pemeriksaan, $user] = setupResepApotekService();
    $obat = buatObatApotek();
    buatBatchApotek($obat, '7', '10000');
    $resep = buatResepApotekRacikan($pemeriksaan, $user, [[
        'nama_racikan' => 'Puyer',
        'jumlah' => 10,
        'bahan' => [['obat_id' => $obat->id, 'jumlah_bahan' => 3, 'satuan_id' => $obat->satuan_id]],
    ]]);

    expect(app(ResepApotekService::class)->stokPerItem($resep)[$obat->id])->toBe('7.000');
});

test('validasi menolak racikan tanpa bahan', function () {
    [$pemeriksaan, $user] = setupResepApotekService();
    $resep = app(ResepService::class)->buatResep($pemeriksaan, $user);
    ResepItem::create([
        'resep_id' => $resep->id,
        'jenis' => 'racikan',
        'nama_racikan' => 'Tanpa Bahan',
        'jumlah' => 1,
        'harga_satuan' => 0,
        'biaya_jasa_racik' => 0,
    ]);

    expect(fn () => app(ResepApotekService::class)->validasi($resep, $user))
        ->toThrow(InvalidArgumentException::class, 'minimal satu bahan');

    expect($resep->fresh()->status)->toBe('diterbitkan');
});

test('validasi menolak status selain diterbitkan', function () {
    [$pemeriksaan, $user] = setupResepApotekService();
    $obat = buatObatApotek();
    buatBatchApotek($obat, '10', '10000');
    $resep = buatResepReguler($pemeriksaan, $user, [
        ['obat_id' => $obat->id, 'jumlah' => 1],
    ]);
    $resep->update(['status' => 'divalidasi']);

    expect(fn () => app(ResepApotekService::class)->validasi($resep, $user))
        ->toThrow(InvalidArgumentException::class);
});

function buatResepSiapSerah(Pemeriksaan $pemeriksaan, User $oleh, array $items): Resep
{
    $resep = buatResepReguler($pemeriksaan, $oleh, $items);
    app(ResepApotekService::class)->validasi($resep, $oleh);

    return $resep->fresh(['resepItem.obat']);
}

function tagihanFarmasi(Resep $resep): Tagihan
{
    return Tagihan::where('kunjungan_id', $resep->pemeriksaan->kunjungan_id)
        ->where('jenis', 'farmasi')
        ->firstOrFail();
}

test('penyerahan memotong stok, mencatat batch, dan memakai HNA + PPN + margin', function () {
    [$pemeriksaan, $user] = setupResepApotekService();
    $obat = buatObatApotek('20.00');
    $batch = buatBatchApotek($obat, '10', '10000', '10');
    Pengaturan::updateOrCreate(['kunci' => 'embalase'], ['nilai' => '500']);
    $resep = buatResepSiapSerah($pemeriksaan, $user, [
        ['obat_id' => $obat->id, 'jumlah' => 10],
    ]);

    $pengeluaran = app(ResepApotekService::class)->serahkan($resep, $user);

    expect($pengeluaran)->toHaveCount(1)
        ->and($pengeluaran[0]->stok_batch_id)->toBe($batch->id)
        ->and((float) $pengeluaran[0]->jumlah)->toBe(10.0)
        ->and((float) $pengeluaran[0]->harga_jual_satuan)->toBe(13200.0)
        ->and((float) $batch->fresh()->jumlah_sisa)->toBe(0.0)
        ->and((float) $resep->fresh()->resepItem->first()->harga_satuan)->toBe(13200.0)
        ->and($resep->fresh()->status)->toBe('diserahkan')
        ->and($resep->fresh()->diserahkan_pada)->not->toBeNull();

    $detail = tagihanFarmasi($resep)->tagihanDetail;
    $obatLine = $detail->firstWhere('komponen', 'obat');
    $embalaseLine = $detail->firstWhere('komponen', 'embalase');

    expect((float) $obatLine->jumlah)->toBe(1.0)
        ->and((float) $obatLine->harga_satuan)->toBe(132000.0)
        ->and((float) $obatLine->subtotal)->toBe(132000.0)
        ->and((float) $embalaseLine->harga_satuan)->toBe(500.0);
});

test('stok kurang pada item kedua membatalkan seluruh penyerahan', function () {
    [$pemeriksaan, $user] = setupResepApotekService();
    $obatA = buatObatApotek();
    $obatB = buatObatApotek();
    $batchA = buatBatchApotek($obatA, '10', '10000');
    buatBatchApotek($obatB, '10', '10000');
    $resep = buatResepSiapSerah($pemeriksaan, $user, [
        ['obat_id' => $obatA->id, 'jumlah' => 10],
        ['obat_id' => $obatB->id, 'jumlah' => 10],
    ]);
    Pengaturan::updateOrCreate(['kunci' => 'uang_kopi'], ['nilai' => '1000']);
    $tagihan = app(TagihanService::class)->susunFarmasi($pemeriksaan->kunjungan);
    $jumlahDetail = $tagihan->tagihanDetail()->count();
    $total = $tagihan->fresh()->total;
    app(StokService::class)->kurangi($obatB, '5', 'resep', $obatB);
    Event::fake([ResepDiserahkan::class]);

    expect(fn () => app(ResepApotekService::class)->serahkan($resep, $user))
        ->toThrow(StokTidakCukupException::class);

    expect((float) $batchA->fresh()->jumlah_sisa)->toBe(10.0)
        ->and(PengeluaranResep::count())->toBe(0)
        ->and(tagihanFarmasi($resep)->tagihanDetail()->count())->toBe($jumlahDetail)
        ->and(tagihanFarmasi($resep)->total)->toBe($total)
        ->and($resep->fresh()->status)->toBe('divalidasi');

    Event::assertNotDispatched(ResepDiserahkan::class);
});

test('margin obat kosong menolak penyerahan sebelum stok terpotong', function () {
    [$pemeriksaan, $user] = setupResepApotekService();
    $obat = buatObatApotek(null);
    $batch = buatBatchApotek($obat, '10', '10000');
    $resep = buatResepSiapSerah($pemeriksaan, $user, [
        ['obat_id' => $obat->id, 'jumlah' => 10],
    ]);

    expect(fn () => app(ResepApotekService::class)->serahkan($resep, $user))
        ->toThrow(InvalidArgumentException::class, 'Margin obat');

    expect((float) $batch->fresh()->jumlah_sisa)->toBe(10.0)
        ->and(PengeluaranResep::count())->toBe(0)
        ->and(Tagihan::count())->toBe(0)
        ->and($resep->fresh()->status)->toBe('divalidasi');
});

test('penyerahan menolak resep yang belum divalidasi', function () {
    [$pemeriksaan, $user] = setupResepApotekService();
    $obat = buatObatApotek();
    buatBatchApotek($obat, '10', '10000');
    $resep = buatResepReguler($pemeriksaan, $user, [
        ['obat_id' => $obat->id, 'jumlah' => 10],
    ]);

    expect(fn () => app(ResepApotekService::class)->serahkan($resep, $user))
        ->toThrow(InvalidArgumentException::class);

    expect($resep->fresh()->status)->toBe('diterbitkan')
        ->and(PengeluaranResep::count())->toBe(0);
});

test('penyerahan kedua ditolak dan tidak menggandakan baris tagihan', function () {
    [$pemeriksaan, $user] = setupResepApotekService();
    $obat = buatObatApotek();
    buatBatchApotek($obat, '20', '10000');
    $resep = buatResepSiapSerah($pemeriksaan, $user, [
        ['obat_id' => $obat->id, 'jumlah' => 10],
    ]);
    app(ResepApotekService::class)->serahkan($resep, $user);
    $jumlahBaris = tagihanFarmasi($resep)->tagihanDetail()->count();

    expect(fn () => app(ResepApotekService::class)->serahkan($resep, $user))
        ->toThrow(InvalidArgumentException::class);

    expect(tagihanFarmasi($resep)->tagihanDetail()->count())->toBe($jumlahBaris)
        ->and(PengeluaranResep::count())->toBe(1);
});

test('lintas batch beda harga memakai subtotal Σ batch, bukan harga_satuan × jumlah', function () {
    [$pemeriksaan, $user] = setupResepApotekService();
    $obat = buatObatApotek('20.00');
    $batchA = buatBatchApotek($obat, '3', '10000', null, today()->addMonth()->toDateString());
    $batchB = buatBatchApotek($obat, '5', '11111.11', null, today()->addMonths(2)->toDateString());
    $resep = buatResepSiapSerah($pemeriksaan, $user, [
        ['obat_id' => $obat->id, 'jumlah' => 8],
    ]);

    app(ResepApotekService::class)->serahkan($resep, $user);

    $baris = PengeluaranResep::orderBy('id')->get();
    expect($baris)->toHaveCount(2)
        ->and($baris[0]->stok_batch_id)->toBe($batchA->id)
        ->and((float) $baris[0]->harga_jual_satuan)->toBe(12000.0)
        ->and($baris[1]->stok_batch_id)->toBe($batchB->id)
        ->and((float) $baris[1]->harga_jual_satuan)->toBe(13333.33);

    $item = $resep->fresh()->resepItem->first();
    expect((float) $item->harga_satuan)->toBe(12833.33);

    $obatLine = tagihanFarmasi($resep)->tagihanDetail->firstWhere('komponen', 'obat');
    expect((float) $obatLine->subtotal)->toBe(102666.65)
        ->and((float) $obatLine->harga_satuan)->toBe(102666.65)
        ->and((float) $obatLine->jumlah)->toBe(1.0);
});

test('embalase dibuat per item reguler', function () {
    [$pemeriksaan, $user] = setupResepApotekService();
    $obatA = buatObatApotek();
    $obatB = buatObatApotek();
    buatBatchApotek($obatA, '10', '10000');
    buatBatchApotek($obatB, '10', '10000');
    Pengaturan::updateOrCreate(['kunci' => 'embalase'], ['nilai' => '500']);
    $resep = buatResepSiapSerah($pemeriksaan, $user, [
        ['obat_id' => $obatA->id, 'jumlah' => 1],
        ['obat_id' => $obatB->id, 'jumlah' => 1],
    ]);

    app(ResepApotekService::class)->serahkan($resep, $user);

    expect(tagihanFarmasi($resep)->tagihanDetail->where('komponen', 'embalase'))->toHaveCount(2);
});

test('event ResepDiserahkan terpancar sekali dengan baris batch', function () {
    [$pemeriksaan, $user] = setupResepApotekService();
    $obat = buatObatApotek();
    buatBatchApotek($obat, '10', '10000');
    $resep = buatResepSiapSerah($pemeriksaan, $user, [
        ['obat_id' => $obat->id, 'jumlah' => 10],
    ]);
    Event::fake([ResepDiserahkan::class]);

    app(ResepApotekService::class)->serahkan($resep, $user);

    Event::assertDispatchedTimes(ResepDiserahkan::class, 1);
    Event::assertDispatched(ResepDiserahkan::class, function (ResepDiserahkan $event) use ($resep) {
        return $event->resep->id === $resep->id
            && count($event->pengeluaran) === 1
            && $event->pengeluaran[0] instanceof PengeluaranResep;
    });
});

test('perubahan margin tidak mengubah snapshot resep lama', function () {
    [$pemeriksaan, $user] = setupResepApotekService();
    $obat = buatObatApotek('20.00');
    buatBatchApotek($obat, '10', '10000');
    $resep = buatResepSiapSerah($pemeriksaan, $user, [
        ['obat_id' => $obat->id, 'jumlah' => 10],
    ]);
    app(ResepApotekService::class)->serahkan($resep, $user);

    $obat->update(['margin_persen' => '50.00']);

    expect((float) PengeluaranResep::first()->harga_jual_satuan)->toBe(12000.0)
        ->and((float) $resep->fresh()->resepItem->first()->harga_satuan)->toBe(12000.0);
});

test('kunjungan disinkronkan hanya setelah semua resep diserahkan', function () {
    [$pemeriksaan, $user] = setupResepApotekService();
    $obat = buatObatApotek();
    buatBatchApotek($obat, '20', '10000');
    $resepA = buatResepSiapSerah($pemeriksaan, $user, [
        ['obat_id' => $obat->id, 'jumlah' => 10],
    ]);
    $resepB = buatResepSiapSerah($pemeriksaan, $user, [
        ['obat_id' => $obat->id, 'jumlah' => 10],
    ]);
    $kunjungan = $pemeriksaan->kunjungan;

    app(ResepApotekService::class)->serahkan($resepA, $user);
    expect($kunjungan->fresh()->status)->toBe('diperiksa');

    app(ResepApotekService::class)->serahkan($resepB, $user);
    expect($kunjungan->fresh()->status)->toBe('farmasi');
});

test('kunjungan disinkronkan saat resep lain dibatalkan', function () {
    [$pemeriksaan, $user] = setupResepApotekService();
    $obat = buatObatApotek();
    buatBatchApotek($obat, '20', '10000');
    $resepA = buatResepSiapSerah($pemeriksaan, $user, [
        ['obat_id' => $obat->id, 'jumlah' => 10],
    ]);
    $resepB = buatResepSiapSerah($pemeriksaan, $user, [
        ['obat_id' => $obat->id, 'jumlah' => 10],
    ]);
    $resepB->update(['status' => 'batal']);
    $kunjungan = $pemeriksaan->kunjungan;

    app(ResepApotekService::class)->serahkan($resepA, $user);

    expect($kunjungan->fresh()->status)->toBe('farmasi');
});

test('batalkan validasi mengembalikan resep ke diterbitkan dan membersihkan apoteker', function () {
    [$pemeriksaan, $user] = setupResepApotekService();
    $obat = buatObatApotek();
    buatBatchApotek($obat, '10', '10000');
    $resepDivalidasi = buatResepSiapSerah($pemeriksaan, $user, [
        ['obat_id' => $obat->id, 'jumlah' => 1],
    ]);

    $hasil = app(ResepApotekService::class)->batalkanValidasi($resepDivalidasi, $user);

    expect($hasil->status)->toBe('diterbitkan')
        ->and($hasil->apoteker_id)->toBeNull()
        ->and($hasil->divalidasi_pada)->toBeNull();
});

test('batalkan validasi ditolak bila pemeriksaan sudah dikunci', function () {
    [$pemeriksaan, $user] = setupResepApotekService();
    $obat = buatObatApotek();
    buatBatchApotek($obat, '10', '10000');
    $resep = buatResepSiapSerah($pemeriksaan, $user, [
        ['obat_id' => $obat->id, 'jumlah' => 1],
    ]);
    $pemeriksaan->update(['dikunci' => true]);

    expect(fn () => app(ResepApotekService::class)->batalkanValidasi($resep, $user))
        ->toThrow(InvalidArgumentException::class, 'Pemeriksaan sudah dikunci karena tagihan lunas. Validasi tidak dapat dibatalkan.')
        ->and($resep->fresh()->status)->toBe('divalidasi');
});

test('batal farmasi dari divalidasi menyimpan alasan', function () {
    [$pemeriksaan, $user] = setupResepApotekService();
    $obat = buatObatApotek();
    buatBatchApotek($obat, '10', '10000');
    $resepDivalidasi = buatResepSiapSerah($pemeriksaan, $user, [
        ['obat_id' => $obat->id, 'jumlah' => 1],
    ]);

    $hasil = app(ResepApotekService::class)->batalkan($resepDivalidasi, $user, 'Stok habis, resep diganti');

    expect($hasil->status)->toBe('batal')
        ->and($hasil->catatan)->toBe('Stok habis, resep diganti');
});

test('batal farmasi ditolak dari diracik dan diserahkan', function () {
    [$pemeriksaan, $user] = setupResepApotekService();
    $obat = buatObatApotek();
    buatBatchApotek($obat, '10', '10000');
    $resep = buatResepSiapSerah($pemeriksaan, $user, [
        ['obat_id' => $obat->id, 'jumlah' => 1],
    ]);

    $resep->update(['status' => 'diracik']);

    expect(fn () => app(ResepApotekService::class)->batalkan($resep, $user, 'Salah resep'))
        ->toThrow(InvalidArgumentException::class, 'Resep berstatus diracik tidak dapat dibatalkan.');

    $resep->update(['status' => 'diserahkan']);

    expect(fn () => app(ResepApotekService::class)->batalkan($resep, $user, 'Salah resep'))
        ->toThrow(InvalidArgumentException::class, 'Resep berstatus diserahkan tidak dapat dibatalkan.')
        ->and($resep->fresh()->status)->toBe('diserahkan');
});

test('batalkan validasi ditolak dari status selain divalidasi', function () {
    [$pemeriksaan, $user] = setupResepApotekService();
    $obat = buatObatApotek();
    $resep = buatResepReguler($pemeriksaan, $user, [
        ['obat_id' => $obat->id, 'jumlah' => 1],
    ]);

    expect(fn () => app(ResepApotekService::class)->batalkanValidasi($resep, $user))
        ->toThrow(InvalidArgumentException::class, 'tidak dapat diproses')
        ->and($resep->fresh()->status)->toBe('diterbitkan');
});

test('batal farmasi dari diterbitkan menyimpan alasan', function () {
    [$pemeriksaan, $user] = setupResepApotekService();
    $obat = buatObatApotek();
    $resep = buatResepReguler($pemeriksaan, $user, [
        ['obat_id' => $obat->id, 'jumlah' => 1],
    ]);

    $hasil = app(ResepApotekService::class)->batalkan($resep, $user, 'Pasien membatalkan kunjungan');

    expect($hasil->status)->toBe('batal')
        ->and($hasil->catatan)->toBe('Pasien membatalkan kunjungan');
});
