<?php

use App\Models\Apotek\MutasiStok;
use App\Models\Apotek\Penerimaan;
use App\Models\Apotek\PenerimaanDetail;
use App\Models\Apotek\PenjualanUmum;
use App\Models\Apotek\StokBatch;
use App\Models\Master\Obat;
use App\Models\Master\Satuan;
use App\Models\Master\Supplier;
use App\Services\Apotek\StokService;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Process;

uses(DatabaseMigrations::class);

function buatObatKonkurenStok(): Obat
{
    return Obat::create([
        'kode' => 'OBT-KONKUREN',
        'nama' => 'Obat Konkuren',
        'satuan_id' => Satuan::create(['nama' => 'Tablet Konkuren'])->id,
        'golongan' => 'bebas',
    ]);
}

function terimaStokKonkuren(Obat $obat, string $jumlah): StokBatch
{
    $supplier = Supplier::create(['nama' => 'Supplier Konkuren']);
    $penerimaan = Penerimaan::create([
        'no_faktur' => 'F-KONKUREN',
        'supplier_id' => $supplier->id,
        'tanggal_faktur' => today(),
        'tanggal_terima' => today(),
    ]);
    $detail = PenerimaanDetail::create([
        'penerimaan_id' => $penerimaan->id,
        'obat_id' => $obat->id,
        'nomor_bets' => 'B-KONKUREN',
        'tanggal_kedaluwarsa' => today()->addYear()->toDateString(),
        'jumlah' => $jumlah,
        'harga_beli' => '1000',
    ]);

    return app(StokService::class)->tambahBatch($detail);
}

test('dua pengeluaran paralel tidak membuat stok negatif', function () {
    $obat = buatObatKonkurenStok();
    $batch = terimaStokKonkuren($obat, '10');
    $penjualan = PenjualanUmum::create([
        'no_penjualan' => 'PJ-KONKUREN',
        'tanggal' => today(),
        'status' => 'draf',
    ]);

    $kode = <<<'PHP'
$base = $argv[1];
require $base.'/vendor/autoload.php';
$app = require $base.'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$obat = \App\Models\Master\Obat::findOrFail((int) $argv[2]);
$penjualan = \App\Models\Apotek\PenjualanUmum::findOrFail((int) $argv[3]);
$mulai = (float) $argv[4];
$sisa = $mulai - microtime(true);

if ($sisa > 0) {
    usleep((int) ($sisa * 1000000));
}

try {
    app(\App\Services\Apotek\StokService::class)->kurangi($obat, '8', 'penjualan_umum', $penjualan);
    echo 'ok';
} catch (\App\Services\Apotek\Exceptions\StokTidakCukupException $e) {
    echo 'kurang';
}
PHP;

    $perintah = [
        PHP_BINARY,
        '-r',
        $kode,
        '--',
        base_path(),
        (string) $obat->id,
        (string) $penjualan->id,
        (string) (microtime(true) + 1.5),
    ];

    $env = [
        'APP_ENV' => 'testing',
        'APP_KEY' => (string) config('app.key'),
        'DB_CONNECTION' => (string) config('database.default'),
        'DB_HOST' => (string) config('database.connections.mysql.host'),
        'DB_PORT' => (string) config('database.connections.mysql.port'),
        'DB_DATABASE' => (string) config('database.connections.mysql.database'),
        'DB_USERNAME' => (string) config('database.connections.mysql.username'),
        'DB_PASSWORD' => (string) config('database.connections.mysql.password'),
        'DB_URL' => '',
        'CACHE_STORE' => 'array',
        'SESSION_DRIVER' => 'array',
        'QUEUE_CONNECTION' => 'sync',
    ];

    $proses = [];

    try {
        foreach ([1, 2] as $_) {
            $proses[] = Process::env($env)
                ->path(base_path())
                ->timeout(30)
                ->start($perintah);
        }

        $hasil = array_map(fn ($proses) => $proses->wait(), $proses);
    } finally {
        foreach ($proses as $proses) {
            if ($proses->running()) {
                $proses->stop();
            }
        }
    }

    expect($hasil[0]->exitCode())->toBe(0)
        ->and($hasil[1]->exitCode())->toBe(0);

    $keluaran = collect($hasil)
        ->map(fn ($hasil) => trim($hasil->output()))
        ->sort()
        ->values()
        ->all();

    $saldoAkhir = (string) $batch->fresh()->jumlah_sisa;
    $jumlahMutasi = (string) MutasiStok::where('stok_batch_id', $batch->id)->sum('jumlah');

    expect($keluaran)->toBe(['kurang', 'ok'])
        ->and($saldoAkhir)->toBe('2.000')
        ->and(MutasiStok::where('jenis_mutasi', 'penjualan_umum')->count())->toBe(1)
        ->and(StokBatch::where('obat_id', $obat->id)->where('jumlah_sisa', '<', 0)->count())->toBe(0)
        ->and(bccomp($saldoAkhir, $jumlahMutasi, 3))->toBe(0);
})->group('concurrency');
