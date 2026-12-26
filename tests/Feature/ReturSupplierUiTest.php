<?php

use App\Models\Apotek\Penerimaan;
use App\Models\Apotek\PenerimaanDetail;
use App\Models\Apotek\ReturSupplier;
use App\Models\Apotek\StokBatch;
use App\Models\Master\KategoriObat;
use App\Models\Master\Obat;
use App\Models\Master\Satuan;
use App\Models\Master\Supplier;
use App\Models\User;
use App\Services\Apotek\ReturSupplierService;
use App\Services\Apotek\StokService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->withoutVite());

function buatObatReturUi(): Obat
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

function buatPenerimaanReturUi(): Penerimaan
{
    $supplier = Supplier::firstOrCreate(['nama' => 'Supplier Uji']);

    return Penerimaan::create([
        'no_faktur' => 'F-'.Str::upper(Str::random(8)),
        'supplier_id' => $supplier->id,
        'tanggal_faktur' => today(),
        'tanggal_terima' => today(),
        'total' => '0',
    ]);
}

function buatBatchReturUi(Penerimaan $penerimaan, Obat $obat, string $jumlah, ?string $kedaluwarsa = null): StokBatch
{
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

test('rincian retur diterima menampilkan kredit tagihan', function () {
    $apoteker = penggunaDenganIzin(['dasbor', 'apotek.retur_supplier']);
    $penerimaan = buatPenerimaanReturUi();
    $obat = buatObatReturUi();
    $batch = buatBatchReturUi($penerimaan, $obat, '10');

    $retur = app(ReturSupplierService::class)->simpan([
        'penerimaan_id' => $penerimaan->id,
        'alasan' => 'rusak',
        'tanggal' => today()->toDateString(),
        'detail' => [['stok_batch_id' => $batch->id, 'jumlah' => '4']],
    ], $apoteker);
    app(ReturSupplierService::class)->kirim($retur, $apoteker);
    app(ReturSupplierService::class)->terima($retur, $apoteker);

    $this->actingAs($apoteker)
        ->get(route('retur-supplier.show', $retur))
        ->assertOk()
        ->assertSee('Kredit Tagihan')
        ->assertSee('40.000,00');
});

test('daftar faktur pada form retur hanya memuat faktur aktif', function () {
    $apoteker = penggunaDenganIzin(['dasbor', 'apotek.retur_supplier']);
    $aktif = buatPenerimaanReturUi();
    $batal = buatPenerimaanReturUi();
    $batal->update(['status' => 'batal']);

    $this->actingAs($apoteker)
        ->get(route('retur-supplier.create'))
        ->assertOk()
        ->assertSee($aktif->no_faktur)
        ->assertDontSee($batal->no_faktur);
});

test('apoteker dapat membuka daftar, form, dan memilih faktur', function () {
    $apoteker = penggunaDenganIzin(['dasbor', 'apotek.retur_supplier']);
    $penerimaan = buatPenerimaanReturUi();
    $obat = buatObatReturUi();
    buatBatchReturUi($penerimaan, $obat, '10');

    $this->actingAs($apoteker)->get(route('retur-supplier.index'))->assertOk();
    $this->actingAs($apoteker)->get(route('retur-supplier.create'))->assertOk();

    $this->actingAs($apoteker)
        ->get(route('retur-supplier.create', ['penerimaan_id' => $penerimaan->id]))
        ->assertOk()
        ->assertSee($penerimaan->no_faktur)
        ->assertSee('Paracetamol');
});

test('pengguna tanpa izin retur ditolak', function () {
    $user = penggunaDenganIzin(['dasbor']);

    $this->actingAs($user)->get(route('retur-supplier.index'))->assertForbidden();
    $this->actingAs($user)->post(route('retur-supplier.store'), [])->assertForbidden();
});

test('pengguna hanya lihat tidak dapat membuat atau mengirim retur', function () {
    $user = penggunaHanyaLihat('apotek.retur_supplier');
    $penerimaan = buatPenerimaanReturUi();
    $obat = buatObatReturUi();
    $batch = buatBatchReturUi($penerimaan, $obat, '10');
    $retur = app(ReturSupplierService::class)->simpan([
        'penerimaan_id' => $penerimaan->id,
        'alasan' => 'rusak',
        'tanggal' => today()->toDateString(),
        'detail' => [['stok_batch_id' => $batch->id, 'jumlah' => '1']],
    ], User::factory()->create());

    $this->actingAs($user)->get(route('retur-supplier.index'))->assertOk();
    $this->actingAs($user)->get(route('retur-supplier.create'))->assertForbidden();
    $this->actingAs($user)->post(route('retur-supplier.kirim', $retur))->assertForbidden();
});

test('store menyimpan draf tanpa memotong stok dan mengarahkan ke detail', function () {
    $apoteker = penggunaDenganIzin(['dasbor', 'apotek.retur_supplier']);
    $penerimaan = buatPenerimaanReturUi();
    $obat = buatObatReturUi();
    $batch = buatBatchReturUi($penerimaan, $obat, '10');

    $response = $this->actingAs($apoteker)->post(route('retur-supplier.store'), [
        'penerimaan_id' => $penerimaan->id,
        'alasan' => 'rusak',
        'tanggal' => today()->toDateString(),
        'detail' => [['stok_batch_id' => $batch->id, 'jumlah' => '3']],
    ]);

    $retur = ReturSupplier::firstOrFail();

    $response->assertRedirect(route('retur-supplier.show', $retur));
    expect($retur->status)->toBe('draf')
        ->and((float) $batch->fresh()->jumlah_sisa)->toBe(10.0);
});

test('jumlah melebihi sisa menampilkan error dan tidak menyimpan', function () {
    $apoteker = penggunaDenganIzin(['dasbor', 'apotek.retur_supplier']);
    $penerimaan = buatPenerimaanReturUi();
    $obat = buatObatReturUi();
    $batch = buatBatchReturUi($penerimaan, $obat, '2');

    $this->actingAs($apoteker)
        ->from(route('retur-supplier.create', ['penerimaan_id' => $penerimaan->id]))
        ->post(route('retur-supplier.store'), [
            'penerimaan_id' => $penerimaan->id,
            'alasan' => 'rusak',
            'tanggal' => today()->toDateString(),
            'detail' => [['stok_batch_id' => $batch->id, 'jumlah' => '3']],
        ])
        ->assertRedirect(route('retur-supplier.create', ['penerimaan_id' => $penerimaan->id]))
        ->assertSessionHasErrors('retur');

    expect(ReturSupplier::count())->toBe(0);
});

test('batch kedaluwarsa tampil di form dan boleh dikirim', function () {
    $apoteker = penggunaDenganIzin(['dasbor', 'apotek.retur_supplier']);
    $penerimaan = buatPenerimaanReturUi();
    $obat = buatObatReturUi();
    $batch = buatBatchReturUi($penerimaan, $obat, '10', today()->subDay()->toDateString());

    $this->actingAs($apoteker)
        ->get(route('retur-supplier.create', ['penerimaan_id' => $penerimaan->id]))
        ->assertOk()
        ->assertSee($batch->nomor_bets);

    $this->actingAs($apoteker)->post(route('retur-supplier.store'), [
        'penerimaan_id' => $penerimaan->id,
        'alasan' => 'kedaluwarsa',
        'tanggal' => today()->toDateString(),
        'detail' => [['stok_batch_id' => $batch->id, 'jumlah' => '2']],
    ]);

    $retur = ReturSupplier::firstOrFail();
    $this->actingAs($apoteker)->post(route('retur-supplier.kirim', $retur));

    expect($retur->fresh()->status)->toBe('dikirim')
        ->and((float) $batch->fresh()->jumlah_sisa)->toBe(8.0);
});

test('halaman detail menampilkan nomor, batch, dan tombol sesuai status', function () {
    $apoteker = penggunaDenganIzin(['dasbor', 'apotek.retur_supplier']);
    $penerimaan = buatPenerimaanReturUi();
    $obat = buatObatReturUi();
    $batch = buatBatchReturUi($penerimaan, $obat, '10');
    $retur = app(ReturSupplierService::class)->simpan([
        'penerimaan_id' => $penerimaan->id,
        'alasan' => 'rusak',
        'tanggal' => today()->toDateString(),
        'detail' => [['stok_batch_id' => $batch->id, 'jumlah' => '3']],
    ], $apoteker);

    $this->actingAs($apoteker)
        ->get(route('retur-supplier.show', $retur))
        ->assertOk()
        ->assertSee($retur->no_retur)
        ->assertSee($batch->nomor_bets)
        ->assertSee('Kirim')
        ->assertSee('Ubah');

    $this->actingAs($apoteker)->post(route('retur-supplier.kirim', $retur));

    $this->actingAs($apoteker)
        ->get(route('retur-supplier.show', $retur))
        ->assertOk()
        ->assertSee('Terima')
        ->assertSee('Batal');
});

test('kirim dan batal dari halaman detail mengubah stok', function () {
    $apoteker = penggunaDenganIzin(['dasbor', 'apotek.retur_supplier']);
    $penerimaan = buatPenerimaanReturUi();
    $obat = buatObatReturUi();
    $batch = buatBatchReturUi($penerimaan, $obat, '10');
    $retur = app(ReturSupplierService::class)->simpan([
        'penerimaan_id' => $penerimaan->id,
        'alasan' => 'rusak',
        'tanggal' => today()->toDateString(),
        'detail' => [['stok_batch_id' => $batch->id, 'jumlah' => '3']],
    ], $apoteker);

    $this->actingAs($apoteker)
        ->post(route('retur-supplier.kirim', $retur))
        ->assertRedirect(route('retur-supplier.show', $retur));

    expect((float) $batch->fresh()->jumlah_sisa)->toBe(7.0);

    $this->actingAs($apoteker)
        ->post(route('retur-supplier.batal', $retur))
        ->assertRedirect(route('retur-supplier.show', $retur));

    expect($retur->fresh()->status)->toBe('batal')
        ->and((float) $batch->fresh()->jumlah_sisa)->toBe(10.0);
});

test('apoteker dapat mengubah draf dan stok tidak berubah', function () {
    $apoteker = penggunaDenganIzin(['dasbor', 'apotek.retur_supplier']);
    $penerimaan = buatPenerimaanReturUi();
    $obat = buatObatReturUi();
    $batchA = buatBatchReturUi($penerimaan, $obat, '10');
    $batchB = buatBatchReturUi($penerimaan, $obat, '10');
    $retur = app(ReturSupplierService::class)->simpan([
        'penerimaan_id' => $penerimaan->id,
        'alasan' => 'rusak',
        'tanggal' => today()->toDateString(),
        'detail' => [['stok_batch_id' => $batchA->id, 'jumlah' => '3']],
    ], $apoteker);

    $this->actingAs($apoteker)
        ->get(route('retur-supplier.edit', $retur))
        ->assertOk()
        ->assertSee('Ubah Retur Supplier')
        ->assertSee('name="_method"', false)
        ->assertSee('name="detail[0][jumlah]"', false)
        ->assertSee('value="3.000"', false);

    $this->actingAs($apoteker)
        ->put(route('retur-supplier.update', $retur), [
            'penerimaan_id' => $penerimaan->id,
            'alasan' => 'cacat',
            'tanggal' => today()->toDateString(),
            'detail' => [['stok_batch_id' => $batchA->id, 'jumlah' => '99']],
        ])
        ->assertRedirect(route('retur-supplier.edit', $retur))
        ->assertSessionHasErrors('retur');

    $this->actingAs($apoteker)
        ->get(route('retur-supplier.edit', $retur))
        ->assertOk()
        ->assertSee('value="99"', false);

    $this->actingAs($apoteker)
        ->put(route('retur-supplier.update', $retur), [
            'penerimaan_id' => $penerimaan->id,
            'alasan' => 'cacat',
            'tanggal' => today()->toDateString(),
            'catatan' => 'Diubah',
            'detail' => [['stok_batch_id' => $batchB->id, 'jumlah' => '2']],
        ])
        ->assertRedirect(route('retur-supplier.show', $retur));

    expect($retur->fresh()->alasan)->toBe('cacat')
        ->and($retur->fresh()->returSupplierDetail()->firstOrFail()->stok_batch_id)->toBe($batchB->id)
        ->and((float) $batchA->fresh()->jumlah_sisa)->toBe(10.0)
        ->and((float) $batchB->fresh()->jumlah_sisa)->toBe(10.0);
});

test('retur yang sudah dikirim tidak dapat diubah', function () {
    $apoteker = penggunaDenganIzin(['dasbor', 'apotek.retur_supplier']);
    $penerimaan = buatPenerimaanReturUi();
    $obat = buatObatReturUi();
    $batch = buatBatchReturUi($penerimaan, $obat, '10');
    $retur = app(ReturSupplierService::class)->simpan([
        'penerimaan_id' => $penerimaan->id,
        'alasan' => 'rusak',
        'tanggal' => today()->toDateString(),
        'detail' => [['stok_batch_id' => $batch->id, 'jumlah' => '3']],
    ], $apoteker);
    app(ReturSupplierService::class)->kirim($retur, $apoteker);

    $this->actingAs($apoteker)->get(route('retur-supplier.edit', $retur))->assertForbidden();
    $this->actingAs($apoteker)->put(route('retur-supplier.update', $retur), [
        'penerimaan_id' => $penerimaan->id,
        'alasan' => 'cacat',
        'tanggal' => today()->toDateString(),
        'detail' => [['stok_batch_id' => $batch->id, 'jumlah' => '1']],
    ])->assertForbidden();

    expect($retur->fresh()->status)->toBe('dikirim');
});

test('pengguna hanya lihat tidak dapat mengubah draf', function () {
    $user = penggunaHanyaLihat('apotek.retur_supplier');
    $penerimaan = buatPenerimaanReturUi();
    $obat = buatObatReturUi();
    $batch = buatBatchReturUi($penerimaan, $obat, '10');
    $retur = app(ReturSupplierService::class)->simpan([
        'penerimaan_id' => $penerimaan->id,
        'alasan' => 'rusak',
        'tanggal' => today()->toDateString(),
        'detail' => [['stok_batch_id' => $batch->id, 'jumlah' => '3']],
    ], User::factory()->create());

    $this->actingAs($user)->get(route('retur-supplier.edit', $retur))->assertForbidden();
    $this->actingAs($user)->put(route('retur-supplier.update', $retur), [
        'penerimaan_id' => $penerimaan->id,
        'alasan' => 'cacat',
        'tanggal' => today()->toDateString(),
        'detail' => [['stok_batch_id' => $batch->id, 'jumlah' => '1']],
    ])->assertForbidden();
});

test('pencarian faktur lama menemukan faktur di luar seratus terbaru', function () {
    $apoteker = penggunaDenganIzin(['dasbor', 'apotek.retur_supplier']);
    $supplier = Supplier::firstOrCreate(['nama' => 'Supplier Uji']);

    $target = Penerimaan::create([
        'no_faktur' => 'F-LAMA-UNIK',
        'supplier_id' => $supplier->id,
        'tanggal_faktur' => today(),
        'tanggal_terima' => today(),
        'total' => '0',
    ]);

    for ($i = 1; $i <= 100; $i++) {
        Penerimaan::create([
            'no_faktur' => 'F-BARU-'.$i,
            'supplier_id' => $supplier->id,
            'tanggal_faktur' => today(),
            'tanggal_terima' => today(),
            'total' => '0',
        ]);
    }

    $this->actingAs($apoteker)
        ->get(route('retur-supplier.create'))
        ->assertOk()
        ->assertDontSee($target->no_faktur);

    $this->actingAs($apoteker)
        ->get(route('retur-supplier.create', ['q' => 'LAMA-UNIK']))
        ->assertOk()
        ->assertSee($target->no_faktur);
});

test('batch draf dengan sisa nol tetap tampil saat ubah', function () {
    $apoteker = penggunaDenganIzin(['dasbor', 'apotek.retur_supplier']);
    $penerimaan = buatPenerimaanReturUi();
    $obat = buatObatReturUi();
    $batch = buatBatchReturUi($penerimaan, $obat, '10');
    $retur = app(ReturSupplierService::class)->simpan([
        'penerimaan_id' => $penerimaan->id,
        'alasan' => 'rusak',
        'tanggal' => today()->toDateString(),
        'detail' => [['stok_batch_id' => $batch->id, 'jumlah' => '3']],
    ], $apoteker);

    $batch->update(['jumlah_sisa' => '0']);

    $this->actingAs($apoteker)
        ->get(route('retur-supplier.edit', $retur))
        ->assertOk()
        ->assertSee($batch->nomor_bets)
        ->assertSee('Sisa 0');

    $this->actingAs($apoteker)
        ->put(route('retur-supplier.update', $retur), [
            'penerimaan_id' => $penerimaan->id,
            'alasan' => 'rusak',
            'tanggal' => today()->toDateString(),
            'detail' => [['stok_batch_id' => $batch->id, 'jumlah' => '3']],
        ])
        ->assertRedirect(route('retur-supplier.edit', $retur))
        ->assertSessionHasErrors('retur');

    expect($retur->fresh()->returSupplierDetail()->count())->toBe(1);
});

test('pencarian faktur menemukan supplier yang sudah dihapus', function () {
    $apoteker = penggunaDenganIzin(['dasbor', 'apotek.retur_supplier']);
    $supplier = Supplier::create(['nama' => 'Supplier Lama']);
    $target = Penerimaan::create([
        'no_faktur' => 'F-SUP-LAMA',
        'supplier_id' => $supplier->id,
        'tanggal_faktur' => today(),
        'tanggal_terima' => today(),
        'total' => '0',
    ]);
    $supplier->delete();

    $this->actingAs($apoteker)
        ->get(route('retur-supplier.create', ['q' => 'Supplier Lama']))
        ->assertOk()
        ->assertSee($target->no_faktur);
});
