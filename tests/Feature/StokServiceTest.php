<?php

use App\Models\Apotek\MutasiStok;
use App\Models\Apotek\Penerimaan;
use App\Models\Apotek\PenerimaanDetail;
use App\Models\Apotek\StokBatch;
use App\Models\Master\Obat;
use App\Models\Master\Satuan;
use App\Models\Master\Supplier;
use App\Services\Apotek\Exceptions\StokTidakCukupException;
use App\Services\Apotek\StokService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function buatObatStok(): Obat
{
    return Obat::create([
        'kode' => 'OBT-'.fake()->unique()->numerify('#####'),
        'nama' => 'Obat '.fake()->unique()->numerify('#####'),
        'satuan_id' => Satuan::create(['nama' => 'Tablet '.fake()->unique()->numerify('###')])->id,
        'golongan' => 'bebas',
    ]);
}

function terimaStok(Obat $obat, string $jumlah, string $kedaluwarsa): StokBatch
{
    $supplier = Supplier::firstOrCreate(['nama' => 'Supplier Stok']);
    $penerimaan = Penerimaan::create([
        'no_faktur' => 'F-'.fake()->unique()->numerify('######'),
        'supplier_id' => $supplier->id,
        'tanggal_faktur' => today(),
        'tanggal_terima' => today(),
    ]);
    $detail = PenerimaanDetail::create([
        'penerimaan_id' => $penerimaan->id,
        'obat_id' => $obat->id,
        'nomor_bets' => 'B-'.fake()->unique()->numerify('#####'),
        'tanggal_kedaluwarsa' => $kedaluwarsa,
        'jumlah' => $jumlah,
        'harga_beli' => '1000',
    ]);

    return app(StokService::class)->tambahBatch($detail);
}

test('tambah batch mencatat batch dan mutasi penerimaan', function () {
    $obat = buatObatStok();
    $batch = terimaStok($obat, '10', today()->addYear()->toDateString());

    expect($batch->jumlah_masuk)->toBe('10.000')
        ->and($batch->jumlah_sisa)->toBe('10.000');

    $mutasi = MutasiStok::where('stok_batch_id', $batch->id)->sole();

    expect($mutasi->jenis_mutasi)->toBe('penerimaan')
        ->and($mutasi->jumlah)->toBe('10.000')
        ->and($mutasi->saldo_setelah)->toBe('10.000')
        ->and($mutasi->referensi_tipe)->toBe('apt_penerimaan_detail')
        ->and($mutasi->referensi_id)->toBe($batch->penerimaan_detail_id);
});

test('kurangi memakai fefo lintas batch', function () {
    $obat = buatObatStok();
    $dekat = terimaStok($obat, '2', today()->addDays(10)->toDateString());
    $jauh = terimaStok($obat, '10', today()->addDays(30)->toDateString());
    $tengah = terimaStok($obat, '5', today()->addDays(20)->toDateString());

    $hasil = app(StokService::class)->kurangi($obat, '4', 'resep', $obat);

    expect(array_keys($hasil))->toBe([$dekat->id, $tengah->id])
        ->and(array_values($hasil))->toBe(['2.000', '2.000'])
        ->and($dekat->fresh()->jumlah_sisa)->toBe('0.000')
        ->and($tengah->fresh()->jumlah_sisa)->toBe('3.000')
        ->and($jauh->fresh()->jumlah_sisa)->toBe('10.000');
});

test('kurangi melewati batch kedaluwarsa', function () {
    $obat = buatObatStok();
    $kedaluwarsa = terimaStok($obat, '100', today()->subDay()->toDateString());
    $segar = terimaStok($obat, '5', today()->addMonth()->toDateString());

    $hasil = app(StokService::class)->kurangi($obat, '5', 'resep', $obat);

    expect(array_keys($hasil))->toBe([$segar->id])
        ->and($kedaluwarsa->fresh()->jumlah_sisa)->toBe('100.000')
        ->and(app(StokService::class)->saldo($obat))->toBe('0.000');

    expect(fn () => app(StokService::class)->kurangi($obat, '1', 'resep', $obat))
        ->toThrow(StokTidakCukupException::class);
});

test('stok kurang melempar exception tanpa mengubah saldo dan mutasi', function () {
    $obat = buatObatStok();
    $pertama = terimaStok($obat, '2', today()->addDays(10)->toDateString());
    $kedua = terimaStok($obat, '1', today()->addDays(20)->toDateString());
    $jumlahMutasi = MutasiStok::count();

    expect(fn () => app(StokService::class)->kurangi($obat, '4', 'resep', $obat))
        ->toThrow(StokTidakCukupException::class);

    expect($pertama->fresh()->jumlah_sisa)->toBe('2.000')
        ->and($kedua->fresh()->jumlah_sisa)->toBe('1.000')
        ->and(MutasiStok::count())->toBe($jumlahMutasi);
});

test('saldo hanya menghitung batch belum kedaluwarsa', function () {
    $obat = buatObatStok();
    terimaStok($obat, '3', today()->subDay()->toDateString());
    terimaStok($obat, '7.5', today()->addMonth()->toDateString());

    expect(app(StokService::class)->saldo($obat))->toBe('7.500');
});

