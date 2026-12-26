<?php

use App\Models\Apotek\PembayaranSupplier;
use App\Models\Apotek\Penerimaan;
use App\Models\Apotek\ReturSupplier;
use App\Models\Apotek\StokBatch;
use App\Models\Master\MetodeBayar;
use App\Models\Master\Obat;
use App\Models\Master\Satuan;
use App\Models\Master\Supplier;
use App\Models\User;
use App\Services\Apotek\PembayaranSupplierService;
use App\Services\Apotek\PenerimaanService;
use App\Services\Apotek\ReturSupplierService;
use App\Services\Apotek\StokService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function buatFakturLengkap(array $ganti = []): array
{
    $supplier = Supplier::create(['nama' => 'PT Farma']);
    $satuan = Satuan::create(['nama' => 'Tablet '.fake()->unique()->numerify('###')]);
    $obat = Obat::create([
        'kode' => 'OBT-'.fake()->unique()->numerify('#####'),
        'nama' => 'Obat '.fake()->unique()->numerify('#####'),
        'satuan_id' => $satuan->id,
        'golongan' => 'bebas',
    ]);
    $oleh = User::factory()->create();
    $metode = MetodeBayar::create(['nama' => 'Transfer Bank', 'aktif' => true]);

    $penerimaan = app(PenerimaanService::class)->simpan([
        'no_faktur' => 'F-BAYAR-'.fake()->unique()->numerify('####'),
        'supplier_id' => $supplier->id,
        'tanggal_faktur' => '2026-11-25',
        'tanggal_terima' => '2026-11-26',
        'detail' => [[
            'obat_id' => $obat->id,
            'nomor_bets' => 'B-1',
            'tanggal_kedaluwarsa' => today()->addYear()->toDateString(),
            'jumlah' => '10',
            'harga_beli' => '1000',
        ]],
    ] + $ganti, $oleh);

    return [$penerimaan, $oleh, $metode];
}

function dataBayarSupplier(MetodeBayar $metode, array $ganti = []): array
{
    return $ganti + [
        'tanggal_bayar' => '2026-11-26',
        'jumlah_bayar' => '4000',
        'metode_bayar_id' => $metode->id,
    ];
}

test('bayar sebagian lalu melunasi memperbarui sisa dan status', function () {
    [$penerimaan, $oleh, $metode] = buatFakturLengkap();

    app(PembayaranSupplierService::class)->bayar($penerimaan, dataBayarSupplier($metode), $oleh);

    expect($penerimaan->refresh()->sisaBayar())->toBe('6000.00')
        ->and($penerimaan->statusBayar())->toBe('sebagian');

    app(PembayaranSupplierService::class)->bayar(
        $penerimaan,
        dataBayarSupplier($metode, ['jumlah_bayar' => '6000']),
        $oleh,
    );

    expect($penerimaan->refresh()->sisaBayar())->toBe('0.00')
        ->and($penerimaan->statusBayar())->toBe('lunas')
        ->and(PembayaranSupplier::where('status', 'aktif')->count())->toBe(2);
});

test('kelebihan bayar ditolak', function () {
    [$penerimaan, $oleh, $metode] = buatFakturLengkap();

    expect(fn () => app(PembayaranSupplierService::class)->bayar(
        $penerimaan,
        dataBayarSupplier($metode, ['jumlah_bayar' => '10000.01']),
        $oleh,
    ))->toThrow(InvalidArgumentException::class)
        ->and(PembayaranSupplier::count())->toBe(0);
});

test('tanggal bayar masa depan dan sebelum faktur ditolak', function () {
    [$penerimaan, $oleh, $metode] = buatFakturLengkap();

    expect(fn () => app(PembayaranSupplierService::class)->bayar(
        $penerimaan,
        dataBayarSupplier($metode, ['tanggal_bayar' => today()->addDay()->toDateString()]),
        $oleh,
    ))->toThrow(InvalidArgumentException::class);

    expect(fn () => app(PembayaranSupplierService::class)->bayar(
        $penerimaan,
        dataBayarSupplier($metode, ['tanggal_bayar' => '2026-11-24']),
        $oleh,
    ))->toThrow(InvalidArgumentException::class)
        ->and(PembayaranSupplier::count())->toBe(0);
});

