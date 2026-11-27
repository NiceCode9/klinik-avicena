<?php

use App\Events\ResepDiserahkan;
use App\Models\Apotek\MutasiStok;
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
use App\Services\Apotek\RacikanService;
use App\Services\Apotek\ResepApotekService;
use App\Services\Apotek\StokService;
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

function setupRacikanApotek(): array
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

function buatObatRacikan(string $nama, ?string $margin = '20.00'): Obat
{
    $kategori = KategoriObat::firstOrCreate(['nama' => 'Umum']);
    $satuan = Satuan::firstOrCreate(['nama' => 'tablet']);

    return Obat::create([
        'kode' => 'OBT-'.Str::upper(Str::random(6)),
        'nama' => $nama,
        'kategori_obat_id' => $kategori->id,
        'satuan_id' => $satuan->id,
        'golongan' => 'bebas',
        'margin_persen' => $margin,
        'aktif' => true,
    ]);
}

function buatBatchRacikan(Obat $obat, string $jumlah, string $hna, ?string $ppn = null, ?string $kedaluwarsa = null): StokBatch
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

function buatResepRacikan(Pemeriksaan $pemeriksaan, User $oleh, array $items): Resep
{
    $resep = app(ResepService::class)->buatResep($pemeriksaan, $oleh);

    foreach ($items as $item) {
        app(ResepService::class)->tambahItem($resep, $item + ['jenis' => 'racikan'], $oleh);
    }

    $resep->update(['status' => 'divalidasi']);

    return $resep->fresh(['resepItem.resepRacikanBahan.obat', 'resepItem.obat']);
}

function buatResepCampuran(Pemeriksaan $pemeriksaan, User $oleh, array $reguler, array $racikan): Resep
{
    $resep = app(ResepService::class)->buatResep($pemeriksaan, $oleh);

    foreach ($reguler as $item) {
        app(ResepService::class)->tambahItem($resep, $item + ['jenis' => 'reguler'], $oleh);
    }

    foreach ($racikan as $item) {
        app(ResepService::class)->tambahItem($resep, $item + ['jenis' => 'racikan'], $oleh);
    }

    $resep->update(['status' => 'divalidasi']);

    return $resep->fresh([
        'resepItem.obat',
        'resepItem.resepRacikanBahan.obat',
        'resepItem.pengeluaranResep',
    ]);
}

function tagihanFarmasiRacikan(Resep $resep): Tagihan
{
    return Tagihan::where('kunjungan_id', $resep->pemeriksaan->kunjungan_id)
        ->where('jenis', 'farmasi')
        ->firstOrFail();
}

test('selesai diracik memotong semua bahan dan mencatat batch', function () {
    [$pemeriksaan, $user] = setupRacikanApotek();
    $obatA = buatObatRacikan('Paracetamol', '20.00');
    $obatB = buatObatRacikan('CTM', '25.00');
    $batchA = buatBatchRacikan($obatA, '10', '10000', '10');
    $batchB = buatBatchRacikan($obatB, '10', '8000');
    Pengaturan::updateOrCreate(['kunci' => 'biaya_jasa_racik'], ['nilai' => '5000']);
    $resep = buatResepRacikan($pemeriksaan, $user, [[
        'nama_racikan' => 'Puyer',
        'jumlah' => 10,
        'bahan' => [
            ['obat_id' => $obatA->id, 'jumlah_bahan' => 3, 'satuan_id' => $obatA->satuan_id],
            ['obat_id' => $obatB->id, 'jumlah_bahan' => 2, 'satuan_id' => $obatB->satuan_id],
        ],
    ]]);
    $item = $resep->resepItem->first();

    $hasil = app(RacikanService::class)->selesaiDiracik($resep, $user);

    expect($hasil->status)->toBe('diracik')
        ->and((float) $batchA->fresh()->jumlah_sisa)->toBe(7.0)
        ->and((float) $batchB->fresh()->jumlah_sisa)->toBe(8.0)
        ->and(PengeluaranResep::count())->toBe(2)
        ->and(MutasiStok::where('jenis_mutasi', 'racikan')->count())->toBe(2);

    $keluar = PengeluaranResep::orderBy('id')->get();
    $mutasi = MutasiStok::where('jenis_mutasi', 'racikan')->first();

    expect((float) $keluar[0]->harga_jual_satuan)->toBe(13200.0)
        ->and((float) $keluar[1]->harga_jual_satuan)->toBe(10000.0)
        ->and($keluar[0]->resep_item_id)->toBe($item->id)
        ->and($mutasi->referensi_tipe)->toBe('erm_resep_item')
        ->and($mutasi->referensi_id)->toBe($item->id);

    expect((float) $item->fresh()->harga_satuan)->toBe(5960.0)
        ->and((float) $item->fresh()->biaya_jasa_racik)->toBe(5000.0);
});

