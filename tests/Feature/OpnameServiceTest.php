<?php

use App\Models\Apotek\MutasiStok;
use App\Models\Apotek\Opname;
use App\Models\Apotek\OpnameDetail;
use App\Models\Apotek\Penerimaan;
use App\Models\Apotek\PenerimaanDetail;
use App\Models\Apotek\PenjualanUmum;
use App\Models\Apotek\StokBatch;
use App\Models\Master\KategoriObat;
use App\Models\Master\Obat;
use App\Models\Master\Satuan;
use App\Models\Master\Supplier;
use App\Models\Sys\LogAktivitas;
use App\Models\User;
use App\Services\Apotek\OpnameService;
use App\Services\Apotek\StokService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function buatObatOpname(): Obat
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

function buatBatchOpname(Obat $obat, string $jumlah, ?string $kedaluwarsa = null): StokBatch
{
    $supplier = Supplier::firstOrCreate(['nama' => 'Supplier Uji']);
    $penerimaan = Penerimaan::create([
        'no_faktur' => 'F-'.Str::upper(Str::random(8)),
        'supplier_id' => $supplier->id,
        'tanggal_faktur' => today(),
        'tanggal_terima' => today(),
        'total' => '0',
    ]);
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

function dataOpname(array $ganti = []): array
{
    return $ganti + [
        'tanggal' => today()->toDateString(),
        'catatan' => 'Opname bulanan',
    ];
}

function dataFisikOpname(Opname $opname, array $fisikPerBatch): array
{
    $detail = $opname->opnameDetail->keyBy('stok_batch_id');
    $baris = [];

    foreach ($fisikPerBatch as $batchId => $fisik) {
        $baris[$detail[$batchId]->id] = [
            'stok_fisik' => $fisik,
            'keterangan' => null,
        ];
    }

    return ['detail' => $baris];
}

test('simpan membuat draf snapshot semua batch tanpa mengubah stok', function () {
    $user = User::factory()->create();
    $obat = buatObatOpname();
    $batchUtama = buatBatchOpname($obat, '10');
    $batchKedaluwarsa = buatBatchOpname($obat, '4', today()->subDay()->toDateString());

    $opname = app(OpnameService::class)->simpan(dataOpname(), $user);

    expect($opname->status)->toBe('draf')
        ->and($opname->no_opname)->toMatch('/^OP-\d{8}-\d{4}$/')
        ->and($opname->apoteker_id)->toBe($user->id)
        ->and($opname->opnameDetail()->count())->toBe(2)
        ->and((float) $opname->opnameDetail()->where('stok_batch_id', $batchUtama->id)->sole()->stok_sistem)->toBe(10.0)
        ->and((float) $opname->opnameDetail()->where('stok_batch_id', $batchUtama->id)->sole()->stok_fisik)->toBe(10.0)
        ->and((float) $opname->opnameDetail()->where('stok_batch_id', $batchUtama->id)->sole()->selisih)->toBe(0.0)
        ->and((float) $batchUtama->fresh()->jumlah_sisa)->toBe(10.0)
        ->and((float) $batchKedaluwarsa->fresh()->jumlah_sisa)->toBe(4.0)
        ->and(MutasiStok::whereIn('jenis_mutasi', ['opname_plus', 'opname_minus'])->count())->toBe(0)
        ->and(LogAktivitas::where('aksi', 'mulai_opname')->where('data_id', $opname->id)->exists())->toBeTrue();
});

test('simpan menolak bila tidak ada batch', function () {
    $user = User::factory()->create();

    expect(fn () => app(OpnameService::class)->simpan(dataOpname(), $user))
        ->toThrow(InvalidArgumentException::class);

    expect(Opname::count())->toBe(0);
});

test('perbarui menyimpan stok fisik dan menghitung selisih snapshot', function () {
    $user = User::factory()->create();
    $obat = buatObatOpname();
    $batchA = buatBatchOpname($obat, '10');
    $batchB = buatBatchOpname($obat, '5');
    $opname = app(OpnameService::class)->simpan(dataOpname(), $user);

    $opname = app(OpnameService::class)->perbarui($opname, dataFisikOpname($opname, [
        $batchA->id => '8',
        $batchB->id => '7',
    ]), $user);

    $detailA = $opname->opnameDetail()->where('stok_batch_id', $batchA->id)->sole();
    $detailB = $opname->opnameDetail()->where('stok_batch_id', $batchB->id)->sole();

    expect((float) $detailA->stok_fisik)->toBe(8.0)
        ->and((float) $detailA->selisih)->toBe(-2.0)
        ->and((float) $detailB->stok_fisik)->toBe(7.0)
        ->and((float) $detailB->selisih)->toBe(2.0)
        ->and((float) $batchA->fresh()->jumlah_sisa)->toBe(10.0)
        ->and((float) $batchB->fresh()->jumlah_sisa)->toBe(5.0)
        ->and(MutasiStok::whereIn('jenis_mutasi', ['opname_plus', 'opname_minus'])->count())->toBe(0)
        ->and(LogAktivitas::where('aksi', 'simpan_opname')->where('data_id', $opname->id)->exists())->toBeTrue();
});

test('perbarui menolak detail dari opname lain', function () {
    $user = User::factory()->create();
    $obat = buatObatOpname();
    $batch = buatBatchOpname($obat, '10');
    $opnameA = app(OpnameService::class)->simpan(dataOpname(), $user);
    $opnameB = Opname::create([
        'no_opname' => 'OP-LAIN',
        'tanggal' => today(),
        'apoteker_id' => $user->id,
        'status' => 'draf',
    ]);
    $detailB = OpnameDetail::create([
        'opname_id' => $opnameB->id,
        'stok_batch_id' => $batch->id,
        'stok_sistem' => '10',
        'stok_fisik' => '10',
        'selisih' => '0.00',
    ]);

    expect(fn () => app(OpnameService::class)->perbarui($opnameA, ['detail' => [
        $detailB->id => ['stok_fisik' => '3', 'keterangan' => null],
    ]], $user))->toThrow(InvalidArgumentException::class);
});

test('perbarui menolak stok fisik negatif', function () {
    $user = User::factory()->create();
    $obat = buatObatOpname();
    $batch = buatBatchOpname($obat, '10');
    $opname = app(OpnameService::class)->simpan(dataOpname(), $user);

    expect(fn () => app(OpnameService::class)->perbarui($opname, dataFisikOpname($opname, [
        $batch->id => '-1',
    ]), $user))->toThrow(InvalidArgumentException::class);
});

test('dua draf di hari yang sama mendapat nomor berurutan', function () {
    $user = User::factory()->create();
    $obat = buatObatOpname();
    buatBatchOpname($obat, '10');

    $pertama = app(OpnameService::class)->simpan(dataOpname(), $user);
    app(OpnameService::class)->batal($pertama, $user);
    $kedua = app(OpnameService::class)->simpan(dataOpname(), $user);

    expect($pertama->no_opname)->toMatch('/^OP-\d{8}-0001$/')
        ->and($kedua->no_opname)->toMatch('/^OP-\d{8}-0002$/');
});

test('final membuat mutasi plus dan minus sesuai selisih', function () {
    $user = User::factory()->create();
    $obat = buatObatOpname();
    $batchNaik = buatBatchOpname($obat, '10');
    $batchTurun = buatBatchOpname($obat, '10');
    $opname = app(OpnameService::class)->simpan(dataOpname(), $user);
    app(OpnameService::class)->perbarui($opname, dataFisikOpname($opname, [
        $batchNaik->id => '12',
        $batchTurun->id => '7',
    ]), $user);

    $opname = app(OpnameService::class)->finalkan($opname, $user);

    expect($opname->status)->toBe('final')
        ->and((float) $batchNaik->fresh()->jumlah_sisa)->toBe(12.0)
        ->and((float) $batchTurun->fresh()->jumlah_sisa)->toBe(7.0)
        ->and(MutasiStok::where('stok_batch_id', $batchNaik->id)->where('jenis_mutasi', 'opname_plus')->where('jumlah', '2.00')->exists())->toBeTrue()
        ->and(MutasiStok::where('stok_batch_id', $batchTurun->id)->where('jenis_mutasi', 'opname_minus')->where('jumlah', '-3.00')->exists())->toBeTrue()
        ->and(LogAktivitas::where('aksi', 'final_opname')->where('data_id', $opname->id)->exists())->toBeTrue();
});

test('final tidak membuat mutasi untuk selisih nol', function () {
    $user = User::factory()->create();
    $obat = buatObatOpname();
    $batch = buatBatchOpname($obat, '10');
    $opname = app(OpnameService::class)->simpan(dataOpname(), $user);

    app(OpnameService::class)->finalkan($opname, $user);

    expect(MutasiStok::whereIn('jenis_mutasi', ['opname_plus', 'opname_minus'])->count())->toBe(0)
        ->and((float) $batch->fresh()->jumlah_sisa)->toBe(10.0);
});

test('final menghitung ulang dari saldo terbaru bila stok berubah setelah draf', function () {
    $user = User::factory()->create();
    $obat = buatObatOpname();
    $batch = buatBatchOpname($obat, '10');
    $opname = app(OpnameService::class)->simpan(dataOpname(), $user);
    app(OpnameService::class)->perbarui($opname, dataFisikOpname($opname, [
        $batch->id => '8',
    ]), $user);

    $penjualan = PenjualanUmum::create([
        'no_penjualan' => 'PJ-'.Str::upper(Str::random(8)),
        'tanggal' => today(),
        'status' => 'draf',
    ]);
    app(StokService::class)->kurangi($obat, '3', 'penjualan_umum', $penjualan);

    $opname = app(OpnameService::class)->finalkan($opname, $user);
    $detail = $opname->opnameDetail()->where('stok_batch_id', $batch->id)->sole();

    expect((float) $detail->stok_sistem)->toBe(7.0)
        ->and((float) $detail->selisih)->toBe(1.0)
        ->and((float) $batch->fresh()->jumlah_sisa)->toBe(8.0)
        ->and(MutasiStok::where('stok_batch_id', $batch->id)->where('jenis_mutasi', 'opname_plus')->where('jumlah', '1.00')->exists())->toBeTrue();
});

test('final menjaga invarian jumlah sisa sama dengan jumlah mutasi', function () {
    $user = User::factory()->create();
    $obat = buatObatOpname();
    $batchA = buatBatchOpname($obat, '10');
    $batchB = buatBatchOpname($obat, '10');
    $opname = app(OpnameService::class)->simpan(dataOpname(), $user);
    app(OpnameService::class)->perbarui($opname, dataFisikOpname($opname, [
        $batchA->id => '12',
        $batchB->id => '7',
    ]), $user);

    app(OpnameService::class)->finalkan($opname, $user);

    foreach ([$batchA, $batchB] as $batch) {
        $mutasi = (string) MutasiStok::where('stok_batch_id', $batch->id)->sum('jumlah');

        expect(bccomp((string) $batch->fresh()->jumlah_sisa, $mutasi, 2))->toBe(0);
    }
});

test('final tidak dapat diulang dan draf final tidak dapat diubah', function () {
    $user = User::factory()->create();
    $obat = buatObatOpname();
    $batch = buatBatchOpname($obat, '10');
    $opname = app(OpnameService::class)->simpan(dataOpname(), $user);
    app(OpnameService::class)->perbarui($opname, dataFisikOpname($opname, [
        $batch->id => '8',
    ]), $user);
    app(OpnameService::class)->finalkan($opname, $user);

    expect(fn () => app(OpnameService::class)->finalkan($opname, $user))
        ->toThrow(InvalidArgumentException::class);

    expect(fn () => app(OpnameService::class)->perbarui($opname, dataFisikOpname($opname, [
        $batch->id => '5',
    ]), $user))->toThrow(InvalidArgumentException::class);

    expect($opname->fresh()->status)->toBe('final')
        ->and((float) $batch->fresh()->jumlah_sisa)->toBe(8.0)
        ->and(MutasiStok::where('jenis_mutasi', 'opname_minus')->count())->toBe(1);
});

test('final dari draf kedua memakai saldo terbaru dan tidak menggandakan mutasi', function () {
    $user = User::factory()->create();
    $obat = buatObatOpname();
    $batch = buatBatchOpname($obat, '10');
    $pertama = app(OpnameService::class)->simpan(dataOpname(), $user);
    app(OpnameService::class)->perbarui($pertama, dataFisikOpname($pertama, [$batch->id => '8']), $user);
    app(OpnameService::class)->finalkan($pertama, $user);

    $kedua = app(OpnameService::class)->simpan(dataOpname(), $user);
    app(OpnameService::class)->perbarui($kedua, dataFisikOpname($kedua, [$batch->id => '8']), $user);
    app(OpnameService::class)->finalkan($kedua, $user);

    expect((float) $batch->fresh()->jumlah_sisa)->toBe(8.0)
        ->and(MutasiStok::where('stok_batch_id', $batch->id)->where('jenis_mutasi', 'opname_minus')->count())->toBe(1);
});

test('perbarui menolak kiriman detail yang tidak lengkap', function () {
    $user = User::factory()->create();
    $obat = buatObatOpname();
    $batchA = buatBatchOpname($obat, '10');
    $batchB = buatBatchOpname($obat, '5');
    $opname = app(OpnameService::class)->simpan(dataOpname(), $user);
    $detailA = $opname->opnameDetail()->where('stok_batch_id', $batchA->id)->sole();

    expect(fn () => app(OpnameService::class)->perbarui($opname, ['detail' => [
        $detailA->id => ['stok_fisik' => '8', 'keterangan' => null],
    ]], $user))->toThrow(InvalidArgumentException::class, 'wajib');

    expect((float) $detailA->fresh()->stok_fisik)->toBe(10.0)
        ->and((float) $opname->fresh()->opnameDetail()->where('stok_batch_id', $batchB->id)->sole()->stok_fisik)->toBe(5.0);
});

test('finalkan menolak kiriman detail yang tidak lengkap', function () {
    $user = User::factory()->create();
    $obat = buatObatOpname();
    $batchA = buatBatchOpname($obat, '10');
    $batchB = buatBatchOpname($obat, '5');
    $opname = app(OpnameService::class)->simpan(dataOpname(), $user);
    $detailA = $opname->opnameDetail()->where('stok_batch_id', $batchA->id)->sole();

    expect(fn () => app(OpnameService::class)->finalkan($opname, $user, ['detail' => [
        $detailA->id => ['stok_fisik' => '8', 'keterangan' => null],
    ]]))->toThrow(InvalidArgumentException::class, 'wajib');

    expect($opname->fresh()->status)->toBe('draf')
        ->and((float) $batchA->fresh()->jumlah_sisa)->toBe(10.0)
        ->and((float) $batchB->fresh()->jumlah_sisa)->toBe(5.0)
        ->and(MutasiStok::where('jenis_mutasi', 'opname_minus')->count())->toBe(0);
});

test('finalkan dengan data menyimpan fisik dan final dalam satu panggilan', function () {
    $user = User::factory()->create();
    $obat = buatObatOpname();
    $batch = buatBatchOpname($obat, '10');
    $opname = app(OpnameService::class)->simpan(dataOpname(), $user);

    $opname = app(OpnameService::class)->finalkan($opname, $user, dataFisikOpname($opname, [
        $batch->id => '8',
    ]));

    expect($opname->status)->toBe('final')
        ->and((float) $opname->opnameDetail()->where('stok_batch_id', $batch->id)->sole()->stok_fisik)->toBe(8.0)
        ->and((float) $batch->fresh()->jumlah_sisa)->toBe(8.0)
        ->and(MutasiStok::where('jenis_mutasi', 'opname_minus')->where('jumlah', '-2.00')->exists())->toBeTrue();
});

test('batal hanya untuk draf dan tidak mengubah stok', function () {
    $user = User::factory()->create();
    $obat = buatObatOpname();
    $batch = buatBatchOpname($obat, '10');
    $opname = app(OpnameService::class)->simpan(dataOpname(), $user);

    $opname = app(OpnameService::class)->batal($opname, $user);

    expect($opname->status)->toBe('batal')
        ->and((float) $batch->fresh()->jumlah_sisa)->toBe(10.0)
        ->and(MutasiStok::whereIn('jenis_mutasi', ['opname_plus', 'opname_minus'])->count())->toBe(0)
        ->and(LogAktivitas::where('aksi', 'batal_opname')->where('data_id', $opname->id)->exists())->toBeTrue();

    expect(fn () => app(OpnameService::class)->batal($opname, $user))
        ->toThrow(InvalidArgumentException::class);

    expect(fn () => app(OpnameService::class)->finalkan($opname, $user))
        ->toThrow(InvalidArgumentException::class);
});

test('draf kedua ditolak selama draf pertama aktif', function () {
    $user = User::factory()->create();
    $obat = buatObatOpname();
    buatBatchOpname($obat, '10');
    $pertama = app(OpnameService::class)->simpan(dataOpname(), $user);

    expect(fn () => app(OpnameService::class)->simpan(dataOpname(), $user))
        ->toThrow(InvalidArgumentException::class, 'draf');

    app(OpnameService::class)->batal($pertama, $user);
    $kedua = app(OpnameService::class)->simpan(dataOpname(), $user);

    expect($kedua->status)->toBe('draf');
});

test('muat batch baru menambahkan batch yang belum tercakup tanpa mengubah stok', function () {
    $user = User::factory()->create();
    $obat = buatObatOpname();
    buatBatchOpname($obat, '10');
    $opname = app(OpnameService::class)->simpan(dataOpname(), $user);
    $baru = buatBatchOpname($obat, '7');

    $jumlah = app(OpnameService::class)->muatBatchBaru($opname, $user);

    $detail = $opname->fresh()->opnameDetail()->where('stok_batch_id', $baru->id)->sole();

    expect($jumlah)->toBe(1)
        ->and((float) $detail->stok_sistem)->toBe(7.0)
        ->and((float) $detail->stok_fisik)->toBe(7.0)
        ->and((float) $detail->selisih)->toBe(0.0)
        ->and((float) $baru->fresh()->jumlah_sisa)->toBe(7.0)
        ->and(app(OpnameService::class)->muatBatchBaru($opname, $user))->toBe(0);
});

test('final menolak batch baru sampai dimuat', function () {
    $user = User::factory()->create();
    $obat = buatObatOpname();
    buatBatchOpname($obat, '10');
    $opname = app(OpnameService::class)->simpan(dataOpname(), $user);
    buatBatchOpname($obat, '5');

    expect(fn () => app(OpnameService::class)->finalkan($opname, $user))
        ->toThrow(InvalidArgumentException::class, 'batch baru');

    app(OpnameService::class)->muatBatchBaru($opname, $user);
    $opname = app(OpnameService::class)->finalkan($opname, $user);

    expect($opname->status)->toBe('final')
        ->and($opname->opnameDetail()->count())->toBe(2);
});

test('final menolak draf yang didahului opname final lain pada batch yang sama', function () {
    $user = User::factory()->create();
    $obat = buatObatOpname();
    $batch = buatBatchOpname($obat, '10');
    $draf = app(OpnameService::class)->simpan(dataOpname(), $user);

    $final = Opname::create([
        'no_opname' => 'OP-LAMA',
        'tanggal' => today(),
        'apoteker_id' => $user->id,
        'status' => 'final',
    ]);
    OpnameDetail::create([
        'opname_id' => $final->id,
        'stok_batch_id' => $batch->id,
        'stok_sistem' => '10',
        'stok_fisik' => '10',
        'selisih' => '0.00',
    ]);
    DB::table('apt_opname')
        ->where('id', $final->id)
        ->update(['difinalkan_pada' => $draf->created_at->copy()->addMicrosecond()->format('Y-m-d H:i:s.u')]);

    expect(fn () => app(OpnameService::class)->finalkan($draf, $user))
        ->toThrow(InvalidArgumentException::class, 'opname lain');

    expect($draf->fresh()->status)->toBe('draf');
});
