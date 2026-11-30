<?php

use App\Models\Apotek\Opname;
use App\Models\Apotek\Penerimaan;
use App\Models\Apotek\PenerimaanDetail;
use App\Models\Apotek\StokBatch;
use App\Models\Master\KategoriObat;
use App\Models\Master\Obat;
use App\Models\Master\Satuan;
use App\Models\Master\Supplier;
use App\Services\Apotek\StokService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->withoutVite());

function buatObatOpnameUi(): Obat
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

function buatBatchOpnameUi(Obat $obat, string $jumlah, ?string $kedaluwarsa = null): StokBatch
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

function dataOpnameUi(): array
{
    return [
        'tanggal' => today()->toDateString(),
        'catatan' => 'Opname bulanan',
    ];
}

test('apoteker dapat membuka daftar dan form opname', function () {
    $apoteker = penggunaDenganIzin(['dasbor', 'apotek.opname']);

    $this->actingAs($apoteker)->get(route('opname.index'))->assertOk();
    $this->actingAs($apoteker)->get(route('opname.create'))->assertOk();
});

test('store membuat draf dan mengarahkan ke detail tanpa mengubah stok', function () {
    $apoteker = penggunaDenganIzin(['dasbor', 'apotek.opname']);
    $obat = buatObatOpnameUi();
    $batch = buatBatchOpnameUi($obat, '10');

    $response = $this->actingAs($apoteker)->post(route('opname.store'), dataOpnameUi());

    $opname = Opname::firstOrFail();

    $response->assertRedirect(route('opname.show', $opname));
    expect($opname->status)->toBe('draf')
        ->and((float) $batch->fresh()->jumlah_sisa)->toBe(10.0);
});

test('pengguna tanpa izin opname ditolak', function () {
    $user = penggunaDenganIzin(['dasbor']);

    $this->actingAs($user)->get(route('opname.index'))->assertForbidden();
    $this->actingAs($user)->post(route('opname.store'), [])->assertForbidden();
});

test('pengguna hanya lihat tidak dapat membuat opname', function () {
    $user = penggunaHanyaLihat('apotek.opname');

    $this->actingAs($user)->get(route('opname.index'))->assertOk();
    $this->actingAs($user)->get(route('opname.create'))->assertForbidden();
});