test('satu bahan kurang membatalkan seluruh peracikan', function () {
    [$pemeriksaan, $user] = setupRacikanApotek();
    $obatA = buatObatRacikan('Paracetamol');
    $obatB = buatObatRacikan('CTM');
    $batchA = buatBatchRacikan($obatA, '10', '10000');
    $batchB = buatBatchRacikan($obatB, '1', '8000');
    $resep = buatResepRacikan($pemeriksaan, $user, [[
        'nama_racikan' => 'Puyer',
        'jumlah' => 10,
        'bahan' => [
            ['obat_id' => $obatA->id, 'jumlah_bahan' => 3, 'satuan_id' => $obatA->satuan_id],
            ['obat_id' => $obatB->id, 'jumlah_bahan' => 2, 'satuan_id' => $obatB->satuan_id],
        ],
    ]]);

    expect(fn () => app(RacikanService::class)->selesaiDiracik($resep, $user))
        ->toThrow(StokTidakCukupException::class);

    expect((float) $batchA->fresh()->jumlah_sisa)->toBe(10.0)
        ->and((float) $batchB->fresh()->jumlah_sisa)->toBe(1.0)
        ->and(PengeluaranResep::count())->toBe(0)
        ->and(MutasiStok::where('jenis_mutasi', 'racikan')->count())->toBe(0)
        ->and($resep->fresh()->status)->toBe('divalidasi')
        ->and((float) $resep->fresh()->resepItem->first()->harga_satuan)->toBe(0.0);
});

test('margin kosong menolak peracikan sebelum stok terpotong', function () {
    [$pemeriksaan, $user] = setupRacikanApotek();
    $obatA = buatObatRacikan('Paracetamol');
    $obatB = buatObatRacikan('CTM', null);
    $batchA = buatBatchRacikan($obatA, '10', '10000');
    $batchB = buatBatchRacikan($obatB, '10', '8000');
    $resep = buatResepRacikan($pemeriksaan, $user, [[
        'nama_racikan' => 'Puyer',
        'jumlah' => 10,
        'bahan' => [
            ['obat_id' => $obatA->id, 'jumlah_bahan' => 3, 'satuan_id' => $obatA->satuan_id],
            ['obat_id' => $obatB->id, 'jumlah_bahan' => 2, 'satuan_id' => $obatB->satuan_id],
        ],
    ]]);

    expect(fn () => app(RacikanService::class)->selesaiDiracik($resep, $user))
        ->toThrow(InvalidArgumentException::class, 'Margin obat');

    expect((float) $batchA->fresh()->jumlah_sisa)->toBe(10.0)
        ->and((float) $batchB->fresh()->jumlah_sisa)->toBe(10.0)
        ->and(PengeluaranResep::count())->toBe(0)
        ->and($resep->fresh()->status)->toBe('divalidasi');
});

test('dua item racikan rollback total saat bahan item kedua kurang', function () {
    [$pemeriksaan, $user] = setupRacikanApotek();
    $obatA = buatObatRacikan('Paracetamol');
    $obatB = buatObatRacikan('CTM');
    $batchA = buatBatchRacikan($obatA, '10', '10000');
    $batchB = buatBatchRacikan($obatB, '1', '8000');
    $resep = buatResepRacikan($pemeriksaan, $user, [
        [
            'nama_racikan' => 'Puyer A',
            'jumlah' => 5,
            'bahan' => [['obat_id' => $obatA->id, 'jumlah_bahan' => 2, 'satuan_id' => $obatA->satuan_id]],
        ],
        [
            'nama_racikan' => 'Puyer B',
            'jumlah' => 5,
            'bahan' => [['obat_id' => $obatB->id, 'jumlah_bahan' => 2, 'satuan_id' => $obatB->satuan_id]],
        ],
    ]);

    expect(fn () => app(RacikanService::class)->selesaiDiracik($resep, $user))
        ->toThrow(StokTidakCukupException::class);

    expect((float) $batchA->fresh()->jumlah_sisa)->toBe(10.0)
        ->and((float) $batchB->fresh()->jumlah_sisa)->toBe(1.0)
        ->and(PengeluaranResep::count())->toBe(0)
        ->and(MutasiStok::where('jenis_mutasi', 'racikan')->count())->toBe(0)
        ->and($resep->fresh()->status)->toBe('divalidasi');
});

