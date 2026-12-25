<?php

use App\Models\Apotek\PembayaranSupplier;
use App\Models\Apotek\Penerimaan;
use App\Models\Master\MetodeBayar;
use App\Models\Master\Obat;
use App\Models\Master\Satuan;
use App\Models\Master\Supplier;
use App\Models\User;
use App\Services\Apotek\PembayaranSupplierService;
use App\Services\Apotek\PenerimaanService;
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

test('faktur ber-pembayaran aktif tidak dapat dibatalkan', function () {
    [$penerimaan, $oleh, $metode] = buatFakturLengkap();

    app(PembayaranSupplierService::class)->bayar($penerimaan, dataBayarSupplier($metode), $oleh);

    expect(fn () => app(PenerimaanService::class)->batalkan($penerimaan, $oleh, 'Salah input'))
        ->toThrow(InvalidArgumentException::class)
        ->and(Penerimaan::sole()->status)->toBe('aktif');
});
