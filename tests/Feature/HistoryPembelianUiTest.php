<?php

use App\Models\Apotek\Penerimaan;
use App\Models\Master\MetodeBayar;
use App\Models\Master\Obat;
use App\Models\Master\Satuan;
use App\Models\Master\Supplier;
use App\Services\Apotek\PembayaranSupplierService;
use App\Services\Apotek\PenerimaanService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    buatMenu('dasbor', 'dashboard', 'Dasbor');
    buatMenu('apotek.history_pembelian', 'history-pembelian.index', 'History Pembelian');
});

function buatFakturHistoryUi(Supplier $supplier, $oleh, string $noFaktur): Penerimaan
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
        'tanggal_faktur' => '2026-11-25',
        'tanggal_terima' => '2026-11-26',
        'tanggal_jatuh_tempo' => today()->addDays(30)->toDateString(),
        'detail' => [[
            'obat_id' => $obat->id,
            'nomor_bets' => 'B-'.fake()->unique()->numerify('#####'),
            'tanggal_kedaluwarsa' => today()->addYear()->toDateString(),
            'jumlah' => '10',
            'harga_beli' => '1000',
        ]],
    ], $oleh);
}

test('pengguna berizin lihat dapat membuka history dan melihat faktur beserta statusnya', function () {
    $pengguna = penggunaDenganIzin(['dasbor', 'apotek.history_pembelian']);
    $supplier = Supplier::create(['nama' => 'PT Farma']);
    buatFakturHistoryUi($supplier, $pengguna, 'F-HIST-UI-1');

    $this->actingAs($pengguna)
        ->get(route('history-pembelian.index'))
        ->assertOk()
        ->assertSee('F-HIST-UI-1')
        ->assertSee('Belum Bayar');
});

test('saringan status pembayaran lunas menyembunyikan faktur belum bayar', function () {
    $pengguna = penggunaDenganIzin(['dasbor', 'apotek.history_pembelian']);
    $supplier = Supplier::create(['nama' => 'PT Farma']);
    $metode = MetodeBayar::create(['nama' => 'Transfer Bank', 'aktif' => true]);
    $belum = buatFakturHistoryUi($supplier, $pengguna, 'F-HIST-BELUM');
    $lunas = buatFakturHistoryUi($supplier, $pengguna, 'F-HIST-LUNAS');

    app(PembayaranSupplierService::class)->bayar($lunas, [
        'tanggal_bayar' => today()->toDateString(),
        'jumlah_bayar' => '10000',
        'metode_bayar_id' => $metode->id,
    ], $pengguna);

    $this->actingAs($pengguna)
        ->get(route('history-pembelian.index', ['status_pembayaran' => 'lunas']))
        ->assertOk()
        ->assertSee('F-HIST-LUNAS')
        ->assertSee('Lunas')
        ->assertDontSee('F-HIST-BELUM');

    expect($belum->exists)->toBeTrue();
});

test('faktur batal tidak menampilkan label status bayar menyesatkan', function () {
    $pengguna = penggunaDenganIzin(['dasbor', 'apotek.history_pembelian']);
    $supplier = Supplier::create(['nama' => 'PT Farma']);
    $penerimaan = buatFakturHistoryUi($supplier, $pengguna, 'F-HIST-BATAL');

    app(PenerimaanService::class)->batalkan($penerimaan, $pengguna, 'Salah input');

    $response = $this->actingAs($pengguna)->get(route('history-pembelian.index'));

    $response->assertOk()->assertSee('Batal');
    expect(substr_count($response->getContent(), 'Belum Bayar'))->toBe(1);
});

test('pagination dua puluh per halaman pada saringan semua', function () {
    $pengguna = penggunaDenganIzin(['dasbor', 'apotek.history_pembelian']);
    $supplier = Supplier::create(['nama' => 'PT Farma']);

    foreach (range(1, 21) as $i) {
        buatFakturHistoryUi($supplier, $pengguna, sprintf('F-PAGE-%02d', $i));
    }

    $this->actingAs($pengguna)
        ->get(route('history-pembelian.index'))
        ->assertOk()
        ->assertSee('F-PAGE-21')
        ->assertSee('F-PAGE-02')
        ->assertDontSee('F-PAGE-01');

    $this->actingAs($pengguna)
        ->get(route('history-pembelian.index', ['page' => 2]))
        ->assertOk()
        ->assertSee('F-PAGE-01')
        ->assertDontSee('F-PAGE-21');
});

test('pengguna tanpa izin history mendapat 403', function () {
    $this->actingAs(penggunaDenganIzin(['dasbor']))
        ->get(route('history-pembelian.index'))
        ->assertForbidden();
});