test('selesai diracik menolak resep tanpa racikan dan status salah', function () {
    [$pemeriksaan, $user] = setupRacikanApotek();
    $obat = buatObatRacikan('Paracetamol');
    $batch = buatBatchRacikan($obat, '10', '10000');

    $reguler = app(ResepService::class)->buatResep($pemeriksaan, $user);
    app(ResepService::class)->tambahItem($reguler, [
        'jenis' => 'reguler',
        'obat_id' => $obat->id,
        'jumlah' => 1,
    ], $user);
    $reguler->update(['status' => 'divalidasi']);

    expect(fn () => app(RacikanService::class)->selesaiDiracik($reguler, $user))
        ->toThrow(InvalidArgumentException::class, 'tidak memiliki item racikan');

    $racikan = buatResepRacikan($pemeriksaan, $user, [[
        'nama_racikan' => 'Puyer',
        'jumlah' => 1,
        'bahan' => [['obat_id' => $obat->id, 'jumlah_bahan' => 1, 'satuan_id' => $obat->satuan_id]],
    ]]);
    $racikan->update(['status' => 'diterbitkan']);

    expect(fn () => app(RacikanService::class)->selesaiDiracik($racikan, $user))
        ->toThrow(InvalidArgumentException::class);

    expect((float) $batch->fresh()->jumlah_sisa)->toBe(10.0)
        ->and(PengeluaranResep::count())->toBe(0);
});

test('selesai diracik menolak racikan tanpa bahan', function () {
    [$pemeriksaan, $user] = setupRacikanApotek();
    $obat = buatObatRacikan('Paracetamol');
    $batch = buatBatchRacikan($obat, '10', '10000');
    $resep = app(ResepService::class)->buatResep($pemeriksaan, $user);
    ResepItem::create([
        'resep_id' => $resep->id,
        'jenis' => 'racikan',
        'nama_racikan' => 'Tanpa Bahan',
        'jumlah' => 1,
        'harga_satuan' => 0,
        'biaya_jasa_racik' => 0,
    ]);
    $resep->update(['status' => 'divalidasi']);

    expect(fn () => app(RacikanService::class)->selesaiDiracik($resep, $user))
        ->toThrow(InvalidArgumentException::class, 'minimal satu bahan');

    expect((float) $batch->fresh()->jumlah_sisa)->toBe(10.0)
        ->and(PengeluaranResep::count())->toBe(0);
});

test('penyerahan racikan menagih subtotal batch dan jasa racik flat tanpa embalase', function () {
    [$pemeriksaan, $user] = setupRacikanApotek();
    $obatA = buatObatRacikan('Paracetamol', '20.00');
    $obatB = buatObatRacikan('CTM', '25.00');
    buatBatchRacikan($obatA, '2', '10000', '10', today()->addMonth()->toDateString());
    buatBatchRacikan($obatA, '5', '11111.11', null, today()->addMonths(2)->toDateString());
    buatBatchRacikan($obatB, '10', '8000');
    Pengaturan::updateOrCreate(['kunci' => 'embalase'], ['nilai' => '500']);
    Pengaturan::updateOrCreate(['kunci' => 'biaya_jasa_racik'], ['nilai' => '5000']);
    $resep = buatResepRacikan($pemeriksaan, $user, [[
        'nama_racikan' => 'Puyer',
        'jumlah' => 10,
        'bahan' => [
            ['obat_id' => $obatA->id, 'jumlah_bahan' => 3, 'satuan_id' => $obatA->satuan_id],
            ['obat_id' => $obatB->id, 'jumlah_bahan' => 2, 'satuan_id' => $obatB->satuan_id],
        ],
    ]]);
    app(RacikanService::class)->selesaiDiracik($resep, $user);

    Event::fake([ResepDiserahkan::class]);
    app(ResepApotekService::class)->serahkan($resep->fresh(), $user);

    $detail = tagihanFarmasiRacikan($resep)->tagihanDetail;
    $obatLine = $detail->firstWhere('komponen', 'obat');
    $jasaLine = $detail->firstWhere('komponen', 'jasa_racik');

    expect($resep->fresh()->status)->toBe('diserahkan')
        ->and((float) $obatLine->subtotal)->toBe(59733.33)
        ->and((float) $obatLine->jumlah)->toBe(1.0)
        ->and((float) $jasaLine->harga_satuan)->toBe(5000.0)
        ->and((float) $jasaLine->jumlah)->toBe(1.0)
        ->and($detail->where('komponen', 'embalase'))->toHaveCount(0)
        ->and((float) $resep->fresh()->resepItem->first()->harga_satuan)->toBe(5973.33);

    Event::assertDispatchedTimes(ResepDiserahkan::class, 1);
    Event::assertDispatched(ResepDiserahkan::class, fn ($event) => count($event->pengeluaran) === 3);
});

