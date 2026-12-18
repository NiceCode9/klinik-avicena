<?php

use App\Models\Billing\Pembayaran;
use App\Models\Billing\Shift;
use App\Models\Billing\Tagihan;
use App\Models\Erm\Pemeriksaan;
use App\Models\Erm\Resep;
use App\Models\Master\Dokter;
use App\Models\Master\MetodeBayar;
use App\Models\Master\Obat;
use App\Models\Master\Pasien;
use App\Models\Master\Poli;
use App\Models\Master\Satuan;
use App\Models\Registrasi\Kunjungan;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Process;

uses(DatabaseMigrations::class);

test('pembayaran dan pembuatan resep paralel tidak sama-sama berhasil', function () {
    $poli = Poli::factory()->create(['kode' => 'INT', 'nama' => 'Poli Penyakit Dalam', 'aktif' => true]);
    $pasien = Pasien::factory()->create();
    $dokter = Dokter::factory()->create(['poli_id' => $poli->id]);
    $dokterUser = User::factory()->create(['dokter_id' => $dokter->id]);
    $kasir = User::factory()->create();
    Shift::create(['pengguna_id' => $kasir->id, 'status' => 'terbuka', 'dibuka_pada' => now()]);
    $metode = MetodeBayar::create(['nama' => 'Tunai', 'aktif' => true]);
    $kunjungan = Kunjungan::factory()->create([
        'pasien_id' => $pasien->id,
        'jenis_kunjungan' => 'poli',
        'status' => 'farmasi',
        'dibuat_oleh' => $dokterUser->id,
    ]);
    $pemeriksaan = Pemeriksaan::factory()->create([
        'kunjungan_id' => $kunjungan->id,
        'poli_id' => $poli->id,
        'dokter_id' => $dokter->id,
        'dikunci' => false,
    ]);
    $tagihan = Tagihan::create([
        'kunjungan_id' => $kunjungan->id,
        'no_tagihan' => 'TG-RACE-001',
        'jenis' => 'farmasi',
        'subtotal' => '100000',
        'diskon' => '0',
        'total' => '100000',
        'status' => 'belum_bayar',
    ]);
    $obat = Obat::create([
        'kode' => 'OBT-RACE',
        'nama' => 'Obat Race',
        'satuan_id' => Satuan::create(['nama' => 'Tablet Race'])->id,
        'golongan' => 'bebas',
        'aktif' => true,
    ]);

    $kode = <<<'PHP'
$base = $argv[1];
require $base.'/vendor/autoload.php';
$app = require $base.'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$mulai = (float) $argv[3];
$sisa = $mulai - microtime(true);

if ($sisa > 0) {
    usleep((int) ($sisa * 1000000));
}

try {
    if ($argv[2] === 'bayar') {
        app(\App\Services\Billing\PembayaranService::class)->bayar(
            \App\Models\Billing\Tagihan::findOrFail((int) $argv[4]),
            \App\Models\Master\MetodeBayar::findOrFail((int) $argv[5]),
            '100000',
            \App\Models\User::findOrFail((int) $argv[6]),
        );
        echo 'ok-bayar';
    } else {
        app(\App\Services\Erm\ResepService::class)->buatDenganItem(
            \App\Models\Erm\Pemeriksaan::findOrFail((int) $argv[7]),
            [[
                'jenis' => 'reguler', 'obat_id' => (int) $argv[8], 'jumlah' => 1,
                'dosis' => 1, 'satuan_dosis' => 'tablet', 'frekuensi' => 3,
                'periode' => 1, 'satuan_periode' => 'hari', 'kode_rute' => 'PO', 'lama_hari' => 5,
            ]],
            \App\Models\User::findOrFail((int) $argv[9]),
        );
        echo 'ok-resep';
    }
} catch (\InvalidArgumentException $e) {
    echo 'ditolak';
} catch (\Throwable $e) {
    echo 'gagal-'.(new \ReflectionClass($e))->getShortName();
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

    $mulai = (string) (microtime(true) + 1.5);
    $perintah = [
        [PHP_BINARY, '-r', $kode, '--', base_path(), 'bayar', $mulai, (string) $tagihan->id, (string) $metode->id, (string) $kasir->id, '', '', ''],
        [PHP_BINARY, '-r', $kode, '--', base_path(), 'resep', $mulai, '', '', '', (string) $pemeriksaan->id, (string) $obat->id, (string) $dokterUser->id],
    ];

    $proses = [];

    try {
        foreach ($perintah as $perintahSatu) {
            $proses[] = Process::env($env)
                ->path(base_path())
                ->timeout(60)
                ->start($perintahSatu);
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

    $adaPembayaran = Pembayaran::where('tagihan_id', $tagihan->id)->exists();
    $adaResep = Resep::where('pemeriksaan_id', $pemeriksaan->id)->exists();

    expect($keluaran)->toBe(['ditolak', $keluaran[1]])
        ->and(str_starts_with($keluaran[1], 'ok-'))->toBeTrue()
        ->and($adaPembayaran && $adaResep)->toBeFalse('Keduanya berhasil: pembayaran dan resep aktif sama-sama tercipta.');

    if ($keluaran[1] === 'ok-bayar') {
        expect($tagihan->fresh()->status)->toBe('lunas')
            ->and($pemeriksaan->fresh()->dikunci)->toBeTrue();
    }
})->group('concurrency');
