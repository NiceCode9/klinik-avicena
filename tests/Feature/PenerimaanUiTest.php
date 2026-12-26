<?php

use App\Models\Apotek\PembayaranSupplier;
use App\Models\Apotek\Penerimaan;
use App\Models\Apotek\StokBatch;
use App\Models\Master\MetodeBayar;
use App\Models\Master\Obat;
use App\Models\Master\Satuan;
use App\Models\Master\Supplier;
use App\Models\Sys\Peran;
use App\Models\User;
use App\Services\Apotek\ReturSupplierService;
use Database\Seeders\DataAwalSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    buatMenu('dasbor', 'dashboard', 'Dasbor');
    buatMenu('apotek.penerimaan', 'penerimaan.index', 'Obat Masuk');
});

function buatObatUi(): Obat
{
    return Obat::create([
        'kode' => 'OBT-'.fake()->unique()->numerify('#####'),
        'nama' => 'Obat '.fake()->unique()->numerify('#####'),
        'satuan_id' => Satuan::create(['nama' => 'Tablet '.fake()->unique()->numerify('###')])->id,
        'golongan' => 'bebas',
    ]);
}

function barisPenerimaanUi(Obat $obat, array $ganti = []): array
{
    return $ganti + [
        'obat_id' => $obat->id,
        'nomor_bets' => 'B-'.fake()->unique()->numerify('#####'),
        'tanggal_kedaluwarsa' => today()->addYear()->toDateString(),
        'jumlah' => '10',
        'harga_beli' => '1000',
    ];
}

function dataPenerimaanUi(Supplier $supplier, array $detail, array $ganti = []): array
{
    return $ganti + [
        'no_faktur' => 'F-'.fake()->unique()->numerify('######'),
        'supplier_id' => $supplier->id,
        'tanggal_faktur' => today()->toDateString(),
        'tanggal_terima' => today()->toDateString(),
        'ppn_persen' => '',
        'detail' => $detail,
    ];
}

test('apoteker dapat membuka dan menyimpan obat masuk', function () {
    $this->seed(DataAwalSeeder::class);

    $apoteker = User::factory()->create([
        'peran_id' => Peran::where('nama', 'apoteker')->value('id'),
    ]);
    $supplier = Supplier::create(['nama' => 'PT Farma']);
    $obat = buatObatUi();

    $this->actingAs($apoteker)->get(route('penerimaan.index'))->assertOk();
    $this->actingAs($apoteker)->get(route('penerimaan.create'))->assertOk();

    $this->actingAs($apoteker)
        ->post(route('penerimaan.store'), dataPenerimaanUi($supplier, [barisPenerimaanUi($obat)]))
        ->assertRedirect();

    expect(Penerimaan::count())->toBe(1);
});

test('pengguna tanpa izin tidak dapat membuka obat masuk', function () {
    $this->actingAs(penggunaDenganIzin(['dasbor']))
        ->get(route('penerimaan.index'))
        ->assertForbidden();
});

test('pengguna dengan hanya hak lihat tidak dapat menambah', function () {
    $pengguna = penggunaHanyaLihat('apotek.penerimaan');

    $this->actingAs($pengguna)->get(route('penerimaan.index'))->assertOk();
    $this->actingAs($pengguna)->get(route('penerimaan.create'))->assertForbidden();
    $this->actingAs($pengguna)->post(route('penerimaan.store'), [])->assertForbidden();
});

test('faktur valid tersimpan dan diarahkan ke halaman rincian', function () {
    $pengguna = penggunaDenganIzin(['dasbor', 'apotek.penerimaan']);
    $supplier = Supplier::create(['nama' => 'PT Farma']);
    $obat = buatObatUi();

    $response = $this->actingAs($pengguna)
        ->post(route('penerimaan.store'), dataPenerimaanUi($supplier, [barisPenerimaanUi($obat)]));

    $penerimaan = Penerimaan::sole();

    $response->assertRedirect(route('penerimaan.show', $penerimaan))
        ->assertSessionHasNoErrors();

    expect($penerimaan->penerima_id)->toBe($pengguna->id)
        ->and($penerimaan->penerimaanDetail()->count())->toBe(1);
});