test('resep campuran memotong racikan saat diracik dan reguler saat diserahkan', function () {
    [$pemeriksaan, $user] = setupRacikanApotek();
    $obatA = buatObatRacikan('Paracetamol');
    $obatC = buatObatRacikan('Amoxicillin');
    $batchA = buatBatchRacikan($obatA, '10', '10000');
    $batchC = buatBatchRacikan($obatC, '10', '12000');
    Pengaturan::updateOrCreate(['kunci' => 'embalase'], ['nilai' => '500']);
    Pengaturan::updateOrCreate(['kunci' => 'biaya_jasa_racik'], ['nilai' => '5000']);
    $resep = buatResepCampuran($pemeriksaan, $user, [
        ['obat_id' => $obatC->id, 'jumlah' => 2],
    ], [[
        'nama_racikan' => 'Puyer',
        'jumlah' => 10,
        'bahan' => [['obat_id' => $obatA->id, 'jumlah_bahan' => 3, 'satuan_id' => $obatA->satuan_id]],
    ]]);

    app(RacikanService::class)->selesaiDiracik($resep, $user);

    expect((float) $batchA->fresh()->jumlah_sisa)->toBe(7.0)
        ->and((float) $batchC->fresh()->jumlah_sisa)->toBe(10.0)
        ->and($resep->fresh()->status)->toBe('diracik');

    app(ResepApotekService::class)->serahkan($resep->fresh(), $user);

    $detail = tagihanFarmasiRacikan($resep)->tagihanDetail;

    expect((float) $batchC->fresh()->jumlah_sisa)->toBe(8.0)
        ->and($resep->fresh()->status)->toBe('diserahkan')
        ->and($detail->where('komponen', 'obat'))->toHaveCount(2)
        ->and($detail->where('komponen', 'jasa_racik'))->toHaveCount(1)
        ->and($detail->where('komponen', 'embalase'))->toHaveCount(1);
});

test('serahkan gagal pada reguler tidak menggandakan pengeluaran racikan saat retry', function () {
    [$pemeriksaan, $user] = setupRacikanApotek();
    $obatA = buatObatRacikan('Paracetamol');
    $obatC = buatObatRacikan('Amoxicillin');
    buatBatchRacikan($obatA, '10', '10000');
    buatBatchRacikan($obatC, '1', '12000');
    $resep = buatResepCampuran($pemeriksaan, $user, [
        ['obat_id' => $obatC->id, 'jumlah' => 2],
    ], [[
        'nama_racikan' => 'Puyer',
        'jumlah' => 10,
        'bahan' => [['obat_id' => $obatA->id, 'jumlah_bahan' => 3, 'satuan_id' => $obatA->satuan_id]],
    ]]);
    app(RacikanService::class)->selesaiDiracik($resep, $user);
    $itemRacikan = $resep->fresh()->resepItem->firstWhere('jenis', 'racikan');
    $jumlahPengeluaranRacikan = $itemRacikan->pengeluaranResep()->count();

    expect(fn () => app(ResepApotekService::class)->serahkan($resep->fresh(), $user))
        ->toThrow(StokTidakCukupException::class);

    expect($resep->fresh()->status)->toBe('diracik')
        ->and($itemRacikan->pengeluaranResep()->count())->toBe($jumlahPengeluaranRacikan)
        ->and(Tagihan::count())->toBe(0);

    buatBatchRacikan($obatC, '5', '12000');
    app(ResepApotekService::class)->serahkan($resep->fresh(), $user);

    expect($resep->fresh()->status)->toBe('diserahkan')
        ->and($itemRacikan->pengeluaranResep()->count())->toBe($jumlahPengeluaranRacikan);
});

