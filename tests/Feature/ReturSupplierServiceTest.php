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
use App\Services\Apotek\Exceptions\StokTidakCukupException;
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

test('kirim retur atas faktur batal ditolak', function () {
    $user = User::factory()->create();
    $penerimaan = buatPenerimaanRetur();
    $obat = buatObatRetur();
    $batch = buatBatchRetur($penerimaan, $obat, '10');

    $retur = app(ReturSupplierService::class)->simpan(dataRetur($penerimaan, [
        ['stok_batch_id' => $batch->id, 'jumlah' => '3'],
    ]), $user);

    $penerimaan->update(['status' => 'batal']);

    expect(fn () => app(ReturSupplierService::class)->kirim($retur, $user))
        ->toThrow(InvalidArgumentException::class)
        ->and($retur->refresh()->status)->toBe('draf')
        ->and((float) $batch->fresh()->jumlah_sisa)->toBe(10.0);
});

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

test('kirim memotong stok per batch dan mencatat mutasi negatif', function () {
    $user = User::factory()->create();
    $penerimaan = buatPenerimaanRetur();
    $obat = buatObatRetur();
    $batchA = buatBatchRetur($penerimaan, $obat, '10');
    $batchB = buatBatchRetur($penerimaan, $obat, '5');
    $retur = app(ReturSupplierService::class)->simpan(dataRetur($penerimaan, [
        ['stok_batch_id' => $batchA->id, 'jumlah' => '3'],
        ['stok_batch_id' => $batchB->id, 'jumlah' => '2'],
    ]), $user);

    $retur = app(ReturSupplierService::class)->kirim($retur, $user);

    expect($retur->status)->toBe('dikirim')
        ->and((float) $batchA->fresh()->jumlah_sisa)->toBe(7.0)
        ->and((float) $batchB->fresh()->jumlah_sisa)->toBe(3.0)
        ->and(MutasiStok::where('jenis_mutasi', 'retur_supplier')->count())->toBe(2)
        ->and(MutasiStok::where('jenis_mutasi', 'retur_supplier')->where('referensi_tipe', 'apt_retur_supplier')->where('referensi_id', $retur->id)->count())->toBe(2)
        ->and((float) MutasiStok::where('stok_batch_id', $batchA->id)->where('jenis_mutasi', 'retur_supplier')->sole()->jumlah)->toBe(-3.0);
});

test('batch kedaluwarsa boleh diretur', function () {
    $user = User::factory()->create();
    $penerimaan = buatPenerimaanRetur();
    $obat = buatObatRetur();
    $batch = buatBatchRetur($penerimaan, $obat, '10', today()->subDay()->toDateString());
    $retur = app(ReturSupplierService::class)->simpan(dataRetur($penerimaan, [
        ['stok_batch_id' => $batch->id, 'jumlah' => '4'],
    ], ['alasan' => 'kedaluwarsa']), $user);

    app(ReturSupplierService::class)->kirim($retur, $user);

    expect((float) $batch->fresh()->jumlah_sisa)->toBe(6.0)
        ->and(MutasiStok::where('stok_batch_id', $batch->id)->where('jenis_mutasi', 'retur_supplier')->exists())->toBeTrue();
});

test('kirim menolak bila sisa batch berubah sejak draf', function () {
    $user = User::factory()->create();
    $penerimaan = buatPenerimaanRetur();
    $obat = buatObatRetur();
    $batch = buatBatchRetur($penerimaan, $obat, '5');
    $retur = app(ReturSupplierService::class)->simpan(dataRetur($penerimaan, [
        ['stok_batch_id' => $batch->id, 'jumlah' => '5'],
    ]), $user);

    $batch->update(['jumlah_sisa' => '2']);

    expect(fn () => app(ReturSupplierService::class)->kirim($retur, $user))
        ->toThrow(StokTidakCukupException::class);

    expect($retur->fresh()->status)->toBe('draf')
        ->and((float) $batch->fresh()->jumlah_sisa)->toBe(2.0)
        ->and(MutasiStok::where('jenis_mutasi', 'retur_supplier')->count())->toBe(0);
});

test('kirim gagal pada baris kedua membatalkan semua potongan', function () {
    $user = User::factory()->create();
    $penerimaan = buatPenerimaanRetur();
    $obat = buatObatRetur();
    $batchA = buatBatchRetur($penerimaan, $obat, '10');
    $batchB = buatBatchRetur($penerimaan, $obat, '5');
    $retur = app(ReturSupplierService::class)->simpan(dataRetur($penerimaan, [
        ['stok_batch_id' => $batchA->id, 'jumlah' => '2'],
        ['stok_batch_id' => $batchB->id, 'jumlah' => '5'],
    ]), $user);

    $batchB->update(['jumlah_sisa' => '1']);

    expect(fn () => app(ReturSupplierService::class)->kirim($retur, $user))
        ->toThrow(StokTidakCukupException::class);

    expect($retur->fresh()->status)->toBe('draf')
        ->and((float) $batchA->fresh()->jumlah_sisa)->toBe(10.0)
        ->and((float) $batchB->fresh()->jumlah_sisa)->toBe(1.0)
        ->and(MutasiStok::where('jenis_mutasi', 'retur_supplier')->count())->toBe(0);
});