test('rincian kosong ditolak validasi', function () {
    $pengguna = penggunaDenganIzin(['dasbor', 'apotek.penerimaan']);
    $supplier = Supplier::create(['nama' => 'PT Farma']);

    $this->actingAs($pengguna)
        ->post(route('penerimaan.store'), dataPenerimaanUi($supplier, []))
        ->assertSessionHasErrors('detail');

    expect(Penerimaan::count())->toBe(0);
});

test('faktur ganda lewat form ditolak', function () {
    $pengguna = penggunaDenganIzin(['dasbor', 'apotek.penerimaan']);
    $supplier = Supplier::create(['nama' => 'PT Farma']);
    $obat = buatObatUi();
    $data = dataPenerimaanUi($supplier, [barisPenerimaanUi($obat)], ['no_faktur' => 'F-001']);

    $this->actingAs($pengguna)->post(route('penerimaan.store'), $data)->assertSessionHasNoErrors();
    $this->actingAs($pengguna)->post(route('penerimaan.store'), $data)->assertSessionHasErrors('penerimaan');

    expect(Penerimaan::count())->toBe(1);
});

test('kedaluwarsa lampau lewat form ditolak', function () {
    $pengguna = penggunaDenganIzin(['dasbor', 'apotek.penerimaan']);
    $supplier = Supplier::create(['nama' => 'PT Farma']);
    $obat = buatObatUi();
    $baris = barisPenerimaanUi($obat, ['tanggal_kedaluwarsa' => today()->subDay()->toDateString()]);

    $this->actingAs($pengguna)
        ->post(route('penerimaan.store'), dataPenerimaanUi($supplier, [$baris]))
        ->assertSessionHasErrors('penerimaan');

    expect(Penerimaan::count())->toBe(0);
});

test('daftar dan rincian menampilkan faktur', function () {
    $pengguna = penggunaDenganIzin(['dasbor', 'apotek.penerimaan']);
    $supplier = Supplier::create(['nama' => 'PT Farma']);
    $obat = buatObatUi();

    $this->actingAs($pengguna)->post(
        route('penerimaan.store'),
        dataPenerimaanUi($supplier, [barisPenerimaanUi($obat)], ['no_faktur' => 'F-001']),
    );

    $penerimaan = Penerimaan::sole();

    $this->actingAs($pengguna)->get(route('penerimaan.index'))->assertOk()
        ->assertSee('F-001')->assertSee('PT Farma');

    $this->actingAs($pengguna)->get(route('penerimaan.show', $penerimaan))->assertOk()
        ->assertSee('F-001')->assertSee('PT Farma')->assertSee('10.000')
        ->assertDontSee('Harga Jual');
});

function obatCariUi(string $nama, string $kode, Satuan $satuan, bool $aktif = true): Obat
{
    return Obat::create([
        'kode' => $kode,
        'nama' => $nama,
        'satuan_id' => $satuan->id,
        'golongan' => 'bebas',
        'aktif' => $aktif,
    ]);
}

test('pencarian obat mengembalikan obat aktif yang cocok nama atau kode', function () {
    $pengguna = penggunaDenganIzin(['dasbor', 'apotek.penerimaan']);
    $satuan = Satuan::create(['nama' => 'Tablet']);
    $aktif = obatCariUi('Paracetamol 500mg', 'OBT-PARA', $satuan);
    obatCariUi('Paracetamol Nonaktif', 'OBT-PARA-NON', $satuan, false);
    $amoxicillin = obatCariUi('Amoxicillin 500mg', 'OBT-AMOX', $satuan);

    $this->actingAs($pengguna)
        ->getJson(route('penerimaan.cari-obat', ['q' => 'para']))
        ->assertOk()
        ->assertJsonCount(1)
        ->assertJsonPath('0.id', $aktif->id)
        ->assertJsonPath('0.nama', 'Paracetamol 500mg')
        ->assertJsonPath('0.satuan.nama', 'Tablet');

    $this->actingAs($pengguna)
        ->getJson(route('penerimaan.cari-obat', ['q' => 'AMOX']))
        ->assertOk()
        ->assertJsonCount(1)
        ->assertJsonPath('0.id', $amoxicillin->id);
});

