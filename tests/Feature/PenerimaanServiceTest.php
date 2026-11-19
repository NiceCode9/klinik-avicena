<?php

use App\Models\Apotek\MutasiStok;
use App\Models\Apotek\Penerimaan;
use App\Models\Apotek\PenerimaanDetail;
use App\Models\Apotek\StokBatch;
use App\Models\Master\Obat;
use App\Models\Master\Satuan;
use App\Models\Master\Supplier;
use App\Models\Sys\Pengaturan;
use App\Models\User;
use App\Services\Apotek\PenerimaanService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function buatObatPenerimaan(string $golongan = 'bebas', array $ganti = []): Obat
{
    return Obat::create($ganti + [
        'kode' => 'OBT-'.fake()->unique()->numerify('#####'),
        'nama' => 'Obat '.fake()->unique()->numerify('#####'),
        'satuan_id' => Satuan::create(['nama' => 'Tablet '.fake()->unique()->numerify('###')])->id,
        'golongan' => $golongan,
    ]);
}

function barisPenerimaan(Obat $obat, string $jumlah = '10', string $hargaBeli = '1000', array $ganti = []): array
{
    return $ganti + [
        'obat_id' => $obat->id,
        'nomor_bets' => 'B-'.fake()->unique()->numerify('#####'),
        'tanggal_kedaluwarsa' => today()->addYear()->toDateString(),
        'jumlah' => $jumlah,
        'harga_beli' => $hargaBeli,
    ];
}

function dataPenerimaan(Supplier $supplier, array $detail, array $ganti = []): array
{
    return $ganti + [
        'no_faktur' => 'F-'.fake()->unique()->numerify('######'),
        'supplier_id' => $supplier->id,
        'tanggal_faktur' => today()->toDateString(),
        'tanggal_terima' => today()->toDateString(),
        'detail' => $detail,
    ];
}

test('faktur, detail, batch, dan mutasi tersimpan dalam satu transaksi', function () {
    $supplier = Supplier::create(['nama' => 'PT Farma']);
    $obatA = buatObatPenerimaan();
    $obatB = buatObatPenerimaan();
    $oleh = User::factory()->create();

    $penerimaan = app(PenerimaanService::class)->simpan(dataPenerimaan($supplier, [
        barisPenerimaan($obatA, '10', '10000'),
        barisPenerimaan($obatB, '5', '2000'),
    ]), $oleh);

    expect($penerimaan->total)->toBe('110000.00')
        ->and($penerimaan->penerima_id)->toBe($oleh->id)
        ->and($penerimaan->penerimaanDetail)->toHaveCount(2);

    $batchA = StokBatch::where('obat_id', $obatA->id)->sole();

    expect($batchA->jumlah_masuk)->toBe('10.00')
        ->and($batchA->jumlah_sisa)->toBe('10.00')
        ->and($batchA->harga_beli)->toBe('10000.00');

    $mutasi = MutasiStok::where('stok_batch_id', $batchA->id)->sole();

    expect($mutasi->jenis_mutasi)->toBe('penerimaan')
        ->and($mutasi->jumlah)->toBe('10.00')
        ->and($mutasi->saldo_setelah)->toBe('10.00')
        ->and($mutasi->referensi_tipe)->toBe('apt_penerimaan_detail')
        ->and($mutasi->referensi_id)->toBe($batchA->penerimaan_detail_id)
        ->and($mutasi->dibuat_oleh)->toBe($oleh->id);
});

test('faktur ganda untuk supplier yang sama ditolak', function () {
    $supplier = Supplier::create(['nama' => 'PT Farma']);
    $lain = Supplier::create(['nama' => 'PT Lain']);
    $obat = buatObatPenerimaan();
    $oleh = User::factory()->create();

    $data = dataPenerimaan($supplier, [barisPenerimaan($obat)], ['no_faktur' => 'F-001']);
    app(PenerimaanService::class)->simpan($data, $oleh);

    expect(fn () => app(PenerimaanService::class)->simpan($data, $oleh))
        ->toThrow(InvalidArgumentException::class);

    $dataLain = dataPenerimaan($lain, [barisPenerimaan($obat)], ['no_faktur' => 'F-001']);
    app(PenerimaanService::class)->simpan($dataLain, $oleh);

    expect(Penerimaan::count())->toBe(2);
});

test('satu detail gagal membatalkan seluruh transaksi', function () {
    $supplier = Supplier::create(['nama' => 'PT Farma']);
    $obat = buatObatPenerimaan();
    $oleh = User::factory()->create();

    $data = dataPenerimaan($supplier, [
        barisPenerimaan($obat),
        barisPenerimaan($obat, '2', '1000', [
            'tanggal_kedaluwarsa' => today()->subDay()->toDateString(),
        ]),
    ]);

    expect(fn () => app(PenerimaanService::class)->simpan($data, $oleh))
        ->toThrow(InvalidArgumentException::class);

    expect(Penerimaan::count())->toBe(0)
        ->and(PenerimaanDetail::count())->toBe(0)
        ->and(StokBatch::count())->toBe(0)
        ->and(MutasiStok::count())->toBe(0);
});

