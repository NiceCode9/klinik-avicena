<?php

use App\Models\Apotek\Penerimaan;
use App\Models\Apotek\PenerimaanDetail;
use App\Models\Master\Obat;
use App\Models\Master\Satuan;
use App\Models\Master\Supplier;
use App\Services\Apotek\StokService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    buatMenu('dasbor', 'dashboard', 'Dasbor');
    buatMenu('apotek.kartu_stok', 'kartu-stok.index', 'Kartu Stock');
});

function buatObatKartuUi(bool $aktif = true): Obat
{
    $satuan = Satuan::firstOrCreate(['nama' => 'Tablet '.fake()->unique()->numerify('###')]);

    return Obat::create([
        'kode' => 'OBT-'.Str::upper(Str::random(6)),
        'nama' => 'Obat Kartu Ui',
        'satuan_id' => $satuan->id,
        'golongan' => 'bebas',
        'aktif' => $aktif,
    ]);
}

function buatMutasiKartuUi(Obat $obat): void
{
    $supplier = Supplier::firstOrCreate(['nama' => 'Supplier Kartu Ui']);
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
        'nomor_bets' => 'B-KARTU-1',
        'tanggal_kedaluwarsa' => today()->addYear()->toDateString(),
        'jumlah' => '100',
        'harga_beli' => '1000',
    ]);

    app(StokService::class)->tambahBatch($detail);
}

test('pengguna berizin lihat membuka halaman dan memilih obat termasuk nonaktif', function () {
    $pengguna = penggunaDenganIzin(['dasbor', 'apotek.kartu_stok']);
    buatObatKartuUi();
    buatObatKartuUi(aktif: false);

    $this->actingAs($pengguna)
        ->get(route('kartu-stok.index'))
        ->assertOk()
        ->assertSee('Obat Kartu Ui');
});

test('memilih obat menampilkan kartu dengan saldo awal dan baris mutasi', function () {
    $pengguna = penggunaDenganIzin(['dasbor', 'apotek.kartu_stok']);
    $obat = buatObatKartuUi();
    buatMutasiKartuUi($obat);

    $this->actingAs($pengguna)
        ->get(route('kartu-stok.index', [
            'obat_id' => $obat->id,
            'dari' => today()->toDateString(),
            'sampai' => today()->toDateString(),
        ]))
        ->assertOk()
        ->assertSee('Saldo Awal Periode')
        ->assertSee('Obat Masuk')
        ->assertSee('B-KARTU-1')
        ->assertSee('>100<', false);
});

test('periode terbalik setelah default diterapkan ditolak', function () {
    $pengguna = penggunaDenganIzin(['dasbor', 'apotek.kartu_stok']);
    $obat = buatObatKartuUi();

    $this->actingAs($pengguna)
        ->get(route('kartu-stok.index', ['obat_id' => $obat->id, 'sampai' => '2020-01-01']))
        ->assertSessionHasErrors('sampai');
});

test('pengguna tanpa izin kartu stok mendapat 403', function () {
    $this->actingAs(penggunaDenganIzin(['dasbor']))
        ->get(route('kartu-stok.index'))
        ->assertForbidden();
});