test('pencarian obat dibatasi 20 hasil dan butuh minimal 2 karakter', function () {
    $pengguna = penggunaDenganIzin(['dasbor', 'apotek.penerimaan']);
    $satuan = Satuan::create(['nama' => 'Kapsul']);

    foreach (range(1, 25) as $i) {
        obatCariUi(sprintf('Analgesik %02d', $i), sprintf('OBT-ANL-%02d', $i), $satuan);
    }

    $this->actingAs($pengguna)
        ->getJson(route('penerimaan.cari-obat', ['q' => 'analgesik']))
        ->assertOk()
        ->assertJsonCount(20);

    $this->actingAs($pengguna)
        ->getJson(route('penerimaan.cari-obat', ['q' => 'a']))
        ->assertOk()
        ->assertExactJson([]);
});

test('pencarian obat butuh izin tambah', function () {
    $pengguna = penggunaHanyaLihat('apotek.penerimaan');

    $this->actingAs($pengguna)
        ->getJson(route('penerimaan.cari-obat', ['q' => 'paracetamol']))
        ->assertForbidden();
});

test('daftar obat penerimaan mencari zat aktif dan berpaginasi', function () {
    $pengguna = penggunaDenganIzin(['dasbor', 'apotek.penerimaan']);
    $satuan = Satuan::create(['nama' => 'Tablet']);
    $paracetamol = obatCariUi('Paracetamol 500mg', 'OBT-PARA', $satuan);
    $paracetamol->update(['zat_aktif' => 'Parasetamol']);

    foreach (range(1, 10) as $i) {
        obatCariUi(sprintf('Obat Tambahan %02d', $i), sprintf('OBT-TAM-%02d', $i), $satuan);
    }

    $this->actingAs($pengguna)
        ->getJson(route('penerimaan.daftar-obat', ['q' => 'parasetamol']))
        ->assertOk()
        ->assertJsonPath('total', 1)
        ->assertJsonPath('data.0.id', $paracetamol->id)
        ->assertJsonPath('data.0.zat_aktif', 'Parasetamol')
        ->assertJsonPath('data.0.jenis', 'Bebas')
        ->assertJsonPath('data.0.stok_label', '0 Tablet');

    $this->actingAs($pengguna)
        ->getJson(route('penerimaan.daftar-obat', ['per_page' => 10, 'page' => 2]))
        ->assertOk()
        ->assertJsonPath('total', 11)
        ->assertJsonPath('last_page', 2)
        ->assertJsonCount(1, 'data');
});

test('daftar obat penerimaan butuh izin tambah', function () {
    $pengguna = penggunaHanyaLihat('apotek.penerimaan');

    $this->actingAs($pengguna)
        ->getJson(route('penerimaan.daftar-obat'))
        ->assertForbidden();
});

test('form obat masuk tidak memuat seluruh master obat', function () {
    $pengguna = penggunaDenganIzin(['dasbor', 'apotek.penerimaan']);
    $satuan = Satuan::create(['nama' => 'Tablet']);
    obatCariUi('Paracetamol 500mg', 'OBT-PARA', $satuan);
    obatCariUi('Amoxicillin 500mg', 'OBT-AMOX', $satuan);

    $this->actingAs($pengguna)->get(route('penerimaan.create'))
        ->assertOk()
        ->assertSee('Klik tombol cari untuk memilih obat')
        ->assertDontSee('Paracetamol 500mg')
        ->assertDontSee('Amoxicillin 500mg');
});

test('obat terpilih tetap tampil setelah validasi gagal', function () {
    $pengguna = penggunaDenganIzin(['dasbor', 'apotek.penerimaan']);
    $supplier = Supplier::create(['nama' => 'PT Farma']);
    $satuan = Satuan::create(['nama' => 'Tablet']);
    $obat = obatCariUi('Paracetamol 500mg', 'OBT-PARA', $satuan);

    $this->actingAs($pengguna)
        ->from(route('penerimaan.create'))
        ->post(route('penerimaan.store'), [
            'no_faktur' => 'F-001',
            'supplier_id' => $supplier->id,
            'tanggal_faktur' => today()->toDateString(),
            'tanggal_terima' => today()->toDateString(),
            'detail' => [
                ['obat_id' => $obat->id, 'jumlah' => '10', 'harga_beli' => '1000'],
            ],
        ])
        ->assertSessionHasErrors(['detail.0.nomor_bets']);

    $this->actingAs($pengguna)->get(route('penerimaan.create'))
        ->assertOk()
        ->assertSee('Paracetamol 500mg')
        ->assertSee('name="detail[0][obat_id]" value="'.$obat->id.'"', false);
});

