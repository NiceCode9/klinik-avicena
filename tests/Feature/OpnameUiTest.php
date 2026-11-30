<?php

use App\Models\Apotek\Opname;
use App\Models\Apotek\Penerimaan;
use App\Models\Apotek\PenerimaanDetail;
use App\Models\Apotek\StokBatch;
use App\Models\Master\KategoriObat;
use App\Models\Master\Obat;
use App\Models\Master\Satuan;
use App\Models\Master\Supplier;
use App\Services\Apotek\OpnameService;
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

test('halaman detail menampilkan snapshot dan form stok fisik', function () {
    $apoteker = penggunaDenganIzin(['dasbor', 'apotek.opname']);
    $obat = buatObatOpnameUi();
    $batch = buatBatchOpnameUi($obat, '10');
    $opname = app(OpnameService::class)->simpan(dataOpnameUi(), $apoteker);

    $this->actingAs($apoteker)
        ->get(route('opname.show', $opname))
        ->assertOk()
        ->assertSee($opname->no_opname)
        ->assertSee($batch->nomor_bets)
        ->assertSee('Simpan Draf')
        ->assertSee('Final');
});

test('update menyimpan stok fisik lalu final mengubah stok', function () {
    $apoteker = penggunaDenganIzin(['dasbor', 'apotek.opname']);
    $obat = buatObatOpnameUi();
    $batchNaik = buatBatchOpnameUi($obat, '10');
    $batchTurun = buatBatchOpnameUi($obat, '10');
    $opname = app(OpnameService::class)->simpan(dataOpnameUi(), $apoteker);
    $detail = $opname->opnameDetail->keyBy('stok_batch_id');

    $this->actingAs($apoteker)->post(route('opname.update', $opname), [
        'detail' => [
            $detail[$batchNaik->id]->id => ['stok_fisik' => '12', 'keterangan' => null],
            $detail[$batchTurun->id]->id => ['stok_fisik' => '7', 'keterangan' => null],
        ],
    ])->assertRedirect(route('opname.show', $opname));

    expect((float) $batchNaik->fresh()->jumlah_sisa)->toBe(10.0);

    $this->actingAs($apoteker)->post(route('opname.final', $opname), [
        'detail' => [
            $detail[$batchNaik->id]->id => ['stok_fisik' => '12', 'keterangan' => null],
            $detail[$batchTurun->id]->id => ['stok_fisik' => '7', 'keterangan' => null],
        ],
    ])->assertRedirect(route('opname.show', $opname));

    expect($opname->fresh()->status)->toBe('final')
        ->and((float) $batchNaik->fresh()->jumlah_sisa)->toBe(12.0)
        ->and((float) $batchTurun->fresh()->jumlah_sisa)->toBe(7.0);
});

test('halaman draf menampilkan peringatan bila stok sistem berubah', function () {
    $apoteker = penggunaDenganIzin(['dasbor', 'apotek.opname']);
    $obat = buatObatOpnameUi();
    $batch = buatBatchOpnameUi($obat, '10');
    $opname = app(OpnameService::class)->simpan(dataOpnameUi(), $apoteker);
    $batch->update(['jumlah_sisa' => '7']);

    $this->actingAs($apoteker)
        ->get(route('opname.show', $opname))
        ->assertOk()
        ->assertSee('Stok sistem berubah');
});

test('opname final tidak menampilkan form dan tidak dapat difinalkan lagi', function () {
    $apoteker = penggunaDenganIzin(['dasbor', 'apotek.opname']);
    $obat = buatObatOpnameUi();
    $batch = buatBatchOpnameUi($obat, '10');
    $opname = app(OpnameService::class)->simpan(dataOpnameUi(), $apoteker);
    $detail = $opname->opnameDetail->firstOrFail();
    app(OpnameService::class)->perbarui($opname, ['detail' => [
        $detail->id => ['stok_fisik' => '8', 'keterangan' => null],
    ]], $apoteker);
    app(OpnameService::class)->finalkan($opname, $apoteker);

    $this->actingAs($apoteker)
        ->get(route('opname.show', $opname))
        ->assertOk()
        ->assertDontSee('name="detail[', false)
        ->assertDontSee('Simpan Draf');

    $this->actingAs($apoteker)->post(route('opname.final', $opname), [
        'detail' => [
            $detail->id => ['stok_fisik' => '8', 'keterangan' => null],
        ],
    ])->assertForbidden();

    expect((float) $batch->fresh()->jumlah_sisa)->toBe(8.0);
});

test('pengguna hanya lihat tidak melihat form input opname', function () {
    $user = penggunaHanyaLihat('apotek.opname');
    $apoteker = penggunaDenganIzin(['dasbor', 'apotek.opname']);
    $obat = buatObatOpnameUi();
    buatBatchOpnameUi($obat, '10');
    $opname = app(OpnameService::class)->simpan(dataOpnameUi(), $apoteker);

    $this->actingAs($user)
        ->get(route('opname.show', $opname))
        ->assertOk()
        ->assertDontSee('name="detail[', false)
        ->assertDontSee('Simpan Draf');
});

test('form create menampilkan draf aktif dan tidak menampilkan form baru', function () {
    $apoteker = penggunaDenganIzin(['dasbor', 'apotek.opname']);
    $obat = buatObatOpnameUi();
    buatBatchOpnameUi($obat, '10');
    $opname = app(OpnameService::class)->simpan(dataOpnameUi(), $apoteker);

    $this->actingAs($apoteker)
        ->get(route('opname.create'))
        ->assertOk()
        ->assertSee($opname->no_opname)
        ->assertDontSee('name="tanggal"', false);
});

test('muat batch baru menambahkan batch ke draf', function () {
    $apoteker = penggunaDenganIzin(['dasbor', 'apotek.opname']);
    $obat = buatObatOpnameUi();
    buatBatchOpnameUi($obat, '10');
    $opname = app(OpnameService::class)->simpan(dataOpnameUi(), $apoteker);
    $baru = buatBatchOpnameUi($obat, '7');

    $this->actingAs($apoteker)
        ->post(route('opname.muat-batch', $opname))
        ->assertRedirect(route('opname.show', $opname));

    $this->actingAs($apoteker)
        ->get(route('opname.show', $opname))
        ->assertOk()
        ->assertSee($baru->nomor_bets);
});

test('batal draf mengubah status dan mengizinkan opname baru', function () {
    $apoteker = penggunaDenganIzin(['dasbor', 'apotek.opname']);
    $obat = buatObatOpnameUi();
    $batch = buatBatchOpnameUi($obat, '10');
    $opname = app(OpnameService::class)->simpan(dataOpnameUi(), $apoteker);

    $this->actingAs($apoteker)
        ->post(route('opname.batal', $opname))
        ->assertRedirect(route('opname.show', $opname));

    expect($opname->fresh()->status)->toBe('batal')
        ->and((float) $batch->fresh()->jumlah_sisa)->toBe(10.0);

    $this->actingAs($apoteker)
        ->get(route('opname.create'))
        ->assertOk()
        ->assertSee('name="tanggal"', false);
});
