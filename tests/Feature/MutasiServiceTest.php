<?php

use App\Models\Apotek\MutasiStok;
use App\Models\Apotek\Opname;
use App\Models\Apotek\Penerimaan;
use App\Models\Apotek\PenerimaanDetail;
use App\Models\Apotek\PenjualanUmum;
use App\Models\Apotek\StokBatch;
use App\Models\Master\Obat;
use App\Models\Master\Satuan;
use App\Models\Master\Supplier;
use App\Models\User;
use App\Services\Apotek\MutasiService;
use App\Services\Apotek\StokService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function buatObatMutasi(string $nama): Obat
{
    $satuan = Satuan::firstOrCreate(['nama' => 'Tablet '.fake()->unique()->numerify('###')]);

    return Obat::create([
        'kode' => 'OBT-'.Str::upper(Str::random(6)),
        'nama' => $nama,
        'satuan_id' => $satuan->id,
        'golongan' => 'bebas',
        'aktif' => true,
    ]);
}

function buatBatchMutasi(Obat $obat, string $jumlah): StokBatch
{
    $supplier = Supplier::firstOrCreate(['nama' => 'Supplier Mutasi']);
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
        'tanggal_kedaluwarsa' => today()->addYear()->toDateString(),
        'jumlah' => $jumlah,
        'harga_beli' => '1000',
    ]);

    return app(StokService::class)->tambahBatch($detail);
}

function daftarMutasi(array $filter = []): array
{
    return app(MutasiService::class)->daftar($filter + [
        'dari' => now()->startOfMonth()->toDateString(),
        'sampai' => today()->toDateString(),
        'cari' => null,
        'jenis_mutasi' => null,
        'petugas_id' => null,
    ])->items();
}

test('daftar memuat mutasi bulan berjalan terbaru dulu dan mengecualikan bulan lalu', function () {
    $user = User::factory()->create();
    $obat = buatObatMutasi('ObatMutasiAlpha');
    $batch = buatBatchMutasi($obat, '100');

    MutasiStok::where('stok_batch_id', $batch->id)
        ->update(['created_at' => now()->subMonth()]);

    app(StokService::class)->kurangi($obat, '5', 'penjualan_umum', $batch->penerimaanDetail, $user);

    $hasil = daftarMutasi();

    expect($hasil)->toHaveCount(1)
        ->and($hasil[0]->jenis_mutasi)->toBe('penjualan_umum');
});

test('saring berdasarkan nama obat sebagian', function () {
    $obatA = buatObatMutasi('ObatMutasiAlpha');
    $obatB = buatObatMutasi('ObatMutasiBeta');
    buatBatchMutasi($obatA, '10');
    buatBatchMutasi($obatB, '10');

    expect(daftarMutasi(['cari' => 'Alpha']))->toHaveCount(1)
        ->and(daftarMutasi(['cari' => 'Alpha'])[0]->obat_id)->toBe($obatA->id);
});

test('saring jenis opname minus dan keterangan nomor opname', function () {
    $user = User::factory()->create();
    $obat = buatObatMutasi('ObatMutasiAlpha');
    $batch = buatBatchMutasi($obat, '100');
    $opname = Opname::create([
        'no_opname' => 'OP-UJI-1',
        'tanggal' => today(),
        'status' => 'final',
        'apoteker_id' => $user->id,
    ]);

    app(StokService::class)->sesuaikan($batch, '90', $opname, $user);

    $hasil = daftarMutasi(['jenis_mutasi' => 'opname_minus']);

    expect($hasil)->toHaveCount(1)
        ->and($hasil[0]->keterangan)->toBe('OP-UJI-1');
});

test('saring petugas dan keterangan penerimaan serta penjualan sama dengan kartu stok', function () {
    $userA = User::factory()->create();
    $userB = User::factory()->create();
    $obat = buatObatMutasi('ObatMutasiAlpha');
    $batch = buatBatchMutasi($obat, '100');

    app(StokService::class)->kurangi($obat, '5', 'penjualan_umum', $batch->penerimaanDetail, $userB);

    $penjualan = PenjualanUmum::create([
        'no_penjualan' => 'PJ-UJI-1',
        'tanggal' => today(),
        'total' => '5000',
        'status' => 'lunas',
        'petugas_id' => $userB->id,
        'nama_pembeli' => 'Pembeli Umum',
    ]);
    MutasiStok::create([
        'stok_batch_id' => $batch->id,
        'obat_id' => $obat->id,
        'jenis_mutasi' => 'penjualan_umum',
        'jumlah' => '-2',
        'saldo_setelah' => '93.000',
        'referensi_tipe' => 'apt_penjualan_umum',
        'referensi_id' => $penjualan->id,
        'dibuat_oleh' => $userB->id,
    ]);

    $semua = daftarMutasi();
    $perJenis = collect($semua)->keyBy('jenis_mutasi');

    expect($perJenis['penerimaan']->keterangan)->toBe('Supplier Mutasi')
        ->and(collect($semua)->contains(fn ($m) => str_contains($m->keterangan, 'PJ-UJI-1')))->toBeTrue()
        ->and(collect($semua)->contains(fn ($m) => str_contains($m->keterangan, 'Pembeli Umum')))->toBeTrue();

    $olehB = daftarMutasi(['petugas_id' => $userB->id]);

    expect($olehB)->not->toBeEmpty()
        ->and(collect($olehB)->every(fn ($m) => (int) $m->dibuat_oleh === $userB->id))->toBeTrue();
});
