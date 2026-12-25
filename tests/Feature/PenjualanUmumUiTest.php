<?php

use App\Models\Apotek\Penerimaan;
use App\Models\Apotek\PenerimaanDetail;
use App\Models\Apotek\PenjualanUmum;
use App\Models\Apotek\StokBatch;
use App\Models\Master\KategoriObat;
use App\Models\Master\Obat;
use App\Models\Master\Pasien;
use App\Models\Master\Satuan;
use App\Models\Master\Supplier;
use App\Services\Apotek\PenjualanUmumService;
use App\Services\Apotek\StokService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->withoutVite());

function buatObatJualUi(?string $margin = '20.00'): Obat
{
    $kategori = KategoriObat::firstOrCreate(['nama' => 'Umum']);
    $satuan = Satuan::firstOrCreate(['nama' => 'tablet']);

    return Obat::create([
        'kode' => 'OBT-'.Str::upper(Str::random(6)),
        'nama' => 'Paracetamol',
        'kategori_obat_id' => $kategori->id,
        'satuan_id' => $satuan->id,
        'golongan' => 'bebas',
        'margin_persen' => $margin,
        'aktif' => true,
    ]);
}

function buatBatchJualUi(Obat $obat, string $jumlah, string $hna, ?string $ppn = null, ?string $kedaluwarsa = null): StokBatch
{
    $supplier = Supplier::firstOrCreate(['nama' => 'Supplier Uji']);
    $penerimaan = Penerimaan::create([
        'no_faktur' => 'F-'.Str::upper(Str::random(8)),
        'supplier_id' => $supplier->id,
        'tanggal_faktur' => today(),
        'tanggal_terima' => today(),
        'ppn_persen' => $ppn,
        'total' => '0',
    ]);
    $detail = PenerimaanDetail::create([
        'penerimaan_id' => $penerimaan->id,
        'obat_id' => $obat->id,
        'nomor_bets' => 'B-'.Str::upper(Str::random(6)),
        'tanggal_kedaluwarsa' => $kedaluwarsa ?? today()->addYear()->toDateString(),
        'jumlah' => $jumlah,
        'harga_beli' => $hna,
    ]);

    return app(StokService::class)->tambahBatch($detail);
}

test('apoteker dapat membuka daftar dan form penjualan', function () {
    $apoteker = penggunaDenganIzin(['dasbor', 'apotek.penjualan']);

    $this->actingAs($apoteker)->get(route('penjualan-umum.index'))->assertOk();
    $this->actingAs($apoteker)->get(route('penjualan-umum.create'))->assertOk();
});

test('pengguna tanpa izin penjualan ditolak', function () {
    $user = penggunaDenganIzin(['dasbor']);

    $this->actingAs($user)->get(route('penjualan-umum.index'))->assertForbidden();
    $this->actingAs($user)->post(route('penjualan-umum.store'), [])->assertForbidden();
});

test('pengguna hanya lihat tidak dapat membuka form', function () {
    $user = penggunaHanyaLihat('apotek.penjualan');

    $this->actingAs($user)->get(route('penjualan-umum.index'))->assertOk();
    $this->actingAs($user)->get(route('penjualan-umum.create'))->assertForbidden();
});

test('store menyimpan penjualan dan mengarahkan ke detail', function () {
    $apoteker = penggunaDenganIzin(['dasbor', 'apotek.penjualan']);
    $obat = buatObatJualUi();
    buatBatchJualUi($obat, '10', '10000');

    $response = $this->actingAs($apoteker)->post(route('penjualan-umum.store'), [
        'nama_pembeli' => 'Budi',
        'detail' => [['obat_id' => $obat->id, 'jumlah' => '2']],
    ]);

    $penjualan = PenjualanUmum::firstOrFail();

    $response->assertRedirect(route('penjualan-umum.show', $penjualan));
    expect((float) $penjualan->total)->toBe(24000.0);
});

test('nama pembeli wajib bila pasien tidak dipilih', function () {
    $apoteker = penggunaDenganIzin(['dasbor', 'apotek.penjualan']);
    $obat = buatObatJualUi();
    buatBatchJualUi($obat, '10', '10000');

    $this->actingAs($apoteker)
        ->from(route('penjualan-umum.create'))
        ->post(route('penjualan-umum.store'), [
            'nama_pembeli' => '   ',
            'detail' => [['obat_id' => $obat->id, 'jumlah' => '1']],
        ])
        ->assertRedirect(route('penjualan-umum.create'))
        ->assertSessionHasErrors('nama_pembeli');

    expect(PenjualanUmum::count())->toBe(0);
});

