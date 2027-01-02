<?php

use App\Models\Apotek\MutasiStok;
use App\Models\Apotek\StokBatch;
use App\Models\Master\Obat;
use App\Models\Master\Satuan;
use App\Models\User;
use App\Services\Apotek\StokAwalImporService;
use App\Services\Apotek\StokService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;

uses(RefreshDatabase::class);

function obatStokAwal(string $kode, string $nama): Obat
{
    $satuan = Satuan::firstOrCreate(['nama' => 'Tablet']);

    return Obat::create([
        'kode' => $kode,
        'nama' => $nama,
        'satuan_id' => $satuan->id,
        'golongan' => 'bebas',
        'margin_persen' => 20,
        'aktif' => true,
    ]);
}

function berkasStokAwal(string $isi): UploadedFile
{
    return UploadedFile::fake()->createWithContent('stok-awal.csv', $isi);
}

function headerStokAwal(): string
{
    return 'kode,nomor_batch,tanggal_kedaluwarsa,qty,harga_beli';
}

test('impor stok awal membuat batch multi-ED dengan mutasi stok_awal', function () {
    $obat = obatStokAwal('OBT001', 'PARACETAMOL 500');
    $berkas = berkasStokAwal(headerStokAwal()."\n"
        ."OBT001,B001,2027-06-01,100,5000\n"
        .'OBT001,B002,2028-01-15,50.5,5200');

    $ringkasan = app(StokAwalImporService::class)->impor($berkas, User::factory()->create());

    expect($ringkasan['ditambah'])->toBe(2)
        ->and($ringkasan['dilewati'])->toBe(0);

    $batch = StokBatch::where('obat_id', $obat->id)->orderBy('tanggal_kedaluwarsa')->get();
    expect($batch)->toHaveCount(2)
        ->and($batch[0]->nomor_bets)->toBe('B001')
        ->and($batch[0]->jumlah_sisa)->toBe('100.000')
        ->and($batch[0]->penerimaan_detail_id)->toBeNull()
        ->and($batch[1]->jumlah_sisa)->toBe('50.500')
        ->and(MutasiStok::where('obat_id', $obat->id)->where('jenis_mutasi', 'stok_awal')->count())->toBe(2)
        ->and(app(StokService::class)->saldo($obat))->toBe('150.500');
});

test('impor stok awal melewati baris tidak valid dan obat yang sudah punya batch', function () {
    $obat = obatStokAwal('OBT001', 'PARACETAMOL 500');
    $sudahAda = obatStokAwal('OBT002', 'IBUPROFEN 400');
    StokBatch::create([
        'obat_id' => $sudahAda->id,
        'nomor_bets' => 'LAMA1',
        'tanggal_kedaluwarsa' => '2027-01-01',
        'harga_beli' => 3000,
        'jumlah_masuk' => 10,
        'jumlah_sisa' => 10,
    ]);

    $berkas = berkasStokAwal(headerStokAwal()."\n"
        ."OBT001,B001,2027-06-01,100,5000\n"          // valid
        ."TIDAKADA,B001,2027-06-01,10,1000\n"          // kode tak dikenal
        ."OBT001,,2027-06-01,10,1000\n"                // nomor batch kosong
        ."OBT001,B002,01-06-2027,10,1000\n"            // format ED salah
        ."OBT001,B003,2020-01-01,10,1000\n"            // ED lampau
        ."OBT001,B004,2027-06-01,0,1000\n"             // qty nol
        ."OBT001,B005,2027-06-01,10,-5\n"              // harga negatif
        .'OBT002,B006,2027-06-01,10,1000');            // sudah punya batch

    $ringkasan = app(StokAwalImporService::class)->impor($berkas, User::factory()->create());

    expect($ringkasan['ditambah'])->toBe(1)
        ->and($ringkasan['dilewati'])->toBe(7)
        ->and(StokBatch::where('obat_id', $obat->id)->count())->toBe(1)
        ->and(StokBatch::where('obat_id', $sudahAda->id)->count())->toBe(1);
});

test('impor stok awal ulang tidak menggandakan batch', function () {
    obatStokAwal('OBT001', 'PARACETAMOL 500');
    $layanan = app(StokAwalImporService::class);
    $user = User::factory()->create();
    $isi = headerStokAwal()."\nOBT001,B001,2027-06-01,100,5000";

    $layanan->impor(berkasStokAwal($isi), $user);
    $kedua = $layanan->impor(berkasStokAwal($isi), $user);

    expect($kedua['ditambah'])->toBe(0)
        ->and($kedua['dilewati'])->toBe(1)
        ->and(StokBatch::count())->toBe(1);
});

test('template stok awal bisa diunduh dan halaman impor terlarang bagi hanya lihat', function () {
    $user = penggunaDenganIzin(['dasbor', 'apotek.stok']);

    $this->actingAs($user)->get(route('stok.impor.template'))
        ->assertOk()
        ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
        ->assertSee('kode,nomor_batch,tanggal_kedaluwarsa,qty,harga_beli');

    $this->actingAs($user)->get(route('stok.impor'))->assertOk();

    $hanyaLihat = penggunaHanyaLihat('apotek.stok');
    $this->actingAs($hanyaLihat)->get(route('stok.impor'))->assertForbidden();
    $this->actingAs($hanyaLihat)->get(route('stok.impor.template'))->assertForbidden();
});
