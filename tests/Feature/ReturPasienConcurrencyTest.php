<?php

use App\Models\Apotek\MutasiStok;
use App\Models\Apotek\Penerimaan;
use App\Models\Apotek\PenerimaanDetail;
use App\Models\Apotek\ReturPasien;
use App\Models\Apotek\StokBatch;
use App\Models\Master\KategoriObat;
use App\Models\Master\Obat;
use App\Models\Master\Pasien;
use App\Models\Master\Satuan;
use App\Models\Master\Supplier;
use App\Models\Sys\Pengaturan;
use App\Models\User;
use App\Services\Apotek\PenjualanUmumService;
use App\Services\Apotek\ReturPasienService;
use App\Services\Apotek\StokService;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;

uses(DatabaseMigrations::class);

function buatObatReturKonkuren(): Obat
{
    $kategori = KategoriObat::firstOrCreate(['nama' => 'Umum']);
    $satuan = Satuan::firstOrCreate(['nama' => 'tablet']);

    return Obat::create([
        'kode' => 'OBT-'.Str::upper(Str::random(6)),
        'nama' => 'Paracetamol',
        'kategori_obat_id' => $kategori->id,
        'satuan_id' => $satuan->id,
        'golongan' => 'bebas',
        'margin_persen' => '20.00',
        'aktif' => true,
    ]);
}

function buatBatchReturKonkuren(Obat $obat, string $jumlah): StokBatch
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
        'tanggal_kedaluwarsa' => today()->addYear()->toDateString(),
        'jumlah' => $jumlah,
        'harga_beli' => '10000',
    ]);

    return app(StokService::class)->tambahBatch($detail);
}

test('dua persetujuan paralel tidak melebihi jumlah sumber', function () {
    Pengaturan::create([
        'kunci' => 'retur_pasien_diizinkan',
        'nilai' => '1',
        'keterangan' => 'Uji konkurensi',
    ]);

    $user = User::factory()->create();
    $pasien = Pasien::factory()->create();
    $obat = buatObatReturKonkuren();
    $batch = buatBatchReturKonkuren($obat, '10');
    $penjualan = app(PenjualanUmumService::class)->simpan([
        'pasien_id' => $pasien->id,
        'detail' => [['obat_id' => $obat->id, 'jumlah' => '4']],
    ], $user);

    $data = [
        'pasien_id' => $pasien->id,
        'sumber_tipe' => 'penjualan',
        'sumber_id' => $penjualan->id,
        'alasan' => 'Obat tidak cocok',
        'tanggal' => today()->toDateString(),
        'obat_utuh' => true,
        'detail' => [['stok_batch_id' => $batch->id, 'jumlah' => '3']],
    ];

    $pertama = app(ReturPasienService::class)->simpan($data, $user);
    $kedua = app(ReturPasienService::class)->simpan($data, $user);

    $kode = <<<'PHP'
$base = $argv[1];
require $base.'/vendor/autoload.php';
$app = require $base.'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$retur = \App\Models\Apotek\ReturPasien::findOrFail((int) $argv[2]);
$user = \App\Models\User::findOrFail((int) $argv[3]);
$mulai = (float) $argv[4];
$sisa = $mulai - microtime(true);

if ($sisa > 0) {
    usleep((int) ($sisa * 1000000));
}

try {
    app(\App\Services\Apotek\ReturPasienService::class)->setujui($retur, $user);
    echo 'ok';
} catch (\InvalidArgumentException $e) {
    echo 'tolak';
}
PHP;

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
        foreach ([$pertama->id, $kedua->id] as $id) {
            $proses[] = Process::env($env)
                ->path(base_path())
                ->timeout(30)
                ->start([
                    PHP_BINARY,
                    '-r',
                    $kode,
                    '--',
                    base_path(),
                    (string) $id,
                    (string) $user->id,
                    (string) (microtime(true) + 1.5),
                ]);
        }

        $hasil = array_map(fn ($proses) => $proses->wait(), $proses);
    } finally {
        foreach ($proses as $proses) {
            if ($proses->running()) {
                $proses->stop();
            }
        }
    }

    expect([
        $hasil[0]->exitCode(),
        trim($hasil[0]->output()),
        trim($hasil[0]->errorOutput()),
        $hasil[1]->exitCode(),
        trim($hasil[1]->output()),
        trim($hasil[1]->errorOutput()),
    ])->toBe([0, 'ok', '', 0, 'tolak', '']);

    $keluaran = collect($hasil)
        ->map(fn ($hasil) => trim($hasil->output()))
        ->sort()
        ->values()
        ->all();

    expect($keluaran)->toBe(['ok', 'tolak'])
        ->and(ReturPasien::whereNotNull('disetujui_oleh')->count())->toBe(1)
        ->and((float) $batch->fresh()->jumlah_sisa)->toBe(9.0)
        ->and(MutasiStok::where('jenis_mutasi', 'retur_pasien')->count())->toBe(1);
})->group('concurrency');
