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
    buatMenu('apotek.jatuh_tempo', 'jatuh-tempo.index', 'Jatuh Tempo');
});

function buatFakturTempoUi(Supplier $supplier, $oleh, string $noFaktur, string $jatuhTempo): Penerimaan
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

test('pengguna berizin lihat dapat membuka halaman dan melihat pemberitahuan tenggat', function () {
    $pengguna = penggunaDenganIzin(['dasbor', 'apotek.jatuh_tempo']);
    $supplier = Supplier::create(['nama' => 'PT Farma']);
    buatFakturTempoUi($supplier, $pengguna, 'F-TEMPO-UI-1', today()->addDays(5)->toDateString());

    $this->actingAs($pengguna)
        ->get(route('jatuh-tempo.index'))
        ->assertOk()
        ->assertSee('F-TEMPO-UI-1')
        ->assertSee('Faktur ini akan jatuh tempo dalam 5 hari')
        ->assertSee('Lewat Tempo');
});

test('tampilan sudah dilunasi menampilkan tulisan sudah dilunasi', function () {
    $pengguna = penggunaDenganIzin(['dasbor', 'apotek.jatuh_tempo']);
    $supplier = Supplier::create(['nama' => 'PT Farma']);
    $metode = MetodeBayar::create(['nama' => 'Transfer Bank', 'aktif' => true]);
    $penerimaan = buatFakturTempoUi($supplier, $pengguna, 'F-TEMPO-LUNAS', today()->toDateString());

    app(PembayaranSupplierService::class)->bayar($penerimaan, [
        'tanggal_bayar' => today()->toDateString(),
        'jumlah_bayar' => '10000',
        'metode_bayar_id' => $metode->id,
    ], $pengguna);

    $this->actingAs($pengguna)
        ->get(route('jatuh-tempo.index'))
        ->assertOk()
        ->assertDontSee('F-TEMPO-LUNAS');

    $this->actingAs($pengguna)
        ->get(route('jatuh-tempo.index', ['tampilan' => 'lunas']))
        ->assertOk()
        ->assertSee('F-TEMPO-LUNAS')
        ->assertSee('Sudah Dilunasi');
});

test('faktur lewat tempo menampilkan badge Lewat Jatuh Tempo di kolom status', function () {
    $pengguna = penggunaDenganIzin(['dasbor', 'apotek.jatuh_tempo']);
    $supplier = Supplier::create(['nama' => 'PT Farma']);
    buatFakturTempoUi($supplier, $pengguna, 'F-TEMPO-LEWAT', today()->subDay()->toDateString());

    $this->actingAs($pengguna)
        ->get(route('jatuh-tempo.index'))
        ->assertOk()
        ->assertSee('Lewat Jatuh Tempo');
});

test('pengguna tanpa izin jatuh tempo mendapat 403', function () {
    $this->actingAs(penggunaDenganIzin(['dasbor']))
        ->get(route('jatuh-tempo.index'))
        ->assertForbidden();
});