test('faktur tidak dapat dihapus', function () {
    $pengguna = penggunaDenganIzin(['dasbor', 'apotek.penerimaan']);
    $supplier = Supplier::create(['nama' => 'PT Farma']);
    $obat = buatObatUi();

    $this->actingAs($pengguna)->post(
        route('penerimaan.store'),
        dataPenerimaanUi($supplier, [barisPenerimaanUi($obat)]),
    );

    $penerimaan = Penerimaan::sole();

    $this->actingAs($pengguna)->delete(route('penerimaan.show', $penerimaan))->assertStatus(405);

    expect(Penerimaan::count())->toBe(1);
});

test('tanggal terima sebelum tanggal faktur ditolak', function () {
    $pengguna = penggunaDenganIzin(['dasbor', 'apotek.penerimaan']);
    $supplier = Supplier::create(['nama' => 'PT Farma']);
    $obat = buatObatUi();
    $data = dataPenerimaanUi($supplier, [barisPenerimaanUi($obat)], [
        'tanggal_faktur' => '2026-11-26',
        'tanggal_terima' => '2026-11-25',
    ]);

    $this->actingAs($pengguna)
        ->post(route('penerimaan.store'), $data)
        ->assertSessionHasErrors('tanggal_terima');

    expect(Penerimaan::count())->toBe(0);
});

test('daftar penerimaan dapat dicari berdasarkan nomor faktur', function () {
    $pengguna = penggunaDenganIzin(['dasbor', 'apotek.penerimaan']);
    $supplier = Supplier::create(['nama' => 'PT Farma']);
    $obat = buatObatUi();

    $this->actingAs($pengguna)->post(route('penerimaan.store'), dataPenerimaanUi($supplier, [barisPenerimaanUi($obat)], ['no_faktur' => 'F-CARI-111']));
    $this->actingAs($pengguna)->post(route('penerimaan.store'), dataPenerimaanUi($supplier, [barisPenerimaanUi($obat)], ['no_faktur' => 'F-LAIN-222']));

    $this->actingAs($pengguna)
        ->get(route('penerimaan.index', ['cari' => 'F-CARI']))
        ->assertOk()
        ->assertSee('F-CARI-111')
        ->assertDontSee('F-LAIN-222');
});

test('pengguna berizin dapat mencatat dan membatalkan pembayaran supplier lewat form', function () {
    $pengguna = penggunaDenganIzin(['dasbor', 'apotek.penerimaan']);
    $supplier = Supplier::create(['nama' => 'PT Farma']);
    $obat = buatObatUi();
    $metode = MetodeBayar::create(['nama' => 'Transfer Bank', 'aktif' => true]);

    $this->actingAs($pengguna)->post(route('penerimaan.store'), dataPenerimaanUi($supplier, [barisPenerimaanUi($obat)]));
    $penerimaan = Penerimaan::sole();

    $this->actingAs($pengguna)
        ->post(route('penerimaan.bayar', $penerimaan), [
            'tanggal_bayar' => today()->toDateString(),
            'jumlah_bayar' => '5000',
            'metode_bayar_id' => $metode->id,
        ])
        ->assertRedirect(route('penerimaan.show', $penerimaan));

    expect(PembayaranSupplier::count())->toBe(1);

    $pembayaran = PembayaranSupplier::sole();

    $this->actingAs($pengguna)
        ->post(route('penerimaan.pembayaran.batal', [$penerimaan, $pembayaran]), ['alasan' => 'Salah jumlah'])
        ->assertRedirect(route('penerimaan.show', $penerimaan));

    expect($pembayaran->refresh()->status)->toBe('batal');
});

test('pengguna hanya lihat tidak dapat mencatat pembayaran supplier', function () {
    $pengguna = penggunaDenganIzin(['dasbor', 'apotek.penerimaan']);
    $supplier = Supplier::create(['nama' => 'PT Farma']);
    $obat = buatObatUi();
    $metode = MetodeBayar::create(['nama' => 'Transfer Bank', 'aktif' => true]);

    $this->actingAs($pengguna)->post(route('penerimaan.store'), dataPenerimaanUi($supplier, [barisPenerimaanUi($obat)]));
    $penerimaan = Penerimaan::sole();

    $this->actingAs(penggunaHanyaLihat('apotek.penerimaan'))
        ->post(route('penerimaan.bayar', $penerimaan), [
            'tanggal_bayar' => today()->toDateString(),
            'jumlah_bayar' => '1000',
            'metode_bayar_id' => $metode->id,
        ])
        ->assertForbidden();

    expect(PembayaranSupplier::count())->toBe(0);
});