test('kedaluwarsa di masa lalu ditolak', function () {
    $supplier = Supplier::create(['nama' => 'PT Farma']);
    $obat = buatObatPenerimaan();
    $oleh = User::factory()->create();

    $data = dataPenerimaan($supplier, [
        barisPenerimaan($obat, '1', '1000', [
            'tanggal_kedaluwarsa' => today()->subDay()->toDateString(),
        ]),
    ]);

    expect(fn () => app(PenerimaanService::class)->simpan($data, $oleh))
        ->toThrow(InvalidArgumentException::class);

    expect(Penerimaan::count())->toBe(0);
});

test('harga jual batch memakai ppn faktur bila diisi', function () {
    Pengaturan::create(['kunci' => 'margin_bebas', 'nilai' => '10']);

    $supplier = Supplier::create(['nama' => 'PT Farma']);
    $obat = buatObatPenerimaan();
    $oleh = User::factory()->create();

    $data = dataPenerimaan($supplier, [barisPenerimaan($obat, '2', '10000')], ['ppn_persen' => '11']);
    $penerimaan = app(PenerimaanService::class)->simpan($data, $oleh);

    $batch = StokBatch::where('obat_id', $obat->id)->sole();

    expect($batch->harga_jual)->toBe('12210.00')
        ->and($penerimaan->total)->toBe('22200.00');
});

test('ppn kosong berarti hna sudah termasuk ppn', function () {
    Pengaturan::create(['kunci' => 'margin_bebas', 'nilai' => '10']);

    $supplier = Supplier::create(['nama' => 'PT Farma']);
    $obat = buatObatPenerimaan();
    $oleh = User::factory()->create();

    $data = dataPenerimaan($supplier, [barisPenerimaan($obat, '2', '10000')], ['ppn_persen' => '']);
    $penerimaan = app(PenerimaanService::class)->simpan($data, $oleh);

    $batch = StokBatch::where('obat_id', $obat->id)->sole();

    expect($batch->harga_jual)->toBe('11000.00')
        ->and($penerimaan->total)->toBe('20000.00');
});

test('margin harga jual mengikuti golongan obat', function () {
    Pengaturan::create(['kunci' => 'margin_bebas', 'nilai' => '10']);
    Pengaturan::create(['kunci' => 'margin_keras', 'nilai' => '20']);

    $supplier = Supplier::create(['nama' => 'PT Farma']);
    $bebas = buatObatPenerimaan('bebas');
    $keras = buatObatPenerimaan('keras');
    $oleh = User::factory()->create();

    app(PenerimaanService::class)->simpan(dataPenerimaan($supplier, [
        barisPenerimaan($bebas, '1', '1000'),
        barisPenerimaan($keras, '1', '1000'),
    ]), $oleh);

    expect(StokBatch::where('obat_id', $bebas->id)->sole()->harga_jual)->toBe('1100.00')
        ->and(StokBatch::where('obat_id', $keras->id)->sole()->harga_jual)->toBe('1200.00');
});

test('harga batch tidak berubah setelah pengaturan margin diubah', function () {
    Pengaturan::create(['kunci' => 'margin_bebas', 'nilai' => '10']);

    $supplier = Supplier::create(['nama' => 'PT Farma']);
    $obat = buatObatPenerimaan();
    $oleh = User::factory()->create();

    app(PenerimaanService::class)->simpan(dataPenerimaan($supplier, [
        barisPenerimaan($obat, '1', '1000'),
    ]), $oleh);

    $batch = StokBatch::where('obat_id', $obat->id)->sole();

    Pengaturan::where('kunci', 'margin_bebas')->update(['nilai' => '50']);

    expect($batch->fresh()->harga_jual)->toBe('1100.00');
});

test('harga jual tidak dibulatkan ke rupiah penuh', function () {
    Pengaturan::create(['kunci' => 'margin_bebas', 'nilai' => '10']);

    $supplier = Supplier::create(['nama' => 'PT Farma']);
    $obat = buatObatPenerimaan();
    $oleh = User::factory()->create();

    app(PenerimaanService::class)->simpan(dataPenerimaan($supplier, [
        barisPenerimaan($obat, '1', '1122.33'),
    ]), $oleh);

    expect(StokBatch::where('obat_id', $obat->id)->sole()->harga_jual)->toBe('1234.56');
});