test('kembalikan menambah batch asal dengan mutasi positif', function () {
    $obat = buatObatStok();
    $batch = terimaStok($obat, '10', today()->addMonth()->toDateString());
    $layanan = app(StokService::class);

    $layanan->kurangi($obat, '3', 'resep', $obat);
    $mutasi = $layanan->kembalikan($batch, '2', 'retur_pasien', $obat);

    expect($batch->fresh()->jumlah_sisa)->toBe('9.000')
        ->and($mutasi->jenis_mutasi)->toBe('retur_pasien')
        ->and($mutasi->jumlah)->toBe('2.000')
        ->and($mutasi->saldo_setelah)->toBe('9.000');
});

test('sesuaikan membuat mutasi opname sesuai selisih', function () {
    $obat = buatObatStok();
    $batch = terimaStok($obat, '10', today()->addMonth()->toDateString());
    $layanan = app(StokService::class);

    $kurang = $layanan->sesuaikan($batch, '7', $obat);

    expect($kurang->jenis_mutasi)->toBe('opname_minus')
        ->and($kurang->jumlah)->toBe('-3.000')
        ->and($batch->fresh()->jumlah_sisa)->toBe('7.000');

    $tambah = $layanan->sesuaikan($batch, '12', $obat);

    expect($tambah->jenis_mutasi)->toBe('opname_plus')
        ->and($tambah->jumlah)->toBe('5.000')
        ->and($batch->fresh()->jumlah_sisa)->toBe('12.000');

    $jumlahMutasi = MutasiStok::count();

    expect($layanan->sesuaikan($batch, '12', $obat))->toBeNull()
        ->and(MutasiStok::count())->toBe($jumlahMutasi);
});

test('kurangi dapat menunjuk batch kedaluwarsa untuk retur supplier', function () {
    $obat = buatObatStok();
    $kedaluwarsa = terimaStok($obat, '10', today()->subDay()->toDateString());

    $hasil = app(StokService::class)->kurangi($obat, '4', 'retur_supplier', $obat, null, $kedaluwarsa);

    expect(array_keys($hasil))->toBe([$kedaluwarsa->id])
        ->and($kedaluwarsa->fresh()->jumlah_sisa)->toBe('6.000');
});

test('invarian saldo batch sama dengan jumlah mutasi setelah operasi acak', function () {
    $obat = buatObatStok();
    $layanan = app(StokService::class);
    $batch = [
        terimaStok($obat, '5', today()->addDays(10)->toDateString()),
        terimaStok($obat, '5', today()->addDays(20)->toDateString()),
    ];

    mt_srand(20261115);

    for ($i = 0; $i < 30; $i++) {
        $aksi = mt_rand(0, 3);

        if ($aksi === 0) {
            $batch[] = terimaStok($obat, (string) mt_rand(1, 5), today()->addDays(mt_rand(1, 60))->toDateString());
        } elseif ($aksi === 1) {
            try {
                $layanan->kurangi($obat, (string) mt_rand(1, 4), 'resep', $obat);
            } catch (StokTidakCukupException) {
                // Urutan acak boleh kehabisan stok; invarian tetap harus benar.
            }
        } elseif ($aksi === 2) {
            $layanan->kembalikan($batch[array_rand($batch)], (string) mt_rand(1, 2), 'retur_pasien', $obat);
        } else {
            $layanan->sesuaikan($batch[array_rand($batch)], (string) mt_rand(0, 10), $obat);
        }
    }

    $semuaBatch = StokBatch::where('obat_id', $obat->id)->get();

    expect($semuaBatch)->not->toBeEmpty();

    foreach ($semuaBatch as $baris) {
        $jumlahMutasi = (string) MutasiStok::where('stok_batch_id', $baris->id)->sum('jumlah');

        expect(bccomp((string) $baris->jumlah_sisa, $jumlahMutasi, 3))->toBe(0)
            ->and(bccomp((string) $baris->jumlah_sisa, '0', 3))->toBeGreaterThanOrEqual(0);
    }
});

test('kuantitas tiga desimal utuh dari penerimaan sampai mutasi racikan', function () {
    $obat = buatObatStok();
    $batch = terimaStok($obat, '1.125', today()->addMonth()->toDateString());

    expect($batch->jumlah_masuk)->toBe('1.125')
        ->and($batch->jumlah_sisa)->toBe('1.125');

    $hasil = app(StokService::class)->kurangi($obat, '0.125', 'racikan', $obat);

    expect(array_values($hasil))->toBe(['0.125'])
        ->and($batch->fresh()->jumlah_sisa)->toBe('1.000')
        ->and(app(StokService::class)->saldo($obat))->toBe('1.000');

    $mutasi = MutasiStok::where('stok_batch_id', $batch->id)->where('jenis_mutasi', 'racikan')->sole();

    expect($mutasi->jumlah)->toBe('-0.125')
        ->and($mutasi->saldo_setelah)->toBe('1.000');
});
