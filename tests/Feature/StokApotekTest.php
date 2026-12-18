<?php

use App\Models\Apotek\MutasiStok;
use App\Models\Apotek\StokBatch;
use App\Models\Master\Obat;
use App\Models\Master\Satuan;
use App\Models\Sys\Pengaturan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

function buatObatHalamanStok(string $nama, string $stokMinimum = '5'): Obat
{
    return Obat::create([
        'kode' => 'OBT-'.fake()->unique()->numerify('#####'),
        'nama' => $nama,
        'satuan_id' => Satuan::firstOrCreate(['nama' => 'Tablet'])->id,
        'golongan' => 'bebas',
        'stok_minimum' => $stokMinimum,
    ]);
}

function buatBatchHalamanStok(Obat $obat, string $jumlah, string $kedaluwarsa): StokBatch
{
    return StokBatch::create([
        'obat_id' => $obat->id,
        'nomor_bets' => 'B-'.fake()->unique()->numerify('#####'),
        'tanggal_kedaluwarsa' => $kedaluwarsa,
        'harga_beli' => '1000',
        'jumlah_masuk' => $jumlah,
        'jumlah_sisa' => $jumlah,
    ]);
}

test('stok tersedia hanya menjumlah batch yang belum kedaluwarsa', function () {
    $obat = buatObatHalamanStok('Paracetamol');
    buatBatchHalamanStok($obat, '10', today()->addYear()->toDateString());
    buatBatchHalamanStok($obat, '5', today()->subDay()->toDateString());

    $response = $this->actingAs(penggunaDenganIzin(['apotek.stok']))
        ->get(route('stok.index'))
        ->assertOk();

    expect($response->viewData('data')->first()->stok_tersedia)->toBe('10.000');
});

test('obat dengan hanya batch kedaluwarsa tampil dengan stok tersedia nol', function () {
    $obat = buatObatHalamanStok('Obat Kedaluwarsa');
    buatBatchHalamanStok($obat, '7', today()->subDay()->toDateString());

    $response = $this->actingAs(penggunaDenganIzin(['apotek.stok']))
        ->get(route('stok.index'))
        ->assertOk();

    expect($response->viewData('data')->first()->stok_tersedia)->toBe('0.000');
});

test('filter menipis hanya menampilkan obat dengan stok di bawah minimum', function () {
    $menipis = buatObatHalamanStok('Obat Menipis', '5');
    buatBatchHalamanStok($menipis, '2', today()->addYear()->toDateString());

    $aman = buatObatHalamanStok('Obat Aman', '5');
    buatBatchHalamanStok($aman, '10', today()->addYear()->toDateString());

    $response = $this->actingAs(penggunaDenganIzin(['apotek.stok']))
        ->get(route('stok.index', ['filter' => 'menipis']))
        ->assertOk();

    expect($response->viewData('data')->pluck('nama')->all())->toBe(['Obat Menipis']);
});

test('filter kedaluwarsa memakai ambang hari dari pengaturan', function () {
    Pengaturan::create(['kunci' => 'batas_peringatan_kedaluwarsa_hari', 'nilai' => '30']);

    $dekat = buatObatHalamanStok('Obat Dekat');
    buatBatchHalamanStok($dekat, '5', today()->addDays(10)->toDateString());

    $jauh = buatObatHalamanStok('Obat Jauh');
    buatBatchHalamanStok($jauh, '5', today()->addDays(60)->toDateString());

    $habis = buatObatHalamanStok('Obat Habis');
    buatBatchHalamanStok($habis, '0', today()->addDays(5)->toDateString());

    $kedaluwarsa = buatObatHalamanStok('Obat Sudah Kedaluwarsa');
    buatBatchHalamanStok($kedaluwarsa, '5', today()->subDay()->toDateString());

    $response = $this->actingAs(penggunaDenganIzin(['apotek.stok']))
        ->get(route('stok.index', ['filter' => 'kedaluwarsa']))
        ->assertOk();

    expect($response->viewData('data')->pluck('nama')->all())->toBe(['Obat Dekat']);
});

test('pencarian nama obat menyaring daftar stok', function () {
    buatObatHalamanStok('Paracetamol');
    buatObatHalamanStok('Amoxicillin');

    $response = $this->actingAs(penggunaDenganIzin(['apotek.stok']))
        ->get(route('stok.index', ['cari' => 'para']))
        ->assertOk();

    expect($response->viewData('data')->pluck('nama')->all())->toBe(['Paracetamol']);
});

