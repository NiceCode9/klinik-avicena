<?php

use App\Models\Apotek\Penerimaan;
use App\Models\Apotek\StokBatch;
use App\Models\Master\MetodeBayar;
use App\Models\Master\Obat;
use App\Models\Master\Satuan;
use App\Models\Master\Supplier;
use App\Models\User;
use App\Services\Apotek\JatuhTempoService;
use App\Services\Apotek\PembayaranSupplierService;
use App\Services\Apotek\PenerimaanService;
use App\Services\Apotek\ReturSupplierService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function buatFakturJatuhTempo(User $oleh, MetodeBayar $metode, string $noFaktur, ?string $jatuhTempo): Penerimaan
{
    $supplier = Supplier::create(['nama' => 'PT '.fake()->unique()->word()]);
    $satuan = Satuan::firstOrCreate(['nama' => 'Tablet '.fake()->unique()->numerify('###')]);
    $obat = Obat::create([
        'kode' => 'OBT-'.fake()->unique()->numerify('#####'),
        'nama' => 'Obat '.fake()->unique()->numerify('#####'),
        'satuan_id' => $satuan->id,
        'golongan' => 'bebas',
    ]);

    return app(PenerimaanService::class)->simpan([
        'no_faktur' => $noFaktur,
        'supplier_id' => $supplier->id,
        'tanggal_faktur' => '2026-11-25',
        'tanggal_terima' => '2026-11-26',
        'tanggal_jatuh_tempo' => $jatuhTempo,
        'detail' => [[
            'obat_id' => $obat->id,
            'nomor_bets' => 'B-'.fake()->unique()->numerify('#####'),
            'tanggal_kedaluwarsa' => today()->addYear()->toDateString(),
            'jumlah' => '10',
            'harga_beli' => '1000',
        ]],
    ], $oleh);
}

function bayarFakturJatuhTempo(Penerimaan $penerimaan, MetodeBayar $metode, User $oleh, string $jumlah): void
{
    app(PembayaranSupplierService::class)->bayar($penerimaan, [
        'tanggal_bayar' => '2026-11-26',
        'jumlah_bayar' => $jumlah,
        'metode_bayar_id' => $metode->id,
    ], $oleh);
}

test('jendela default memuat lewat tempo sampai tujuh hari dan mengurutkan naik', function () {
    $oleh = User::factory()->create();
    $metode = MetodeBayar::create(['nama' => 'Transfer Bank', 'aktif' => true]);

    buatFakturJatuhTempo($oleh, $metode, 'F-JT-PLUS7', today()->addDays(7)->toDateString());
    buatFakturJatuhTempo($oleh, $metode, 'F-JT-PLUS8', today()->addDays(8)->toDateString());
    buatFakturJatuhTempo($oleh, $metode, 'F-JT-LEWAT', today()->subDays(3)->toDateString());
    buatFakturJatuhTempo($oleh, $metode, 'F-JT-HARIINI', today()->toDateString());
    buatFakturJatuhTempo($oleh, $metode, 'F-JT-TANPA', null);
    $batal = buatFakturJatuhTempo($oleh, $metode, 'F-JT-BATAL', today()->addDay()->toDateString());
    app(PenerimaanService::class)->batalkan($batal, $oleh, 'Salah input');

    expect(app(JatuhTempoService::class)->daftar('belum')->map->no_faktur->all())
        ->toBe(['F-JT-LEWAT', 'F-JT-HARIINI', 'F-JT-PLUS7']);
});

