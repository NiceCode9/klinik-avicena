<?php

use App\Models\Apotek\Penerimaan;
use App\Models\Apotek\StokBatch;
use App\Models\Master\MetodeBayar;
use App\Models\Master\Obat;
use App\Models\Master\Satuan;
use App\Models\Master\Supplier;
use App\Models\User;
use App\Services\Apotek\HistoryPembelianService;
use App\Services\Apotek\PembayaranSupplierService;
use App\Services\Apotek\PenerimaanService;
use App\Services\Apotek\ReturSupplierService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function buatSupplierHistory(): Supplier
{
    return Supplier::create(['nama' => 'PT '.fake()->unique()->word()]);
}

function buatFakturHistory(Supplier $supplier, User $oleh, string $noFaktur, string $tanggalFaktur, array $ganti = []): Penerimaan
{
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
        'tanggal_faktur' => $tanggalFaktur,
        'tanggal_terima' => $tanggalFaktur,
        'detail' => [[
            'obat_id' => $obat->id,
            'nomor_bets' => 'B-'.fake()->unique()->numerify('#####'),
            'tanggal_kedaluwarsa' => today()->addYear()->toDateString(),
            'jumlah' => '10',
            'harga_beli' => '1000',
        ]],
    ] + $ganti, $oleh);
}

function daftarHistory(array $filter = []): array
{
    return app(HistoryPembelianService::class)->daftar($filter + [
        'cari' => null,
        'supplier_id' => null,
        'dari' => null,
        'sampai' => null,
        'status_pembayaran' => 'semua',
    ])->map(fn ($p) => $p->no_faktur)->all();
}

test('saring berdasarkan nomor faktur, supplier, dan supplier terhapus', function () {
    $oleh = User::factory()->create();
    $supplierA = buatSupplierHistory();
    $supplierB = buatSupplierHistory();
    buatFakturHistory($supplierA, $oleh, 'F-HIST-1', '2026-11-25');
    buatFakturHistory($supplierB, $oleh, 'F-HIST-2', '2026-11-25');

    expect(daftarHistory(['cari' => 'HIST-1']))->toBe(['F-HIST-1'])
        ->and(daftarHistory(['supplier_id' => $supplierB->id]))->toBe(['F-HIST-2']);

    $supplierA->delete();

    expect(daftarHistory(['supplier_id' => $supplierA->id]))->toBe(['F-HIST-1'])
        ->and(app(HistoryPembelianService::class)->daftar([
            'cari' => null,
            'supplier_id' => $supplierA->id,
            'dari' => null,
            'sampai' => null,
            'status_pembayaran' => 'semua',
        ])->first()->supplier?->nama)->toBe($supplierA->nama);
});

test('rentang tanggal faktur inklusif dan urutan terbaru dulu', function () {
    $oleh = User::factory()->create();
    $supplier = buatSupplierHistory();
    buatFakturHistory($supplier, $oleh, 'F-TGL-25', '2026-11-25');
    buatFakturHistory($supplier, $oleh, 'F-TGL-26', '2026-11-26');
    buatFakturHistory($supplier, $oleh, 'F-TGL-27', '2026-11-27');

    expect(daftarHistory(['dari' => '2026-11-26', 'sampai' => '2026-11-26']))->toBe(['F-TGL-26'])
        ->and(daftarHistory())->toBe(['F-TGL-27', 'F-TGL-26', 'F-TGL-25']);
});

test('saring status pembayaran termasuk lewat jatuh tempo dan atribut terbawa', function () {
    $oleh = User::factory()->create();
    $supplier = buatSupplierHistory();
    $metode = MetodeBayar::create(['nama' => 'Transfer Bank', 'aktif' => true]);

    $belum = buatFakturHistory($supplier, $oleh, 'F-BELUM', '2026-11-25', [
        'tanggal_jatuh_tempo' => today()->addDays(30)->toDateString(),
    ]);
    $sebagian = buatFakturHistory($supplier, $oleh, 'F-SEBAGIAN', '2026-11-25');
    $lunas = buatFakturHistory($supplier, $oleh, 'F-LUNAS', '2026-11-25');
    $lewat = buatFakturHistory($supplier, $oleh, 'F-LEWAT', '2026-11-25', [
        'tanggal_jatuh_tempo' => today()->subDay()->toDateString(),
    ]);

    $bayar = fn (Penerimaan $p, string $jumlah) => app(PembayaranSupplierService::class)->bayar($p, [
        'tanggal_bayar' => '2026-11-26',
        'jumlah_bayar' => $jumlah,
        'metode_bayar_id' => $metode->id,
    ], $oleh);

    $bayar($sebagian, '4000');
    $bayar($lunas, '10000');

    expect(daftarHistory(['status_pembayaran' => 'belum_bayar']))->toBe(['F-BELUM'])
        ->and(daftarHistory(['status_pembayaran' => 'sebagian']))->toBe(['F-SEBAGIAN'])
        ->and(daftarHistory(['status_pembayaran' => 'lunas']))->toBe(['F-LUNAS'])
        ->and(daftarHistory(['status_pembayaran' => 'lewat']))->toBe(['F-LEWAT']);

    $itemBelum = app(HistoryPembelianService::class)->daftar([
        'cari' => 'F-BELUM',
        'supplier_id' => null,
        'dari' => null,
        'sampai' => null,
        'status_pembayaran' => 'semua',
    ])->first();

    expect($itemBelum->sisa_bayar)->toBe('10000.00')
        ->and($itemBelum->status_bayar)->toBe('belum_bayar')
        ->and($itemBelum->lewat_jatuh_tempo)->toBeFalse()
        ->and($belum->total)->toBe('10000.00');
});

test('kredit retur diterima membuat status sebagian pada history', function () {
    $oleh = User::factory()->create();
    $supplier = buatSupplierHistory();
    $penerimaan = buatFakturHistory($supplier, $oleh, 'F-KREDIT', '2026-11-25');
    $batch = StokBatch::where('obat_id', $penerimaan->penerimaanDetail->first()->obat_id)->sole();

    $retur = app(ReturSupplierService::class)->simpan([
        'penerimaan_id' => $penerimaan->id,
        'alasan' => 'rusak',
        'tanggal' => today()->toDateString(),
        'detail' => [['stok_batch_id' => $batch->id, 'jumlah' => '4']],
    ], $oleh);
    app(ReturSupplierService::class)->kirim($retur, $oleh);
    app(ReturSupplierService::class)->terima($retur, $oleh);

    expect(daftarHistory(['status_pembayaran' => 'sebagian']))->toBe(['F-KREDIT']);
});

test('faktur batal hanya tampil pada saringan semua', function () {
    $oleh = User::factory()->create();
    $supplier = buatSupplierHistory();
    $penerimaan = buatFakturHistory($supplier, $oleh, 'F-BATAL', '2026-11-25');

    app(PenerimaanService::class)->batalkan($penerimaan, $oleh, 'Salah input');

    expect(daftarHistory())->toBe(['F-BATAL'])
        ->and(daftarHistory(['status_pembayaran' => 'belum_bayar']))->toBe([]);
});