test('serahkan menolak racikan yang belum selesai diracik', function () {
    [$pemeriksaan, $user] = setupRacikanApotek();
    $obat = buatObatRacikan('Paracetamol');
    buatBatchRacikan($obat, '10', '10000');
    $resep = buatResepRacikan($pemeriksaan, $user, [[
        'nama_racikan' => 'Puyer',
        'jumlah' => 10,
        'bahan' => [['obat_id' => $obat->id, 'jumlah_bahan' => 3, 'satuan_id' => $obat->satuan_id]],
    ]]);

    expect(fn () => app(ResepApotekService::class)->serahkan($resep, $user))
        ->toThrow(InvalidArgumentException::class, 'Racikan belum dikonfirmasi selesai diracik.');

    expect((float) StokBatch::first()->jumlah_sisa)->toBe(10.0)
        ->and(PengeluaranResep::count())->toBe(0);
});

test('jasa racik flat per item tidak berubah oleh jumlah bungkus', function () {
    [$pemeriksaan, $user] = setupRacikanApotek();
    $obat = buatObatRacikan('Paracetamol');
    buatBatchRacikan($obat, '100', '10000');
    Pengaturan::updateOrCreate(['kunci' => 'biaya_jasa_racik'], ['nilai' => '5000']);
    $resep = buatResepRacikan($pemeriksaan, $user, [
        [
            'nama_racikan' => 'Puyer Kecil',
            'jumlah' => 5,
            'bahan' => [['obat_id' => $obat->id, 'jumlah_bahan' => 1, 'satuan_id' => $obat->satuan_id]],
        ],
        [
            'nama_racikan' => 'Puyer Besar',
            'jumlah' => 20,
            'bahan' => [['obat_id' => $obat->id, 'jumlah_bahan' => 1, 'satuan_id' => $obat->satuan_id]],
        ],
    ]);

    app(RacikanService::class)->selesaiDiracik($resep, $user);
    app(ResepApotekService::class)->serahkan($resep->fresh(), $user);

    $jasa = tagihanFarmasiRacikan($resep)->tagihanDetail->where('komponen', 'jasa_racik');

    expect($jasa)->toHaveCount(2)
        ->and((float) $jasa->sum('subtotal'))->toBe(10000.0)
        ->and($jasa->every(fn ($baris) => (float) $baris->jumlah === 1.0 && (float) $baris->harga_satuan === 5000.0))->toBeTrue()
        ->and($resep->fresh()->resepItem->every(fn ($item) => (float) $item->biaya_jasa_racik === 5000.0))->toBeTrue();
});

test('perubahan pengaturan dan margin tidak mengubah resep racikan lama', function () {
    [$pemeriksaan, $user] = setupRacikanApotek();
    $obat = buatObatRacikan('Paracetamol', '20.00');
    buatBatchRacikan($obat, '10', '10000', '10');
    Pengaturan::updateOrCreate(['kunci' => 'biaya_jasa_racik'], ['nilai' => '5000']);
    Pengaturan::updateOrCreate(['kunci' => 'embalase'], ['nilai' => '500']);
    $resep = buatResepRacikan($pemeriksaan, $user, [[
        'nama_racikan' => 'Puyer',
        'jumlah' => 10,
        'bahan' => [['obat_id' => $obat->id, 'jumlah_bahan' => 3, 'satuan_id' => $obat->satuan_id]],
    ]]);
    app(RacikanService::class)->selesaiDiracik($resep, $user);
    app(ResepApotekService::class)->serahkan($resep->fresh(), $user);
    $item = $resep->fresh()->resepItem->first();
    $detail = tagihanFarmasiRacikan($resep)->tagihanDetail;

    $obat->update(['margin_persen' => '50.00']);
    Pengaturan::updateOrCreate(['kunci' => 'biaya_jasa_racik'], ['nilai' => '9999']);
    Pengaturan::updateOrCreate(['kunci' => 'embalase'], ['nilai' => '9999']);

    expect((float) PengeluaranResep::first()->harga_jual_satuan)->toBe(13200.0)
        ->and((float) $item->fresh()->harga_satuan)->toBe(3960.0)
        ->and((float) $item->fresh()->biaya_jasa_racik)->toBe(5000.0)
        ->and((float) $detail->firstWhere('komponen', 'obat')->subtotal)->toBe(39600.0)
        ->and((float) $detail->firstWhere('komponen', 'jasa_racik')->subtotal)->toBe(5000.0);
});