test('pembatalan pembayaran mengembalikan sisa dan wajib alasan', function () {
    [$penerimaan, $oleh, $metode] = buatFakturLengkap();

    $pembayaran = app(PembayaranSupplierService::class)->bayar($penerimaan, dataBayarSupplier($metode), $oleh);

    expect(fn () => app(PembayaranSupplierService::class)->batalkan($pembayaran, $oleh, '  '))
        ->toThrow(InvalidArgumentException::class);

    $hasil = app(PembayaranSupplierService::class)->batalkan($pembayaran, $oleh, 'Salah jumlah');

    expect($hasil->status)->toBe('batal')
        ->and($hasil->alasan_batal)->toBe('Salah jumlah')
        ->and($penerimaan->refresh()->sisaBayar())->toBe('10000.00')
        ->and($penerimaan->statusBayar())->toBe('belum_bayar');

    expect(fn () => app(PembayaranSupplierService::class)->batalkan($pembayaran, $oleh, 'Lagi'))
        ->toThrow(InvalidArgumentException::class);
});

test('faktur lewat jatuh tempo terdeteksi sampai lunas', function () {
    [$penerimaan, $oleh, $metode] = buatFakturLengkap([
        'tanggal_jatuh_tempo' => today()->subDay()->toDateString(),
    ]);

    expect($penerimaan->jatuhTempoLewat())->toBeTrue();

    app(PembayaranSupplierService::class)->bayar(
        $penerimaan,
        dataBayarSupplier($metode, ['jumlah_bayar' => '10000']),
        $oleh,
    );

    expect($penerimaan->refresh()->jatuhTempoLewat())->toBeFalse()
        ->and($penerimaan->statusBayar())->toBe('lunas');
});

function buatFakturDiskonKredit(): array
{
    $supplier = Supplier::create(['nama' => 'PT Farma']);
    $satuan = Satuan::create(['nama' => 'Tablet '.fake()->unique()->numerify('###')]);
    $buatObat = fn () => Obat::create([
        'kode' => 'OBT-'.fake()->unique()->numerify('#####'),
        'nama' => 'Obat '.fake()->unique()->numerify('#####'),
        'satuan_id' => $satuan->id,
        'golongan' => 'bebas',
    ]);
    $obatA = $buatObat();
    $obatB = $buatObat();
    $oleh = User::factory()->create();
    $metode = MetodeBayar::create(['nama' => 'Transfer Bank', 'aktif' => true]);

    $penerimaan = app(PenerimaanService::class)->simpan([
        'no_faktur' => 'F-KREDIT-1',
        'supplier_id' => $supplier->id,
        'tanggal_faktur' => '2026-11-25',
        'tanggal_terima' => '2026-11-26',
        'ppn_persen' => '11',
        'diskon_faktur_mode' => 'persen',
        'diskon_faktur_value' => '5',
        'detail' => [
            [
                'obat_id' => $obatA->id,
                'nomor_bets' => 'B-A',
                'tanggal_kedaluwarsa' => today()->addYear()->toDateString(),
                'jumlah' => '100',
                'harga_beli' => '1000',
                'diskon_mode' => 'persen',
                'diskon_value' => '10',
            ],
            [
                'obat_id' => $obatB->id,
                'nomor_bets' => 'B-B',
                'tanggal_kedaluwarsa' => today()->addYear()->toDateString(),
                'jumlah' => '10',
                'harga_beli' => '50000',
                'diskon_mode' => 'rupiah',
                'diskon_value' => '25000',
            ],
        ],
    ], $oleh);

    $batchA = StokBatch::where('obat_id', $obatA->id)->sole();
    $batchB = StokBatch::where('obat_id', $obatB->id)->sole();

    return [$penerimaan, $oleh, $metode, $batchA, $batchB];
}

function buatReturSupplier(Penerimaan $penerimaan, array $detail, User $oleh, bool $sampaiDiterima = true): ReturSupplier
{
    $retur = app(ReturSupplierService::class)->simpan([
        'penerimaan_id' => $penerimaan->id,
        'alasan' => 'rusak',
        'tanggal' => today()->toDateString(),
        'detail' => $detail,
    ], $oleh);

    app(ReturSupplierService::class)->kirim($retur, $oleh);

    if ($sampaiDiterima) {
        app(ReturSupplierService::class)->terima($retur, $oleh);
    }

    return $retur->refresh();
}

test('kredit retur parsial mengurangi sisa hanya setelah diterima supplier', function () {
    [$penerimaan, $oleh, $metode, $batchA] = buatFakturDiskonKredit();

    expect($penerimaan->total)->toBe('595792.50');

    $retur = app(ReturSupplierService::class)->simpan([
        'penerimaan_id' => $penerimaan->id,
        'alasan' => 'rusak',
        'tanggal' => today()->toDateString(),
        'detail' => [['stok_batch_id' => $batchA->id, 'jumlah' => '10']],
    ], $oleh);
    app(ReturSupplierService::class)->kirim($retur, $oleh);

    expect($penerimaan->refresh()->kreditRetur())->toBe('0.00')
        ->and($penerimaan->sisaBayar())->toBe('595792.50');

    app(ReturSupplierService::class)->terima($retur, $oleh);

    expect($penerimaan->refresh()->kreditRetur())->toBe('9490.50')
        ->and($penerimaan->sisaBayar())->toBe('586302.00')
        ->and($penerimaan->statusBayar())->toBe('sebagian')
        ->and($retur->refresh()->totalKredit())->toBe('9490.50');
});