test('batal dari draf tidak mengubah stok', function () {
    $user = User::factory()->create();
    $penerimaan = buatPenerimaanRetur();
    $obat = buatObatRetur();
    $batch = buatBatchRetur($penerimaan, $obat, '10');
    $retur = app(ReturSupplierService::class)->simpan(dataRetur($penerimaan, [
        ['stok_batch_id' => $batch->id, 'jumlah' => '3'],
    ]), $user);

    $retur = app(ReturSupplierService::class)->batal($retur, $user);

    expect($retur->status)->toBe('batal')
        ->and((float) $batch->fresh()->jumlah_sisa)->toBe(10.0)
        ->and(MutasiStok::where('jenis_mutasi', 'retur_supplier')->count())->toBe(0);
});

test('batal dari dikirim mengembalikan stok tepat sekali', function () {
    $user = User::factory()->create();
    $penerimaan = buatPenerimaanRetur();
    $obat = buatObatRetur();
    $batch = buatBatchRetur($penerimaan, $obat, '10');
    $retur = app(ReturSupplierService::class)->simpan(dataRetur($penerimaan, [
        ['stok_batch_id' => $batch->id, 'jumlah' => '3'],
    ]), $user);
    app(ReturSupplierService::class)->kirim($retur, $user);

    $retur = app(ReturSupplierService::class)->batal($retur, $user);

    expect($retur->status)->toBe('batal')
        ->and((float) $batch->fresh()->jumlah_sisa)->toBe(10.0)
        ->and(MutasiStok::where('jenis_mutasi', 'retur_supplier')->count())->toBe(2)
        ->and((float) MutasiStok::where('stok_batch_id', $batch->id)->where('jenis_mutasi', 'retur_supplier')->sum('jumlah'))->toBe(0.0);

    expect(fn () => app(ReturSupplierService::class)->batal($retur, $user))
        ->toThrow(InvalidArgumentException::class);
});

test('terima hanya dari dikirim dan tidak mengubah stok', function () {
    $user = User::factory()->create();
    $penerimaan = buatPenerimaanRetur();
    $obat = buatObatRetur();
    $batch = buatBatchRetur($penerimaan, $obat, '10');
    $retur = app(ReturSupplierService::class)->simpan(dataRetur($penerimaan, [
        ['stok_batch_id' => $batch->id, 'jumlah' => '3'],
    ]), $user);

    expect(fn () => app(ReturSupplierService::class)->terima($retur, $user))
        ->toThrow(InvalidArgumentException::class);

    app(ReturSupplierService::class)->kirim($retur, $user);
    $retur = app(ReturSupplierService::class)->terima($retur, $user);

    expect($retur->status)->toBe('diterima_supplier')
        ->and((float) $batch->fresh()->jumlah_sisa)->toBe(7.0);

    expect(fn () => app(ReturSupplierService::class)->batal($retur, $user))
        ->toThrow(InvalidArgumentException::class);
});

test('kirim dua kali dan kirim setelah terima ditolak', function () {
    $user = User::factory()->create();
    $penerimaan = buatPenerimaanRetur();
    $obat = buatObatRetur();
    $batch = buatBatchRetur($penerimaan, $obat, '10');
    $retur = app(ReturSupplierService::class)->simpan(dataRetur($penerimaan, [
        ['stok_batch_id' => $batch->id, 'jumlah' => '1'],
    ]), $user);
    $retur = app(ReturSupplierService::class)->kirim($retur, $user);

    expect(fn () => app(ReturSupplierService::class)->kirim($retur, $user))
        ->toThrow(InvalidArgumentException::class);

    $retur = app(ReturSupplierService::class)->terima($retur, $user);

    expect(fn () => app(ReturSupplierService::class)->kirim($retur, $user))
        ->toThrow(InvalidArgumentException::class);
});

test('perbarui mengganti rincian draf tanpa memotong stok', function () {
    $user = User::factory()->create();
    $penerimaan = buatPenerimaanRetur();
    $obat = buatObatRetur();
    $batchA = buatBatchRetur($penerimaan, $obat, '10');
    $batchB = buatBatchRetur($penerimaan, $obat, '5');
    $retur = app(ReturSupplierService::class)->simpan(dataRetur($penerimaan, [
        ['stok_batch_id' => $batchA->id, 'jumlah' => '3'],
    ]), $user);

    $retur = app(ReturSupplierService::class)->perbarui($retur, dataRetur($penerimaan, [
        ['stok_batch_id' => $batchB->id, 'jumlah' => '2'],
    ], ['alasan' => 'cacat', 'catatan' => 'Diubah']), $user);

    expect($retur->status)->toBe('draf')
        ->and($retur->alasan)->toBe('cacat')
        ->and($retur->catatan)->toBe('Diubah')
        ->and($retur->returSupplierDetail()->count())->toBe(1)
        ->and($retur->returSupplierDetail()->firstOrFail()->stok_batch_id)->toBe($batchB->id)
        ->and((float) $batchA->fresh()->jumlah_sisa)->toBe(10.0)
        ->and((float) $batchB->fresh()->jumlah_sisa)->toBe(5.0)
        ->and(MutasiStok::where('jenis_mutasi', 'retur_supplier')->count())->toBe(0)
        ->and(LogAktivitas::where('aksi', 'ubah_retur_supplier')->where('data_id', $retur->id)->exists())->toBeTrue();
});