test('stok kurang menampilkan pesan error dan tidak menyimpan', function () {
    $apoteker = penggunaDenganIzin(['dasbor', 'apotek.penjualan']);
    $obat = buatObatJualUi();
    buatBatchJualUi($obat, '1', '10000');

    $this->actingAs($apoteker)
        ->from(route('penjualan-umum.create'))
        ->post(route('penjualan-umum.store'), [
            'nama_pembeli' => 'Budi',
            'detail' => [['obat_id' => $obat->id, 'jumlah' => '5']],
        ])
        ->assertRedirect(route('penjualan-umum.create'))
        ->assertSessionHasErrors('penjualan');

    expect(PenjualanUmum::count())->toBe(0);
});

test('pencarian pasien mengembalikan nama dan nomor rekam medis', function () {
    $apoteker = penggunaDenganIzin(['dasbor', 'apotek.penjualan']);
    $pasien = Pasien::factory()->create(['nama_lengkap' => 'Siti Aminah']);

    $this->actingAs($apoteker)
        ->getJson(route('penjualan-umum.cari-pasien', ['q' => 'Siti']))
        ->assertOk()
        ->assertJsonFragment([
            'id' => $pasien->id,
            'no_rekam_medis' => $pasien->no_rekam_medis,
            'nama_lengkap' => 'Siti Aminah',
        ]);
});

test('halaman detail menampilkan nomor, batch, dan total', function () {
    $apoteker = penggunaDenganIzin(['dasbor', 'apotek.penjualan']);
    $obat = buatObatJualUi('20.00');
    $batch = buatBatchJualUi($obat, '10', '10000', '10');
    $penjualan = app(PenjualanUmumService::class)->simpan([
        'nama_pembeli' => 'Budi',
        'detail' => [['obat_id' => $obat->id, 'jumlah' => '2']],
    ], $apoteker);

    $this->actingAs($apoteker)
        ->get(route('penjualan-umum.show', $penjualan))
        ->assertOk()
        ->assertSee($penjualan->no_penjualan)
        ->assertSee($batch->nomor_bets)
        ->assertSee('26.400');
});

test('jumlah lebih dari dua desimal ditolak tanpa memotong stok', function () {
    $apoteker = penggunaDenganIzin(['dasbor', 'apotek.penjualan']);
    $obat = buatObatJualUi();
    buatBatchJualUi($obat, '10', '10000');

    $this->actingAs($apoteker)
        ->from(route('penjualan-umum.create'))
        ->post(route('penjualan-umum.store'), [
            'nama_pembeli' => 'Budi',
            'detail' => [['obat_id' => $obat->id, 'jumlah' => '1.999']],
        ])
        ->assertRedirect(route('penjualan-umum.create'))
        ->assertSessionHasErrors('detail.0.jumlah');

    expect(PenjualanUmum::count())->toBe(0);
});

test('store json mengembalikan url bayar tagihan baru', function () {
    $apoteker = penggunaDenganIzin(['dasbor', 'apotek.penjualan']);
    $obat = buatObatJualUi();
    buatBatchJualUi($obat, '10', '10000');

    $response = $this->actingAs($apoteker)->postJson(route('penjualan-umum.store'), [
        'nama_pembeli' => 'Budi',
        'detail' => [['obat_id' => $obat->id, 'jumlah' => '2']],
    ]);

    $penjualan = PenjualanUmum::firstOrFail();

    $response->assertOk()
        ->assertJson(['url_bayar' => route('apotek-kasir.bayar.form', $penjualan->tagihan)]);

    expect($penjualan->tagihan->jenis)->toBe('farmasi')
        ->and($penjualan->tagihan->status)->toBe('belum_bayar');
});

test('store json tidak valid dibalas 422 tanpa menyimpan', function () {
    $apoteker = penggunaDenganIzin(['dasbor', 'apotek.penjualan']);
    $obat = buatObatJualUi();
    buatBatchJualUi($obat, '10', '10000');

    $this->actingAs($apoteker)->postJson(route('penjualan-umum.store'), [
        'nama_pembeli' => '   ',
        'detail' => [['obat_id' => $obat->id, 'jumlah' => '1']],
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('nama_pembeli');

    expect(PenjualanUmum::count())->toBe(0);
});

test('store json stok kurang dibalas 422 dengan pesan', function () {
    $apoteker = penggunaDenganIzin(['dasbor', 'apotek.penjualan']);
    $obat = buatObatJualUi();
    buatBatchJualUi($obat, '1', '10000');

    $response = $this->actingAs($apoteker)->postJson(route('penjualan-umum.store'), [
        'nama_pembeli' => 'Budi',
        'detail' => [['obat_id' => $obat->id, 'jumlah' => '5']],
    ]);

    $response->assertUnprocessable();
    expect(Str::contains((string) $response->json('message'), 'tidak mencukupi'))->toBeTrue();

    expect(PenjualanUmum::count())->toBe(0);
});
