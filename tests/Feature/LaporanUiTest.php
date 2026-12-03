<?php

use App\Models\Billing\Pembayaran;
use App\Models\Billing\Shift;
use App\Models\Billing\Tagihan;
use App\Models\Master\MetodeBayar;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    buatMenu('dasbor', 'dashboard', 'Dasbor');
});

test('admin dapat membuka empat halaman laporan', function () {
    $admin = penggunaDenganIzin([
        'dasbor', 'laporan.shift', 'laporan.apotek', 'laporan.lab', 'laporan.setoran_dokter',
    ]);

    foreach (['laporan-shift.index', 'laporan-apotek.index', 'laporan-lab.index', 'laporan-setoran-dokter.index'] as $rute) {
        $this->actingAs($admin)->get(route($rute))->assertOk();
    }
});

test('pengguna tanpa izin laporan ditolak', function () {
    $pengguna = penggunaHanyaLihat('dasbor');

    $this->actingAs($pengguna)->get(route('laporan-shift.index'))->assertForbidden();
});

test('izin laporan dapat diberikan lewat hak akses', function () {
    $pengguna = penggunaDenganIzin(['laporan.shift']);

    $this->actingAs($pengguna)->get(route('laporan-shift.index'))->assertOk();
});

test('filter tanggal menyaring data', function () {
    $admin = penggunaDenganIzin(['dasbor', 'laporan.shift']);
    $kasir = User::factory()->create(['nama' => 'Kasir Uji']);
    $shift = Shift::create([
        'pengguna_id' => $kasir->id,
        'status' => 'terbuka',
        'dibuka_pada' => now(),
    ]);
    $tagihan = Tagihan::create([
        'no_tagihan' => 'TG-'.fake()->unique()->numerify('######'),
        'jenis' => 'farmasi',
        'subtotal' => '50000',
        'diskon' => '0',
        'total' => '50000',
        'status' => 'belum_bayar',
    ]);
    $metode = MetodeBayar::firstOrCreate(['nama' => 'Tunai'], ['aktif' => true]);

    foreach (['12345' => now(), '77777' => now()->subMonth()] as $jumlah => $waktu) {
        Pembayaran::create([
            'tagihan_id' => $tagihan->id,
            'metode_bayar_id' => $metode->id,
            'shift_id' => $shift->id,
            'kasir_id' => $kasir->id,
            'jumlah_bayar' => $jumlah,
            'kembalian' => '0',
            'dibayar_pada' => $waktu,
        ]);
    }

    $this->actingAs($admin)
        ->get(route('laporan-shift.index', [
            'dari' => today()->toDateString(),
            'sampai' => today()->toDateString(),
        ]))
        ->assertOk()
        ->assertSee('12.345')
        ->assertDontSee('77.777');
});

test('menu laporan terdaftar di config', function () {
    $kode = collect(config('menu'))->flatMap(fn ($grup) => $grup['anak'] ?? [])->pluck('kode');

    expect($kode)->toContain('laporan.shift', 'laporan.apotek', 'laporan.lab', 'laporan.setoran_dokter');
});

test('halaman apotek menampilkan empty state tanpa data', function () {
    $admin = penggunaDenganIzin(['laporan.apotek']);

    $this->actingAs($admin)
        ->get(route('laporan-apotek.index'))
        ->assertOk()
        ->assertSee('Belum ada data pada rentang ini.')
        ->assertDontSee('Ringkasan Penjualan');
});
