<?php

use App\Exports\RingkasanPenjualanExport;
use App\Exports\Sheets\PoliSheet;
use App\Exports\Sheets\RincianPembelianSheet;
use App\Models\Billing\Pembayaran;
use App\Models\Billing\Shift;
use App\Models\Billing\Tagihan;
use App\Models\Master\MetodeBayar;
use App\Models\Master\Obat;
use App\Models\Master\Satuan;
use App\Models\Master\Supplier;
use App\Models\User;
use App\Services\Apotek\PenerimaanService;
use App\Services\Billing\LaporanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;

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

test('export excel per card terunduh dengan sheet dan nama berkas yang benar', function () {
    Excel::fake();
    $admin = penggunaDenganIzin(['laporan.apotek']);
    $dari = now()->startOfMonth()->toDateString();
    $sampai = today()->toDateString();

    $this->actingAs($admin)->get(route('laporan-apotek.ringkasan.excel'))->assertOk();
    $this->actingAs($admin)->get(route('laporan-apotek.golongan.excel'))->assertOk();
    $this->actingAs($admin)->get(route('laporan-apotek.pembelian.excel'))->assertOk();

    Excel::assertDownloaded("lap-apotek-ringkasan-{$dari}-{$sampai}.xlsx", function ($export) {
        return count($export->sheets()) === 4
            && array_map(fn ($s) => $s->title(), $export->sheets()) === ['Ringkasan', 'Poli', 'Umum', 'Jasa & Embalase'];
    });
    Excel::assertDownloaded("lap-apotek-golongan-{$dari}-{$sampai}.xlsx", function ($export) {
        return count($export->sheets()) === 2;
    });
    Excel::assertDownloaded("lap-apotek-pembelian-{$dari}-{$sampai}.xlsx", function ($export) {
        return count($export->sheets()) === 2;
    });
});

test('halaman apotek menampilkan tombol export excel dan pdf di tiap card', function () {
    $admin = penggunaDenganIzin(['laporan.apotek']);
    Tagihan::create([
        'no_tagihan' => 'TG-'.fake()->unique()->numerify('######'),
        'jenis' => 'farmasi',
        'subtotal' => '50000',
        'diskon' => '0',
        'total' => '50000',
        'status' => 'belum_bayar',
    ]);

    $response = $this->actingAs($admin)->get(route('laporan-apotek.index'))->assertOk();

    expect(substr_count($response->getContent(), 'Export Excel'))->toBe(3)
        ->and(substr_count($response->getContent(), 'Export PDF'))->toBe(3);
});

test('export pdf per card menghasilkan dokumen pdf', function () {
    $admin = penggunaDenganIzin(['laporan.apotek']);

    foreach (['ringkasan', 'golongan', 'pembelian'] as $card) {
        $response = $this->actingAs($admin)->get(route("laporan-apotek.{$card}.pdf"));

        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        expect(str_starts_with($response->getContent(), '%PDF'))->toBeTrue();
    }
});

test('workbook excel memiliki periode terisi dan garis tabel yang terlihat', function () {
    $dari = today()->startOfMonth();
    $nama = 'uji-lap-apotek-'.fake()->numerify('######').'.xlsx';

    Excel::store(new RingkasanPenjualanExport($dari, today()), $nama, 'local');

    $workbook = IOFactory::load(storage_path('app/private/'.$nama));
    $sheet = $workbook->getSheetByName('Ringkasan');
    $perintah = $sheet->getStyle('B5')->getBorders();

    expect($sheet->getCell('A2')->getValue())->toContain($dari->toDateString())
        ->and($sheet->getCell('A2')->getValue())->toContain(today()->toDateString())
        ->and($perintah->getTop()->getBorderStyle())->toBe('thin')
        ->and($perintah->getTop()->getColor()->getARGB())->toEndWith('808080');

    unlink(storage_path('app/private/'.$nama));
});

