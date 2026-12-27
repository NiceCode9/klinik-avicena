<?php

use App\Models\Apotek\Penerimaan;
use App\Models\Apotek\PenerimaanDetail;
use App\Models\Master\Obat;
use App\Models\Master\Satuan;
use App\Models\Master\Supplier;
use App\Models\User;
use App\Services\Apotek\StokService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    buatMenu('dasbor', 'dashboard', 'Dasbor');
    buatMenu('apotek.mutasi_penyesuaian', 'mutasi-penyesuaian.index', 'Mutasi & Penyesuaian');
    buatMenu('apotek.opname', 'opname.index', 'Stock Opname');
});

function buatMutasiUi(User $oleh): void
{
    $satuan = Satuan::firstOrCreate(['nama' => 'Tablet '.fake()->unique()->numerify('###')]);
    $obat = Obat::create([
        'kode' => 'OBT-'.Str::upper(Str::random(6)),
        'nama' => 'Obat Mutasi Ui',
        'satuan_id' => $satuan->id,
        'golongan' => 'bebas',
        'aktif' => true,
    ]);
    $supplier = Supplier::firstOrCreate(['nama' => 'Supplier Mutasi Ui']);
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
        'nomor_bets' => 'B-MUTASI-1',
        'tanggal_kedaluwarsa' => today()->addYear()->toDateString(),
        'jumlah' => '100',
        'harga_beli' => '1000',
    ]);

    app(StokService::class)->tambahBatch($detail, $oleh);
}

test('pengguna berizin lihat dapat membuka halaman dan melihat jalan pintas opname', function () {
    $pengguna = penggunaDenganIzin(['dasbor', 'apotek.mutasi_penyesuaian', 'apotek.opname']);
    buatMutasiUi($pengguna);

    $this->actingAs($pengguna)
        ->get(route('mutasi-penyesuaian.index'))
        ->assertOk()
        ->assertSee('Obat Mutasi Ui')
        ->assertSee('Penyesuaian stok via Stock Opname')
        ->assertSee('Supplier Mutasi Ui');
});

test('jalan pintas opname sembunyi tanpa izin lihat opname', function () {
    $pengguna = penggunaDenganIzin(['dasbor', 'apotek.mutasi_penyesuaian']);
    buatMutasiUi($pengguna);

    $this->actingAs($pengguna)
        ->get(route('mutasi-penyesuaian.index'))
        ->assertOk()
        ->assertDontSee('Penyesuaian stok via Stock Opname');
});

test('saringan cari lewat query string menyembunyikan baris tak cocok', function () {
    $pengguna = penggunaDenganIzin(['dasbor', 'apotek.mutasi_penyesuaian']);
    buatMutasiUi($pengguna);

    $this->actingAs($pengguna)
        ->get(route('mutasi-penyesuaian.index', ['cari' => 'Mutasi Ui']))
        ->assertOk()
        ->assertSee('Obat Mutasi Ui');

    $this->actingAs($pengguna)
        ->get(route('mutasi-penyesuaian.index', ['cari' => 'TidakAdaObatIni']))
        ->assertOk()
        ->assertDontSee('Obat Mutasi Ui');
});

test('pengguna tanpa izin mutasi mendapat 403', function () {
    $this->actingAs(penggunaDenganIzin(['dasbor']))
        ->get(route('mutasi-penyesuaian.index'))
        ->assertForbidden();
});
