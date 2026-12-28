<?php

use App\Models\Billing\Pembayaran;
use App\Models\Billing\Shift;
use App\Models\Billing\Tagihan;
use App\Models\Master\MetodeBayar;
use App\Models\Master\Obat;
use App\Models\Master\Satuan;
use App\Models\Master\Supplier;
use App\Models\User;
use App\Services\Apotek\PenerimaanService;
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

test('halaman apotek menampilkan seksi pembelian per supplier', function () {
    $admin = penggunaDenganIzin(['laporan.apotek']);
    $supplier = Supplier::create(['nama' => 'PT Beli Ui']);
    $satuan = Satuan::firstOrCreate(['nama' => 'Tablet '.fake()->unique()->numerify('###')]);
    $obat = Obat::create([
        'kode' => 'OBT-'.fake()->unique()->numerify('#####'),
        'nama' => 'Obat Beli Ui',
        'satuan_id' => $satuan->id,
        'golongan' => 'bebas',
        'aktif' => true,
    ]);

    app(PenerimaanService::class)->simpan([
        'no_faktur' => 'F-BELI-UI-1',
        'supplier_id' => $supplier->id,
        'tanggal_faktur' => today()->toDateString(),
        'tanggal_terima' => today()->toDateString(),
        'detail' => [[
            'obat_id' => $obat->id,
            'nomor_bets' => 'B-UI-1',
            'tanggal_kedaluwarsa' => today()->addYear()->toDateString(),
            'jumlah' => '10',
            'harga_beli' => '1000',
        ]],
    ], $admin);

    $this->actingAs($admin)
        ->get(route('laporan-apotek.index'))
        ->assertOk()
        ->assertSee('Pembelian per Supplier')
        ->assertSee('PT Beli Ui');
});

test('menu Lap. Apotek tetap di grup Laporan', function () {
    $grup = collect(config('menu'));
    $laporan = $grup->firstWhere('kode', 'laporan');
    $pembelian = $grup->firstWhere('kode', 'pembelian');

    expect(collect($laporan['anak'])->pluck('kode'))->toContain('laporan.apotek')
        ->and(collect($pembelian['anak'])->pluck('kode'))->not->toContain('laporan.apotek');
});

test('export excel lap apotek terunduh dengan nama berkas mengikuti rentang', function () {
    $admin = penggunaDenganIzin(['laporan.apotek']);
    $nama = 'lap-apotek-'.now()->startOfMonth()->toDateString().'-'.today()->toDateString().'.xlsx';

    $this->actingAs($admin)
        ->get(route('laporan-apotek.export-excel'))
        ->assertOk()
        ->assertDownload($nama);
});

test('halaman apotek menampilkan tombol export excel dan pdf', function () {
    $admin = penggunaDenganIzin(['laporan.apotek']);

    $this->actingAs($admin)
        ->get(route('laporan-apotek.index'))
        ->assertOk()
        ->assertSee('Export Excel')
        ->assertSee('Export PDF');
});

test('export pdf lap apotek menghasilkan dokumen pdf', function () {
    $admin = penggunaDenganIzin(['laporan.apotek']);

    $response = $this->actingAs($admin)->get(route('laporan-apotek.export-pdf'));

    $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect(str_starts_with($response->getContent(), '%PDF'))->toBeTrue();
});

test('halaman apotek menampilkan empty state tanpa data', function () {
    $admin = penggunaDenganIzin(['laporan.apotek']);

    $this->actingAs($admin)
        ->get(route('laporan-apotek.index'))
        ->assertOk()
        ->assertSee('Belum ada data pada rentang ini.')
        ->assertDontSee('Ringkasan Penjualan');
});
