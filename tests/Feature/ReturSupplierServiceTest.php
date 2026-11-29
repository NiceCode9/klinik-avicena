<?php

use App\Models\Apotek\MutasiStok;
use App\Models\Apotek\Penerimaan;
use App\Models\Apotek\PenerimaanDetail;
use App\Models\Apotek\ReturSupplier;
use App\Models\Apotek\StokBatch;
use App\Models\Master\KategoriObat;
use App\Models\Master\Obat;
use App\Models\Master\Satuan;
use App\Models\Master\Supplier;
use App\Models\Sys\LogAktivitas;
use App\Models\User;
use App\Services\Apotek\ReturSupplierService;
use App\Services\Apotek\StokService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function buatObatRetur(): Obat
{
    $kategori = KategoriObat::firstOrCreate(['nama' => 'Umum']);
    $satuan = Satuan::firstOrCreate(['nama' => 'tablet']);

    return Obat::create([
        'kode' => 'OBT-'.Str::upper(Str::random(6)),
        'nama' => 'Paracetamol',
        'kategori_obat_id' => $kategori->id,
        'satuan_id' => $satuan->id,
        'golongan' => 'bebas',
        'aktif' => true,
    ]);
}

function buatPenerimaanRetur(): Penerimaan
{
    $supplier = Supplier::firstOrCreate(['nama' => 'Supplier Uji']);

    return Penerimaan::create([
        'no_faktur' => 'F-'.Str::upper(Str::random(8)),
        'supplier_id' => $supplier->id,
        'tanggal_faktur' => today(),
        'tanggal_terima' => today(),
        'total' => '0',
    ]);
}

function buatBatchRetur(Penerimaan $penerimaan, Obat $obat, string $jumlah, ?string $kedaluwarsa = null): StokBatch
{
    $detail = PenerimaanDetail::create([
        'penerimaan_id' => $penerimaan->id,
        'obat_id' => $obat->id,
        'nomor_bets' => 'B-'.Str::upper(Str::random(6)),
        'tanggal_kedaluwarsa' => $kedaluwarsa ?? today()->addYear()->toDateString(),
        'jumlah' => $jumlah,
        'harga_beli' => '10000',
    ]);

    return app(StokService::class)->tambahBatch($detail);
}

function dataRetur(Penerimaan $penerimaan, array $detail, array $ganti = []): array
{
    return $ganti + [
        'penerimaan_id' => $penerimaan->id,
        'alasan' => 'rusak',
        'tanggal' => today()->toDateString(),
        'detail' => $detail,
    ];
}

test('simpan membuat draf tanpa memotong stok dan mencatat nomor serta detail', function () {
    $user = User::factory()->create();
    $penerimaan = buatPenerimaanRetur();
    $obat = buatObatRetur();
    $batch = buatBatchRetur($penerimaan, $obat, '10');

    $retur = app(ReturSupplierService::class)->simpan(dataRetur($penerimaan, [
        ['stok_batch_id' => $batch->id, 'jumlah' => '3'],
    ]), $user);

    expect($retur->status)->toBe('draf')
        ->and($retur->penerimaan_id)->toBe($penerimaan->id)
        ->and($retur->supplier_id)->toBe($penerimaan->supplier_id)
        ->and($retur->no_retur)->toMatch('/^RS-\d{8}-\d{4}$/')
        ->and($retur->returSupplierDetail()->count())->toBe(1)
        ->and((float) $batch->fresh()->jumlah_sisa)->toBe(10.0)
        ->and(MutasiStok::where('jenis_mutasi', 'retur_supplier')->count())->toBe(0)
        ->and(LogAktivitas::where('aksi', 'tambah_retur_supplier')->where('data_id', $retur->id)->exists())->toBeTrue();
});

test('draf menolak jumlah melebihi sisa batch', function () {
    $user = User::factory()->create();
    $penerimaan = buatPenerimaanRetur();
    $obat = buatObatRetur();
    $batch = buatBatchRetur($penerimaan, $obat, '5');

    expect(fn () => app(ReturSupplierService::class)->simpan(dataRetur($penerimaan, [
        ['stok_batch_id' => $batch->id, 'jumlah' => '6'],
    ]), $user))->toThrow(InvalidArgumentException::class, 'melebihi sisa');

    expect(ReturSupplier::count())->toBe(0);
});

test('batch dari faktur lain ditolak', function () {
    $user = User::factory()->create();
    $fakturA = buatPenerimaanRetur();
    $fakturB = buatPenerimaanRetur();
    $obat = buatObatRetur();
    $batchB = buatBatchRetur($fakturB, $obat, '10');

    expect(fn () => app(ReturSupplierService::class)->simpan(dataRetur($fakturA, [
        ['stok_batch_id' => $batchB->id, 'jumlah' => '1'],
    ]), $user))->toThrow(InvalidArgumentException::class, 'faktur');

    expect(ReturSupplier::count())->toBe(0);
});

test('batch yang sama dua kali di satu retur ditolak', function () {
    $user = User::factory()->create();
    $penerimaan = buatPenerimaanRetur();
    $obat = buatObatRetur();
    $batch = buatBatchRetur($penerimaan, $obat, '10');

    expect(fn () => app(ReturSupplierService::class)->simpan(dataRetur($penerimaan, [
        ['stok_batch_id' => $batch->id, 'jumlah' => '1'],
        ['stok_batch_id' => $batch->id, 'jumlah' => '2'],
    ]), $user))->toThrow(InvalidArgumentException::class, 'sama');

    expect(ReturSupplier::count())->toBe(0);
});

test('detail kosong atau jumlah nol ditolak', function () {
    $user = User::factory()->create();
    $penerimaan = buatPenerimaanRetur();
    $obat = buatObatRetur();
    $batch = buatBatchRetur($penerimaan, $obat, '10');

    expect(fn () => app(ReturSupplierService::class)->simpan(dataRetur($penerimaan, [
        ['stok_batch_id' => $batch->id, 'jumlah' => '0'],
    ]), $user))->toThrow(InvalidArgumentException::class);

    expect(ReturSupplier::count())->toBe(0);
});

test('dua draf di hari yang sama mendapat nomor berurutan', function () {
    $user = User::factory()->create();
    $penerimaan = buatPenerimaanRetur();
    $obat = buatObatRetur();
    $batch = buatBatchRetur($penerimaan, $obat, '10');

    $pertama = app(ReturSupplierService::class)->simpan(dataRetur($penerimaan, [
        ['stok_batch_id' => $batch->id, 'jumlah' => '1'],
    ]), $user);
    $kedua = app(ReturSupplierService::class)->simpan(dataRetur($penerimaan, [
        ['stok_batch_id' => $batch->id, 'jumlah' => '2'],
    ]), $user);

    expect($pertama->no_retur)->toMatch('/^RS-\d{8}-0001$/')
        ->and($kedua->no_retur)->toMatch('/^RS-\d{8}-0002$/');
});