test('perbarui menolak retur yang sudah dikirim', function () {
    $user = User::factory()->create();
    $penerimaan = buatPenerimaanRetur();
    $obat = buatObatRetur();
    $batch = buatBatchRetur($penerimaan, $obat, '10');
    $retur = app(ReturSupplierService::class)->simpan(dataRetur($penerimaan, [
        ['stok_batch_id' => $batch->id, 'jumlah' => '3'],
    ]), $user);
    app(ReturSupplierService::class)->kirim($retur, $user);

    expect(fn () => app(ReturSupplierService::class)->perbarui($retur, dataRetur($penerimaan, [
        ['stok_batch_id' => $batch->id, 'jumlah' => '1'],
    ]), $user))->toThrow(InvalidArgumentException::class);

    expect($retur->fresh()->status)->toBe('dikirim')
        ->and((float) $retur->returSupplierDetail()->firstOrFail()->jumlah)->toBe(3.0);
});

test('perbarui menolak faktur asal berbeda', function () {
    $user = User::factory()->create();
    $fakturA = buatPenerimaanRetur();
    $fakturB = buatPenerimaanRetur();
    $obat = buatObatRetur();
    $batchA = buatBatchRetur($fakturA, $obat, '10');
    $batchB = buatBatchRetur($fakturB, $obat, '10');
    $retur = app(ReturSupplierService::class)->simpan(dataRetur($fakturA, [
        ['stok_batch_id' => $batchA->id, 'jumlah' => '3'],
    ]), $user);

    expect(fn () => app(ReturSupplierService::class)->perbarui($retur, dataRetur($fakturB, [
        ['stok_batch_id' => $batchB->id, 'jumlah' => '1'],
    ]), $user))->toThrow(InvalidArgumentException::class, 'tidak dapat diubah');

    expect($retur->fresh()->returSupplierDetail()->firstOrFail()->stok_batch_id)->toBe($batchA->id);
});

test('perbarui menolak jumlah melebihi sisa tanpa menghapus rincian lama', function () {
    $user = User::factory()->create();
    $penerimaan = buatPenerimaanRetur();
    $obat = buatObatRetur();
    $batch = buatBatchRetur($penerimaan, $obat, '5');
    $retur = app(ReturSupplierService::class)->simpan(dataRetur($penerimaan, [
        ['stok_batch_id' => $batch->id, 'jumlah' => '3'],
    ]), $user);

    expect(fn () => app(ReturSupplierService::class)->perbarui($retur, dataRetur($penerimaan, [
        ['stok_batch_id' => $batch->id, 'jumlah' => '6'],
    ]), $user))->toThrow(InvalidArgumentException::class, 'melebihi sisa');

    expect((float) $retur->fresh()->returSupplierDetail()->firstOrFail()->jumlah)->toBe(3.0);
});

test('perbarui menolak detail kosong', function () {
    $user = User::factory()->create();
    $penerimaan = buatPenerimaanRetur();
    $obat = buatObatRetur();
    $batch = buatBatchRetur($penerimaan, $obat, '5');
    $retur = app(ReturSupplierService::class)->simpan(dataRetur($penerimaan, [
        ['stok_batch_id' => $batch->id, 'jumlah' => '3'],
    ]), $user);

    expect(fn () => app(ReturSupplierService::class)->perbarui($retur, dataRetur($penerimaan, [
        ['stok_batch_id' => $batch->id, 'jumlah' => '0'],
    ]), $user))->toThrow(InvalidArgumentException::class);

    expect((float) $retur->fresh()->returSupplierDetail()->firstOrFail()->jumlah)->toBe(3.0);
});

test('perbarui menolak batch ganda tanpa menghapus rincian lama', function () {
    $user = User::factory()->create();
    $penerimaan = buatPenerimaanRetur();
    $obat = buatObatRetur();
    $batch = buatBatchRetur($penerimaan, $obat, '10');
    $retur = app(ReturSupplierService::class)->simpan(dataRetur($penerimaan, [
        ['stok_batch_id' => $batch->id, 'jumlah' => '3'],
    ]), $user);

    expect(fn () => app(ReturSupplierService::class)->perbarui($retur, dataRetur($penerimaan, [
        ['stok_batch_id' => $batch->id, 'jumlah' => '1'],
        ['stok_batch_id' => $batch->id, 'jumlah' => '2'],
    ]), $user))->toThrow(InvalidArgumentException::class, 'sama');

    expect($retur->fresh()->returSupplierDetail()->count())->toBe(1)
        ->and((float) $retur->fresh()->returSupplierDetail()->firstOrFail()->jumlah)->toBe(3.0);
});