test('retur yang dibatalkan dari dikirim tidak mengurangi sisa', function () {
    [$penerimaan, $oleh, $metode, $batchA] = buatFakturDiskonKredit();

    $retur = buatReturSupplier($penerimaan, [
        ['stok_batch_id' => $batchA->id, 'jumlah' => '10'],
    ], $oleh, sampaiDiterima: false);

    app(ReturSupplierService::class)->batal($retur, $oleh);

    expect($penerimaan->refresh()->kreditRetur())->toBe('0.00')
        ->and($penerimaan->sisaBayar())->toBe('595792.50');
});

test('retur semua diterima melunasi tagihan tanpa pembayaran', function () {
    [$penerimaan, $oleh, $metode, $batchA, $batchB] = buatFakturDiskonKredit();

    buatReturSupplier($penerimaan, [
        ['stok_batch_id' => $batchA->id, 'jumlah' => '100'],
        ['stok_batch_id' => $batchB->id, 'jumlah' => '10'],
    ], $oleh);

    expect($penerimaan->refresh()->kreditRetur())->toBe('595792.50')
        ->and($penerimaan->sisaBayar())->toBe('0.00')
        ->and($penerimaan->statusBayar())->toBe('lunas');
});

test('kredit melebihi sisa menghasilkan sisa negatif dan pembayaran baru ditolak', function () {
    [$penerimaan, $oleh, $metode, $batchA, $batchB] = buatFakturDiskonKredit();

    app(PembayaranSupplierService::class)->bayar(
        $penerimaan,
        dataBayarSupplier($metode, ['jumlah_bayar' => '595792.50']),
        $oleh,
    );

    buatReturSupplier($penerimaan, [
        ['stok_batch_id' => $batchA->id, 'jumlah' => '100'],
        ['stok_batch_id' => $batchB->id, 'jumlah' => '10'],
    ], $oleh);

    expect($penerimaan->refresh()->sisaBayar())->toBe('-595792.50')
        ->and($penerimaan->statusBayar())->toBe('lunas');

    expect(fn () => app(PembayaranSupplierService::class)->bayar(
        $penerimaan,
        dataBayarSupplier($metode, ['jumlah_bayar' => '1']),
        $oleh,
    ))->toThrow(InvalidArgumentException::class);
});

test('faktur ber-pembayaran aktif tidak dapat dibatalkan', function () {
    [$penerimaan, $oleh, $metode] = buatFakturLengkap();

    app(PembayaranSupplierService::class)->bayar($penerimaan, dataBayarSupplier($metode), $oleh);

    expect(fn () => app(PenerimaanService::class)->batalkan($penerimaan, $oleh, 'Salah input'))
        ->toThrow(InvalidArgumentException::class)
        ->and(Penerimaan::sole()->status)->toBe('aktif');
});

test('retur ulang setelah stok kembali tidak mengkredit melebihi nilai baris', function () {
    [$penerimaan, $oleh, $metode, $batchA] = buatFakturDiskonKredit();

    $retur1 = buatReturSupplier($penerimaan, [
        ['stok_batch_id' => $batchA->id, 'jumlah' => '100'],
    ], $oleh);

    expect($penerimaan->refresh()->kreditRetur())->toBe('94905.00');

    app(StokService::class)->kembalikan($batchA, '100', 'retur_supplier', $retur1, $oleh);

    $retur2 = buatReturSupplier($penerimaan, [
        ['stok_batch_id' => $batchA->id, 'jumlah' => '100'],
    ], $oleh);

    expect($penerimaan->refresh()->kreditRetur())->toBe('94905.00')
        ->and($retur2->refresh()->totalKredit())->toBe('0.00')
        ->and($retur1->refresh()->totalKredit())->toBe('94905.00');
});

test('terima retur atas faktur batal ditolak', function () {
    [$penerimaan, $oleh, $metode, $batchA] = buatFakturDiskonKredit();

    $retur = buatReturSupplier($penerimaan, [
        ['stok_batch_id' => $batchA->id, 'jumlah' => '10'],
    ], $oleh, sampaiDiterima: false);

    $penerimaan->update(['status' => 'batal']);

    expect(fn () => app(ReturSupplierService::class)->terima($retur, $oleh))
        ->toThrow(InvalidArgumentException::class)
        ->and($retur->refresh()->status)->toBe('dikirim');
});