test('biaya jasa racik kosong menghasilkan snapshot dan baris tagihan nol', function () {
    [$pemeriksaan, $user] = setupRacikanApotek();
    $obat = buatObatRacikan('Paracetamol');
    buatBatchRacikan($obat, '10', '10000');
    $resep = buatResepRacikan($pemeriksaan, $user, [[
        'nama_racikan' => 'Puyer',
        'jumlah' => 10,
        'bahan' => [['obat_id' => $obat->id, 'jumlah_bahan' => 3, 'satuan_id' => $obat->satuan_id]],
    ]]);

    app(RacikanService::class)->selesaiDiracik($resep, $user);
    app(ResepApotekService::class)->serahkan($resep->fresh(), $user);

    $jasa = tagihanFarmasiRacikan($resep)->tagihanDetail->firstWhere('komponen', 'jasa_racik');

    expect((float) $resep->fresh()->resepItem->first()->biaya_jasa_racik)->toBe(0.0)
        ->and($jasa)->not->toBeNull()
        ->and((float) $jasa->harga_satuan)->toBe(0.0)
        ->and((float) $jasa->subtotal)->toBe(0.0);
});

test('resep campuran hanya memberi embalase pada item reguler', function () {
    [$pemeriksaan, $user] = setupRacikanApotek();
    $obatA = buatObatRacikan('Paracetamol');
    $obatB = buatObatRacikan('CTM');
    buatBatchRacikan($obatA, '10', '10000');
    buatBatchRacikan($obatB, '10', '10000');
    Pengaturan::updateOrCreate(['kunci' => 'embalase'], ['nilai' => '500']);
    Pengaturan::updateOrCreate(['kunci' => 'biaya_jasa_racik'], ['nilai' => '5000']);
    $resep = buatResepCampuran($pemeriksaan, $user, [
        ['obat_id' => $obatA->id, 'jumlah' => 1],
    ], [[
        'nama_racikan' => 'Puyer',
        'jumlah' => 10,
        'bahan' => [['obat_id' => $obatB->id, 'jumlah_bahan' => 1, 'satuan_id' => $obatB->satuan_id]],
    ]]);

    app(RacikanService::class)->selesaiDiracik($resep, $user);
    app(ResepApotekService::class)->serahkan($resep->fresh(), $user);

    $detail = tagihanFarmasiRacikan($resep)->tagihanDetail;

    expect($detail->where('komponen', 'embalase'))->toHaveCount(1)
        ->and($detail->where('komponen', 'jasa_racik'))->toHaveCount(1)
        ->and($detail->where('komponen', 'obat'))->toHaveCount(2);
});

test('obat yang sama di reguler dan racikan dipotong berurutan tanpa dobel', function () {
    [$pemeriksaan, $user] = setupRacikanApotek();
    $obat = buatObatRacikan('Paracetamol');
    $batch = buatBatchRacikan($obat, '11', '10000');
    $resep = buatResepCampuran($pemeriksaan, $user, [
        ['obat_id' => $obat->id, 'jumlah' => 5],
    ], [[
        'nama_racikan' => 'Puyer',
        'jumlah' => 10,
        'bahan' => [['obat_id' => $obat->id, 'jumlah_bahan' => 6, 'satuan_id' => $obat->satuan_id]],
    ]]);
    $resep->update(['status' => 'diterbitkan']);

    app(ResepApotekService::class)->validasi($resep->fresh(), $user);

    expect($resep->fresh()->status)->toBe('divalidasi');

    app(RacikanService::class)->selesaiDiracik($resep->fresh(), $user);

    expect((float) $batch->fresh()->jumlah_sisa)->toBe(5.0);

    app(ResepApotekService::class)->serahkan($resep->fresh(), $user);

    $detail = tagihanFarmasiRacikan($resep)->tagihanDetail;

    expect((float) $batch->fresh()->jumlah_sisa)->toBe(0.0)
        ->and($resep->fresh()->status)->toBe('diserahkan')
        ->and($detail->where('komponen', 'obat'))->toHaveCount(2)
        ->and($detail->where('komponen', 'jasa_racik'))->toHaveCount(1)
        ->and($detail->where('komponen', 'embalase'))->toHaveCount(1);
});