test('ringkasan bucket cocok dengan isi daftar', function () {
    $oleh = User::factory()->create();
    $metode = MetodeBayar::create(['nama' => 'Transfer Bank', 'aktif' => true]);

    $lewat = buatFakturJatuhTempo($oleh, $metode, 'F-RING-LEWAT', today()->subDays(2)->toDateString());
    buatFakturJatuhTempo($oleh, $metode, 'F-RING-HARIINI', today()->toDateString());
    buatFakturJatuhTempo($oleh, $metode, 'F-RING-TUJUH', today()->addDays(3)->toDateString());

    bayarFakturJatuhTempo($lewat, $metode, $oleh, '4000');

    $daftar = app(JatuhTempoService::class)->daftar('belum');

    expect(app(JatuhTempoService::class)->ringkasan($daftar))->toBe([
        'lewat' => ['jumlah' => 1, 'total' => '6000.00'],
        'hari_ini' => ['jumlah' => 1, 'total' => '10000.00'],
        'tujuh_hari' => ['jumlah' => 1, 'total' => '10000.00'],
    ]);
});

test('teks pemberitahuan sesuai keadaan tenggat', function () {
    $oleh = User::factory()->create();
    $metode = MetodeBayar::create(['nama' => 'Transfer Bank', 'aktif' => true]);

    buatFakturJatuhTempo($oleh, $metode, 'F-PB-LEWAT', today()->subDays(3)->toDateString());
    buatFakturJatuhTempo($oleh, $metode, 'F-PB-HARIINI', today()->toDateString());
    buatFakturJatuhTempo($oleh, $metode, 'F-PB-NANTI', today()->addDays(5)->toDateString());

    $daftar = app(JatuhTempoService::class)->daftar('belum')->keyBy('no_faktur');

    expect($daftar['F-PB-LEWAT']->pemberitahuan)->toBe('Faktur ini sudah lewat jatuh tempo 3 hari')
        ->and($daftar['F-PB-LEWAT']->kelas_pemberitahuan)->toBe('danger')
        ->and($daftar['F-PB-HARIINI']->pemberitahuan)->toBe('Faktur ini jatuh tempo hari ini')
        ->and($daftar['F-PB-NANTI']->pemberitahuan)->toBe('Faktur ini akan jatuh tempo dalam 5 hari');
});

test('kredit retur yang melunasi memindahkan faktur ke daftar sudah dilunasi', function () {
    $oleh = User::factory()->create();
    $metode = MetodeBayar::create(['nama' => 'Transfer Bank', 'aktif' => true]);
    $penerimaan = buatFakturJatuhTempo($oleh, $metode, 'F-JT-KREDIT', today()->addDay()->toDateString());
    $batch = StokBatch::sole();

    $retur = app(ReturSupplierService::class)->simpan([
        'penerimaan_id' => $penerimaan->id,
        'alasan' => 'rusak',
        'tanggal' => today()->toDateString(),
        'detail' => [['stok_batch_id' => $batch->id, 'jumlah' => '10']],
    ], $oleh);
    app(ReturSupplierService::class)->kirim($retur, $oleh);
    app(ReturSupplierService::class)->terima($retur, $oleh);

    $lunas = app(JatuhTempoService::class)->daftar('lunas');

    expect(app(JatuhTempoService::class)->daftar('belum')->map->no_faktur->all())->not->toContain('F-JT-KREDIT')
        ->and($lunas->map->no_faktur->all())->toBe(['F-JT-KREDIT'])
        ->and($lunas->first()->pemberitahuan)->toBe('Sudah Dilunasi')
        ->and($lunas->first()->kelas_pemberitahuan)->toBe('success');
});

test('jendela sudah dilunasi dibatasi tiga puluh hari ke belakang', function () {
    $oleh = User::factory()->create();
    $metode = MetodeBayar::create(['nama' => 'Transfer Bank', 'aktif' => true]);

    $lama = buatFakturJatuhTempo($oleh, $metode, 'F-LUNAS-LAMA', today()->subDays(31)->toDateString());
    $baru = buatFakturJatuhTempo($oleh, $metode, 'F-LUNAS-BARU', today()->subDays(30)->toDateString());
    bayarFakturJatuhTempo($lama, $metode, $oleh, '10000');
    bayarFakturJatuhTempo($baru, $metode, $oleh, '10000');

    expect(app(JatuhTempoService::class)->daftar('lunas')->map->no_faktur->all())->toBe(['F-LUNAS-BARU']);
});
