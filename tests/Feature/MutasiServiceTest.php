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
use Illuminate\Support\Facades\Schema;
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
        ->and(collect($semua)->firstWhere('referensi_id', $penjualan->id)->keterangan)
        ->toBe('PJ-UJI-1 | '.today()->format('d-m-Y').' | Pembeli Umum');

    $olehB = daftarMutasi(['petugas_id' => $userB->id]);

    expect($olehB)->not->toBeEmpty()
        ->and(collect($olehB)->every(fn ($m) => (int) $m->dibuat_oleh === $userB->id))->toBeTrue();
});

test('obat dan petugas terhapus tetap tampil bernama dan bisa disaring', function () {
    $user = User::factory()->create(['nama' => 'Petugas Terhapus']);
    $obat = buatObatMutasi('ObatMutasiAlpha');
    buatBatchMutasi($obat, '10');

    $batchId = MutasiStok::sole()->stok_batch_id;
    app(StokService::class)->kurangi($obat, '2', 'penjualan_umum', StokBatch::find($batchId)->penerimaanDetail, $user);

    $obat->delete();
    $user->delete();

    $hasil = daftarMutasi(['cari' => 'Alpha', 'petugas_id' => $user->id]);

    expect($hasil)->not->toBeEmpty()
        ->and($hasil[0]->obat?->nama)->toBe('ObatMutasiAlpha')
        ->and(collect($hasil)->contains(fn ($m) => $m->pembuat?->nama === 'Petugas Terhapus'))->toBeTrue();
});

test('batas rentang inklusif pada awal dan akhir hari dan total paginator benar', function () {
    $user = User::factory()->create();
    $obat = buatObatMutasi('ObatMutasiAlpha');
    $batch = buatBatchMutasi($obat, '100');

    $buatBaris = function (string $waktu) use ($batch, $obat, $user) {
        $m = MutasiStok::create([
            'stok_batch_id' => $batch->id,
            'obat_id' => $obat->id,
            'jenis_mutasi' => 'penjualan_umum',
            'jumlah' => '-1',
            'saldo_setelah' => '99.000',
            'referensi_tipe' => 'apt_penjualan_umum',
            'referensi_id' => 999,
            'dibuat_oleh' => $user->id,
        ]);
        $m->forceFill(['created_at' => $waktu])->saveQuietly();

        return $m;
    };

    $buatBaris(today()->startOfDay()->toDateTimeString());
    $buatBaris(today()->endOfDay()->toDateTimeString());
    $buatBaris(today()->addDay()->startOfDay()->toDateTimeString());

    $paginator = app(MutasiService::class)->daftar([
        'dari' => today()->toDateString(),
        'sampai' => today()->toDateString(),
        'cari' => null,
        'jenis_mutasi' => null,
        'petugas_id' => null,
    ]);

    // Baris penerimaan hari ini + dua baris batas = 3; baris besok terecualikan.
    expect($paginator->total())->toBe(3)
        ->and($paginator->perPage())->toBe(25);
});

test('pagination dua puluh lima per halaman dengan urutan id menurun', function () {
    $user = User::factory()->create();
    $obat = buatObatMutasi('ObatMutasiAlpha');
    $batch = buatBatchMutasi($obat, '100');

    for ($i = 0; $i < 25; $i++) {
        MutasiStok::create([
            'stok_batch_id' => $batch->id,
            'obat_id' => $obat->id,
            'jenis_mutasi' => 'penjualan_umum',
            'jumlah' => '-1',
            'saldo_setelah' => '99.000',
            'referensi_tipe' => 'apt_penjualan_umum',
            'referensi_id' => 999,
            'dibuat_oleh' => $user->id,
        ]);
    }

    $paginator = app(MutasiService::class)->daftar([
        'dari' => now()->startOfMonth()->toDateString(),
        'sampai' => today()->toDateString(),
        'cari' => null,
        'jenis_mutasi' => null,
        'petugas_id' => null,
    ]);

    expect($paginator->total())->toBe(26)
        ->and($paginator->perPage())->toBe(25)
        ->and($paginator->items())->toHaveCount(25)
        ->and($paginator->items()[0]->id)->toBeGreaterThan($paginator->items()[24]->id);
});

test('pencarian persen bersifat literal dan kata nol tetap menyaring', function () {
    $persen = buatObatMutasi('Obat%Mutasi');
    $nol = buatObatMutasi('Obat0Mutasi');
    $biasa = buatObatMutasi('ObatMutasiAlpha');
    buatBatchMutasi($persen, '10');
    buatBatchMutasi($nol, '10');
    buatBatchMutasi($biasa, '10');

    expect(daftarMutasi(['cari' => '%']))->toHaveCount(1)
        ->and(daftarMutasi(['cari' => '%'])[0]->obat_id)->toBe($persen->id)
        ->and(daftarMutasi(['cari' => '0']))->toHaveCount(1)
        ->and(daftarMutasi(['cari' => '0'])[0]->obat_id)->toBe($nol->id);
});

test('indeks created_at mutasi ada dan label jenis terpusat di model', function () {
    expect(Schema::hasIndex('apt_mutasi_stok', 'idx_apt_mutasi_created_at'))->toBeTrue()
        ->and(MutasiStok::JENIS_LABEL)->toHaveCount(9)
        ->and(MutasiStok::JENIS_LABEL['batal_penerimaan'])->toBe('Pembatalan Penerimaan')
        ->and(MutasiStok::JENIS_LABEL['opname_minus'])->toBe('Opname Kurang');
});