test('index stok tidak menimbulkan N+1', function () {
    foreach (range(1, 5) as $i) {
        $obat = buatObatHalamanStok('Obat '.$i);
        buatBatchHalamanStok($obat, '10', today()->addYear()->toDateString());
    }

    $user = penggunaDenganIzin(['apotek.stok']);

    DB::enableQueryLog();
    $this->actingAs($user)->get(route('stok.index'))->assertOk();
    $queries = DB::getQueryLog();
    DB::disableQueryLog();

    expect(count($queries))->toBeLessThanOrEqual(10);
});

test('detail stok menampilkan batch dan kartu stok', function () {
    $obat = buatObatHalamanStok('Paracetamol');
    $batch = buatBatchHalamanStok($obat, '10', today()->addYear()->toDateString());

    MutasiStok::create([
        'stok_batch_id' => $batch->id,
        'obat_id' => $obat->id,
        'jenis_mutasi' => 'penerimaan',
        'jumlah' => '10',
        'saldo_setelah' => '10',
    ]);

    $response = $this->actingAs(penggunaDenganIzin(['apotek.stok']))
        ->get(route('stok.show', $obat))
        ->assertOk()
        ->assertSee($batch->nomor_bets);

    expect($response->viewData('mutasi')->total())->toBe(1);
});

test('kartu stok dapat disaring per batch', function () {
    $obat = buatObatHalamanStok('Paracetamol');
    $batchA = buatBatchHalamanStok($obat, '10', today()->addYear()->toDateString());
    $batchB = buatBatchHalamanStok($obat, '20', today()->addMonths(6)->toDateString());

    foreach ([$batchA, $batchB] as $batch) {
        MutasiStok::create([
            'stok_batch_id' => $batch->id,
            'obat_id' => $obat->id,
            'jenis_mutasi' => 'penerimaan',
            'jumlah' => $batch->jumlah_masuk,
            'saldo_setelah' => $batch->jumlah_sisa,
        ]);
    }

    $user = penggunaDenganIzin(['apotek.stok']);

    $semua = $this->actingAs($user)->get(route('stok.show', $obat))->assertOk();
    expect($semua->viewData('mutasi')->total())->toBe(2);

    $satu = $this->actingAs($user)
        ->get(route('stok.show', ['obat' => $obat, 'batch' => $batchA->id]))
        ->assertOk();
    expect($satu->viewData('mutasi')->total())->toBe(1);
});

test('filter batch dari obat lain ditolak', function () {
    $obat = buatObatHalamanStok('Paracetamol');
    buatBatchHalamanStok($obat, '10', today()->addYear()->toDateString());

    $obatLain = buatObatHalamanStok('Amoxicillin');
    $batchLain = buatBatchHalamanStok($obatLain, '10', today()->addYear()->toDateString());

    $this->actingAs(penggunaDenganIzin(['apotek.stok']))
        ->get(route('stok.show', ['obat' => $obat, 'batch' => $batchLain->id]))
        ->assertNotFound();
});

test('banner stok memakai angka live, bukan cache harian', function () {
    $menipis = buatObatHalamanStok('Obat Menipis', '5');
    buatBatchHalamanStok($menipis, '2', today()->addYear()->toDateString());

    Cache::put('apotek.peringatan_stok', [
        'dihitung_pada' => now()->subDay()->toDateTimeString(),
        'menipis' => 99,
        'kedaluwarsa' => 99,
        'batas_hari' => 90,
    ], now()->addDay());

    $response = $this->actingAs(penggunaDenganIzin(['apotek.stok']))
        ->get(route('stok.index'))
        ->assertOk();

    expect($response->viewData('peringatan')['menipis'])->toBe(1)
        ->and($response->viewData('peringatan')['kedaluwarsa'])->toBe(0);
});

test('command peringatan stok mencetak ringkasan tanpa menulis cache', function () {
    Pengaturan::create(['kunci' => 'batas_peringatan_kedaluwarsa_hari', 'nilai' => '30']);

    $menipis = buatObatHalamanStok('Obat Menipis', '5');
    buatBatchHalamanStok($menipis, '2', today()->addDays(10)->toDateString());

    $aman = buatObatHalamanStok('Obat Aman', '5');
    buatBatchHalamanStok($aman, '10', today()->addDays(100)->toDateString());

    $this->artisan('apotek:peringatan-stok')
        ->expectsOutput('Peringatan stok: 1 obat menipis, 1 batch mendekati kedaluwarsa (30 hari).')
        ->assertSuccessful();

    expect(Cache::has('apotek.peringatan_stok'))->toBeFalse();
});