test('faktur dengan field tagihan lengkap tersimpan lewat form', function () {
    $pengguna = penggunaDenganIzin(['dasbor', 'apotek.penerimaan']);
    $supplier = Supplier::create(['nama' => 'PT Farma']);
    $obat = buatObatUi();
    $baris = barisPenerimaanUi($obat, [
        'ed_mode' => 'bulan_tahun',
        'ed_bulan' => '2',
        'ed_tahun' => '2028',
        'diskon_mode' => 'persen',
        'diskon_value' => '10',
    ]);

    $this->actingAs($pengguna)
        ->get(route('penerimaan.create'))
        ->assertOk()
        ->assertSee('Jatuh Tempo')
        ->assertSee('Materai')
        ->assertSee('Diskon');

    $this->actingAs($pengguna)
        ->post(route('penerimaan.store'), dataPenerimaanUi($supplier, [$baris], [
            'no_po_sp' => 'PO-9',
            'tanggal_jatuh_tempo' => '2027-01-31',
            'diskon_faktur_mode' => 'rupiah',
            'diskon_faktur_value' => '1000',
            'materai' => '10000',
            'koreksi' => '-500',
        ]))
        ->assertSessionHasNoErrors();

    $penerimaan = Penerimaan::sole();

    expect($penerimaan->total)->toBe('17500.00')
        ->and($penerimaan->no_po_sp)->toBe('PO-9')
        ->and($penerimaan->tanggal_jatuh_tempo->toDateString())->toBe('2027-01-31')
        ->and($penerimaan->diskon_faktur_rupiah)->toBe('1000.00')
        ->and($penerimaan->penerimaanDetail->first()->tanggal_kedaluwarsa->toDateString())->toBe('2028-02-29')
        ->and($penerimaan->penerimaanDetail->first()->diskon_rupiah)->toBe('1000.00');
});

test('diskon item melebihi baris tampil sebagai error form', function () {
    $pengguna = penggunaDenganIzin(['dasbor', 'apotek.penerimaan']);
    $supplier = Supplier::create(['nama' => 'PT Farma']);
    $obat = buatObatUi();
    $baris = barisPenerimaanUi($obat, ['diskon_mode' => 'rupiah', 'diskon_value' => '999999']);

    $this->actingAs($pengguna)
        ->post(route('penerimaan.store'), dataPenerimaanUi($supplier, [$baris]))
        ->assertSessionHasErrors('penerimaan');

    expect(Penerimaan::count())->toBe(0);
});

test('pengguna hanya lihat tidak dapat membatalkan penerimaan', function () {
    $pengguna = penggunaDenganIzin(['dasbor', 'apotek.penerimaan']);
    $supplier = Supplier::create(['nama' => 'PT Farma']);
    $obat = buatObatUi();

    $this->actingAs($pengguna)->post(route('penerimaan.store'), dataPenerimaanUi($supplier, [barisPenerimaanUi($obat)]));
    $penerimaan = Penerimaan::sole();

    $this->actingAs(penggunaHanyaLihat('apotek.penerimaan'))
        ->post(route('penerimaan.batal', $penerimaan), ['alasan' => 'Salah input'])
        ->assertForbidden();

    expect($penerimaan->refresh()->status)->toBe('aktif');
});

test('rincian menampilkan ringkasan tagihan supplier', function () {
    $pengguna = penggunaDenganIzin(['dasbor', 'apotek.penerimaan']);
    $supplier = Supplier::create(['nama' => 'PT Farma']);
    $obat = buatObatUi();

    $this->actingAs($pengguna)->post(route('penerimaan.store'), dataPenerimaanUi($supplier, [barisPenerimaanUi($obat)], [
        'tanggal_jatuh_tempo' => today()->addDays(30)->toDateString(),
    ]));

    $this->actingAs($pengguna)
        ->get(route('penerimaan.show', Penerimaan::sole()))
        ->assertOk()
        ->assertSee('Sisa Tagihan')
        ->assertSee(today()->addDays(30)->format('d-m-Y'))
        ->assertSee('Belum Bayar');
});

