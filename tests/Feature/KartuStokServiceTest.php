<?php

use App\Models\Apotek\MutasiStok;
use App\Models\Apotek\Penerimaan;
use App\Models\Apotek\PenerimaanDetail;
use App\Models\Apotek\StokBatch;
use App\Models\Master\Obat;
use App\Models\Master\Satuan;
use App\Models\Master\Supplier;
use App\Models\User;
use App\Services\Apotek\KartuStokService;
use App\Services\Apotek\StokService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function buatObatKartu(): Obat
{
    $satuan = Satuan::firstOrCreate(['nama' => 'Tablet '.fake()->unique()->numerify('###')]);

    return Obat::create([
        'kode' => 'OBT-'.Str::upper(Str::random(6)),
        'nama' => 'Obat Kartu '.Str::upper(Str::random(4)),
        'satuan_id' => $satuan->id,
        'golongan' => 'bebas',
        'aktif' => true,
    ]);
}

function buatBatchKartu(Obat $obat, string $jumlah): StokBatch
{
    $supplier = Supplier::firstOrCreate(['nama' => 'Supplier Kartu']);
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
        'tanggal_kedaluwarsa' => today()->addYear()->toDateString(),
        'jumlah' => $jumlah,
        'harga_beli' => '1000',
    ]);

    return app(StokService::class)->tambahBatch($detail);
}

test('saldo berjalan mengikuti urutan kronologis lintas mutasi', function () {
    $user = User::factory()->create();
    $obat = buatObatKartu();
    $batch = buatBatchKartu($obat, '100');
    $detail = $batch->penerimaanDetail;

    app(StokService::class)->kurangi($obat, '30', 'penjualan_umum', $detail, $user);
    app(StokService::class)->kembalikan($batch, '5', 'retur_pasien', $detail, $user);

    $kartu = app(KartuStokService::class)->kartu(
        $obat,
        today()->toDateString(),
        today()->toDateString(),
    );

    expect($kartu['saldo_awal'])->toBe('0.000')
        ->and($kartu['mutasi']->map(fn ($m) => $m->saldo_berjalan)->all())->toBe(['100.000', '70.000', '75.000'])
        ->and($kartu['total_masuk'])->toBe('105.000')
        ->and($kartu['total_keluar'])->toBe('30.000')
        ->and($kartu['saldo_akhir'])->toBe('75.000');
});

test('saldo berjalan lintas dua batch mengikuti urutan kronologis', function () {
    $user = User::factory()->create();
    $obat = buatObatKartu();
    $batch1 = buatBatchKartu($obat, '100');
    $batch2 = buatBatchKartu($obat, '50');

    app(StokService::class)->kurangi($obat, '30', 'penjualan_umum', $batch1->penerimaanDetail, $user);

    $kartu = app(KartuStokService::class)->kartu(
        $obat,
        today()->toDateString(),
        today()->toDateString(),
    );

    expect($kartu['mutasi']->map(fn ($m) => $m->saldo_berjalan)->all())->toBe(['100.000', '150.000', '120.000'])
        ->and($kartu['total_masuk'])->toBe('150.000')
        ->and($kartu['total_keluar'])->toBe('30.000')
        ->and($kartu['saldo_akhir'])->toBe('120.000');
});

test('mutasi setelah sampai tidak masuk baris maupun total periode', function () {
    $user = User::factory()->create();
    $obat = buatObatKartu();
    $batch = buatBatchKartu($obat, '100');

    MutasiStok::where('stok_batch_id', $batch->id)
        ->update(['created_at' => now()->addDay()]);

    $kartu = app(KartuStokService::class)->kartu(
        $obat,
        today()->toDateString(),
        today()->toDateString(),
    );

    expect($kartu['saldo_awal'])->toBe('0.000')
        ->and($kartu['mutasi']->count())->toBe(0)
        ->and($kartu['total_masuk'])->toBe('0.000')
        ->and($kartu['saldo_akhir'])->toBe('0.000');
});

test('saldo awal memuat mutasi sebelum periode dan mutasi lama tidak masuk baris', function () {
    $user = User::factory()->create();
    $obat = buatObatKartu();
    $batch = buatBatchKartu($obat, '100');
    $detail = $batch->penerimaanDetail;

    MutasiStok::where('stok_batch_id', $batch->id)
        ->update(['created_at' => now()->subDay()]);

    app(StokService::class)->kurangi($obat, '30', 'penjualan_umum', $detail, $user);

    $kartu = app(KartuStokService::class)->kartu(
        $obat,
        today()->toDateString(),
        today()->toDateString(),
    );

    expect($kartu['saldo_awal'])->toBe('100.000')
        ->and($kartu['mutasi']->count())->toBe(1)
        ->and($kartu['mutasi']->first()->saldo_berjalan)->toBe('70.000')
        ->and($kartu['total_masuk'])->toBe('0.000')
        ->and($kartu['total_keluar'])->toBe('30.000')
        ->and($kartu['saldo_akhir'])->toBe('70.000');
});