test('route export gabungan lama tidak ada', function () {
    $admin = penggunaDenganIzin(['laporan.apotek']);

    $this->actingAs($admin)->get('/laporan/apotek/export/pdf')->assertNotFound();
    $this->actingAs($admin)->get('/laporan/apotek/export/excel')->assertNotFound();
});

test('route export tanpa izin ditolak', function () {
    $tanpaIzin = penggunaDenganIzin(['dasbor']);

    $this->actingAs($tanpaIzin)->get(route('laporan-apotek.ringkasan.excel'))->assertForbidden();
    $this->actingAs($tanpaIzin)->get(route('laporan-apotek.ringkasan.pdf'))->assertForbidden();
});

test('view cetak menampilkan jumlah pecahan tanpa pembulatan ke bilangan bulat', function () {
    $layanan = app(LaporanService::class);

    $html = view('laporan.ringkasan-print', [
        'dari' => today(),
        'sampai' => today(),
        'hasil' => $layanan->penjualanApotek(today(), today()),
        'jasa' => collect([]),
        'rincian' => collect([[
            'tanggal' => today()->toDateString(),
            'sumber' => 'poli',
            'asal' => 'poli',
            'golongan' => 'keras',
            'no_dokumen' => 'RP-UJI-1',
            'pasien_pembeli' => 'Siti',
            'obat' => 'Paracetamol',
            'jumlah' => '0.500',
            'harga_satuan' => '3700.37',
            'pendapatan' => '1850.185',
            'hpp' => '1850.178150',
            'laba' => '0.006850',
        ]]),
    ])->render();

    expect($html)->toContain('0,5');
});

test('sheet pembelian mengelompokkan subtotal per id supplier dan label di kolom pertama', function () {
    $detail = collect([
        ['supplier_id' => 1, 'supplier' => 'PT Sama', 'tanggal_faktur' => '2026-11-25', 'no_faktur' => 'F-1', 'total' => '10000.00', 'terbayar' => '0.00', 'kredit' => '0.00', 'sisa' => '10000.00'],
        ['supplier_id' => 2, 'supplier' => 'PT Sama', 'tanggal_faktur' => '2026-11-26', 'no_faktur' => 'F-2', 'total' => '5000.00', 'terbayar' => '0.00', 'kredit' => '0.00', 'sisa' => '5000.00'],
    ]);
    $pembelian = [
        'baris' => collect([]),
        'total' => ['jumlah_faktur' => 2, 'total' => '15000.00', 'terbayar' => '0.00', 'kredit' => '0.00', 'sisa' => '15000.00'],
    ];

    $sheet = new RincianPembelianSheet(today(), today(), $detail);
    $subtotal = collect($sheet->array())->filter(fn ($r) => str_contains((string) ($r[0] ?? ''), 'Subtotal'));

    expect($subtotal)->toHaveCount(2)
        ->and($subtotal->first()[0])->toBe('Subtotal PT Sama');
});

test('sheet poli tanpa rincian tidak mencetak subtotal kosong', function () {
    $sheet = new PoliSheet(today(), today(), collect([]), collect([]));

    expect(collect($sheet->array())->contains(fn ($r) => str_contains((string) ($r[0] ?? ''), 'Subtotal')))->toBeFalse();
});

test('view cetak ringkasan tanpa rincian menampilkan pesan kosong rincian', function () {
    $layanan = app(LaporanService::class);

    $html = view('laporan.ringkasan-print', [
        'dari' => today(),
        'sampai' => today(),
        'hasil' => $layanan->penjualanApotek(today(), today()),
        'rincian' => collect([]),
        'jasa' => collect([]),
    ])->render();

    expect($html)->toContain('Tidak ada rincian poli pada rentang ini.');
});

test('halaman apotek menampilkan empty state tanpa data', function () {
    $admin = penggunaDenganIzin(['laporan.apotek']);

    $this->actingAs($admin)
        ->get(route('laporan-apotek.index'))
        ->assertOk()
        ->assertSee('Belum ada data pada rentang ini.')
        ->assertDontSee('Ringkasan Penjualan');
});