test('faktur batal tampil berlabel Batal di rincian dan daftar', function () {
    $pengguna = penggunaDenganIzin(['dasbor', 'apotek.penerimaan']);
    $supplier = Supplier::create(['nama' => 'PT Farma']);
    $obat = buatObatUi();

    $this->actingAs($pengguna)->post(route('penerimaan.store'), dataPenerimaanUi($supplier, [barisPenerimaanUi($obat)], [
        'tanggal_jatuh_tempo' => today()->subDay()->toDateString(),
    ]));
    $penerimaan = Penerimaan::sole();

    $this->actingAs($pengguna)
        ->post(route('penerimaan.batal', $penerimaan), ['alasan' => 'Salah input'])
        ->assertRedirect(route('penerimaan.show', $penerimaan));

    $this->actingAs($pengguna)
        ->get(route('penerimaan.show', $penerimaan))
        ->assertOk()
        ->assertSee('Batal')
        ->assertDontSee('Belum Bayar')
        ->assertDontSee('Lewat Jatuh Tempo');

    $this->actingAs($pengguna)
        ->get(route('penerimaan.index'))
        ->assertOk()
        ->assertSee('Batal');
});

test('form bayar sembunyi saat tagihan lunas dan batal pembayaran terlarang bagi hanya lihat', function () {
    $pengguna = penggunaDenganIzin(['dasbor', 'apotek.penerimaan']);
    $supplier = Supplier::create(['nama' => 'PT Farma']);
    $obat = buatObatUi();
    $metode = MetodeBayar::create(['nama' => 'Transfer Bank', 'aktif' => true]);

    $this->actingAs($pengguna)->post(route('penerimaan.store'), dataPenerimaanUi($supplier, [barisPenerimaanUi($obat)]));
    $penerimaan = Penerimaan::sole();

    $this->actingAs($pengguna)
        ->post(route('penerimaan.bayar', $penerimaan), [
            'tanggal_bayar' => today()->toDateString(),
            'jumlah_bayar' => '10000',
            'metode_bayar_id' => $metode->id,
        ]);
    $pembayaran = PembayaranSupplier::sole();

    $this->actingAs(penggunaHanyaLihat('apotek.penerimaan'))
        ->post(route('penerimaan.pembayaran.batal', [$penerimaan, $pembayaran]), ['alasan' => 'Salah'])
        ->assertForbidden();

    $this->actingAs($pengguna)
        ->get(route('penerimaan.show', $penerimaan))
        ->assertOk()
        ->assertDontSee('Catat Pembayaran');
});

test('rincian faktur menampilkan kredit retur supplier', function () {
    $pengguna = penggunaDenganIzin(['dasbor', 'apotek.penerimaan']);
    $supplier = Supplier::create(['nama' => 'PT Farma']);
    $obat = buatObatUi();

    $this->actingAs($pengguna)->post(route('penerimaan.store'), dataPenerimaanUi($supplier, [barisPenerimaanUi($obat)]));
    $penerimaan = Penerimaan::sole();
    $batch = StokBatch::sole();

    $retur = app(ReturSupplierService::class)->simpan([
        'penerimaan_id' => $penerimaan->id,
        'alasan' => 'rusak',
        'tanggal' => today()->toDateString(),
        'detail' => [['stok_batch_id' => $batch->id, 'jumlah' => '10']],
    ], $pengguna);
    app(ReturSupplierService::class)->kirim($retur, $pengguna);
    app(ReturSupplierService::class)->terima($retur, $pengguna);

    $this->actingAs($pengguna)
        ->get(route('penerimaan.show', $penerimaan))
        ->assertOk()
        ->assertSee('Kredit Retur Supplier')
        ->assertSee('10.000,00');
});

test('jumlah dengan lebih dari tiga desimal ditolak', function () {
    $pengguna = penggunaDenganIzin(['dasbor', 'apotek.penerimaan']);
    $supplier = Supplier::create(['nama' => 'PT Farma']);
    $obat = buatObatUi();
    $baris = barisPenerimaanUi($obat, ['jumlah' => '1.2345']);

    $this->actingAs($pengguna)
        ->post(route('penerimaan.store'), dataPenerimaanUi($supplier, [$baris]))
        ->assertSessionHasErrors('detail.0.jumlah');

    expect(Penerimaan::count())->toBe(0);
});
