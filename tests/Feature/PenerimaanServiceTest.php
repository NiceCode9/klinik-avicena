<?php

use App\Models\Apotek\MutasiStok;
use App\Models\Apotek\PembayaranSupplier;
use App\Models\Apotek\Penerimaan;
use App\Models\Apotek\PenerimaanDetail;
use App\Models\Apotek\ReturPasien;
use App\Models\Apotek\ReturPasienDetail;
use App\Models\Apotek\StokBatch;
use App\Models\Master\MetodeBayar;
use App\Models\Master\Obat;
use App\Models\Master\Satuan;
use App\Models\Master\Supplier;
use App\Models\User;
use App\Services\Apotek\OpnameService;
use App\Services\Apotek\PenerimaanService;
use App\Services\Apotek\ReturSupplierService;
use App\Services\Apotek\StokService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

function buatObatPenerimaan(string $golongan = 'bebas', array $ganti = []): Obat
{
    return Obat::create($ganti + [
        'kode' => 'OBT-'.fake()->unique()->numerify('#####'),
        'nama' => 'Obat '.fake()->unique()->numerify('#####'),
        'satuan_id' => Satuan::create(['nama' => 'Tablet '.fake()->unique()->numerify('###')])->id,
        'golongan' => $golongan,
    ]);
}

function barisPenerimaan(Obat $obat, string $jumlah = '10', string $hargaBeli = '1000', array $ganti = []): array
{
    return $ganti + [
        'obat_id' => $obat->id,
        'nomor_bets' => 'B-'.fake()->unique()->numerify('#####'),
        'tanggal_kedaluwarsa' => today()->addYear()->toDateString(),
        'jumlah' => $jumlah,
        'harga_beli' => $hargaBeli,
    ];
}

function dataPenerimaan(Supplier $supplier, array $detail, array $ganti = []): array
{
    return $ganti + [
        'no_faktur' => 'F-'.fake()->unique()->numerify('######'),
        'supplier_id' => $supplier->id,
        'tanggal_faktur' => today()->toDateString(),
        'tanggal_terima' => today()->toDateString(),
        'detail' => $detail,
    ];
}

test('faktur, detail, batch, dan mutasi tersimpan dalam satu transaksi', function () {
    $supplier = Supplier::create(['nama' => 'PT Farma']);
    $obatA = buatObatPenerimaan();
    $obatB = buatObatPenerimaan();
    $oleh = User::factory()->create();

    $penerimaan = app(PenerimaanService::class)->simpan(dataPenerimaan($supplier, [
        barisPenerimaan($obatA, '10', '10000'),
        barisPenerimaan($obatB, '5', '2000'),
    ]), $oleh);

    expect($penerimaan->total)->toBe('110000.00')
        ->and($penerimaan->penerima_id)->toBe($oleh->id)
        ->and($penerimaan->penerimaanDetail)->toHaveCount(2);

    $batchA = StokBatch::where('obat_id', $obatA->id)->sole();

    expect($batchA->jumlah_masuk)->toBe('10.000')
        ->and($batchA->jumlah_sisa)->toBe('10.000')
        ->and($batchA->harga_beli)->toBe('10000.00');

    $mutasi = MutasiStok::where('stok_batch_id', $batchA->id)->sole();

    expect($mutasi->jenis_mutasi)->toBe('penerimaan')
        ->and($mutasi->jumlah)->toBe('10.000')
        ->and($mutasi->saldo_setelah)->toBe('10.000')
        ->and($mutasi->referensi_tipe)->toBe('apt_penerimaan_detail')
        ->and($mutasi->referensi_id)->toBe($batchA->penerimaan_detail_id)
        ->and($mutasi->dibuat_oleh)->toBe($oleh->id);
});

test('faktur ganda untuk supplier yang sama ditolak', function () {
    $supplier = Supplier::create(['nama' => 'PT Farma']);
    $lain = Supplier::create(['nama' => 'PT Lain']);
    $obat = buatObatPenerimaan();
    $oleh = User::factory()->create();

    $data = dataPenerimaan($supplier, [barisPenerimaan($obat)], ['no_faktur' => 'F-001']);
    app(PenerimaanService::class)->simpan($data, $oleh);

    expect(fn () => app(PenerimaanService::class)->simpan($data, $oleh))
        ->toThrow(InvalidArgumentException::class);

    $dataLain = dataPenerimaan($lain, [barisPenerimaan($obat)], ['no_faktur' => 'F-001']);
    app(PenerimaanService::class)->simpan($dataLain, $oleh);

    expect(Penerimaan::count())->toBe(2);
});

test('satu detail gagal membatalkan seluruh transaksi', function () {
    $supplier = Supplier::create(['nama' => 'PT Farma']);
    $obat = buatObatPenerimaan();
    $oleh = User::factory()->create();

    $data = dataPenerimaan($supplier, [
        barisPenerimaan($obat),
        barisPenerimaan($obat, '2', '1000', [
            'tanggal_kedaluwarsa' => today()->subDay()->toDateString(),
        ]),
    ]);

    expect(fn () => app(PenerimaanService::class)->simpan($data, $oleh))
        ->toThrow(InvalidArgumentException::class);

    expect(Penerimaan::count())->toBe(0)
        ->and(PenerimaanDetail::count())->toBe(0)
        ->and(StokBatch::count())->toBe(0)
        ->and(MutasiStok::count())->toBe(0);
});

test('kedaluwarsa di masa lalu ditolak', function () {
    $supplier = Supplier::create(['nama' => 'PT Farma']);
    $obat = buatObatPenerimaan();
    $oleh = User::factory()->create();

    $data = dataPenerimaan($supplier, [
        barisPenerimaan($obat, '1', '1000', [
            'tanggal_kedaluwarsa' => today()->subDay()->toDateString(),
        ]),
    ]);

    expect(fn () => app(PenerimaanService::class)->simpan($data, $oleh))
        ->toThrow(InvalidArgumentException::class);

    expect(Penerimaan::count())->toBe(0);
});

test('total faktur memakai ppn bila diisi', function () {
    $supplier = Supplier::create(['nama' => 'PT Farma']);
    $obat = buatObatPenerimaan();
    $oleh = User::factory()->create();

    $data = dataPenerimaan($supplier, [barisPenerimaan($obat, '2', '10000')], ['ppn_persen' => '11']);
    $penerimaan = app(PenerimaanService::class)->simpan($data, $oleh);

    expect($penerimaan->total)->toBe('22200.00');
});

test('ppn dibulatkan ke dua desimal pada pecahan sen', function () {
    $supplier = Supplier::create(['nama' => 'PT Farma']);
    $obat = buatObatPenerimaan();
    $oleh = User::factory()->create();

    $data = dataPenerimaan($supplier, [barisPenerimaan($obat, '1', '50.05')], ['ppn_persen' => '11']);
    $penerimaan = app(PenerimaanService::class)->simpan($data, $oleh);

    expect($penerimaan->total)->toBe('55.56');
});

test('ppn kosong berarti hna sudah termasuk ppn', function () {
    $supplier = Supplier::create(['nama' => 'PT Farma']);
    $obat = buatObatPenerimaan();
    $oleh = User::factory()->create();

    $data = dataPenerimaan($supplier, [barisPenerimaan($obat, '2', '10000')], ['ppn_persen' => '']);
    $penerimaan = app(PenerimaanService::class)->simpan($data, $oleh);

    expect($penerimaan->total)->toBe('20000.00');
});

test('penerimaan tidak menyimpan harga jual di batch', function () {
    $supplier = Supplier::create(['nama' => 'PT Farma']);
    $obat = buatObatPenerimaan();
    $oleh = User::factory()->create();

    app(PenerimaanService::class)->simpan(dataPenerimaan($supplier, [
        barisPenerimaan($obat, '1', '1000'),
    ]), $oleh);

    expect(Schema::hasColumn('apt_stok_batch', 'harga_jual'))->toBeFalse()
        ->and(StokBatch::where('obat_id', $obat->id)->count())->toBe(1);
});

test('skema tagihan supplier tersimpan', function () {
    $supplier = Supplier::create(['nama' => 'PT Farma']);
    $obat = buatObatPenerimaan();
    $oleh = User::factory()->create();
    $metode = MetodeBayar::create(['nama' => 'Transfer Bank', 'aktif' => true]);

    $penerimaan = Penerimaan::create([
        'no_faktur' => 'F-TAGIHAN-1',
        'supplier_id' => $supplier->id,
        'tanggal_faktur' => '2026-11-25',
        'tanggal_terima' => '2026-11-26',
        'tanggal_jatuh_tempo' => '2026-12-25',
        'no_po_sp' => 'PO-001',
        'total' => '600827.64',
        'diskon_faktur_rupiah' => '28251.67',
        'materai' => '10000',
        'koreksi' => '-5000',
        'ppn_nominal' => '59045.98',
        'penerima_id' => $oleh->id,
    ]);

    $detail = PenerimaanDetail::create([
        'penerimaan_id' => $penerimaan->id,
        'obat_id' => $obat->id,
        'nomor_bets' => 'B-1',
        'tanggal_kedaluwarsa' => '2028-01-31',
        'jumlah' => '100',
        'harga_beli' => '1000',
        'diskon_persen' => '10.00',
        'diskon_rupiah' => '10000',
    ]);

    $pembayaran = PembayaranSupplier::create([
        'penerimaan_id' => $penerimaan->id,
        'tanggal_bayar' => '2026-12-01',
        'jumlah_bayar' => '100000',
        'metode_bayar_id' => $metode->id,
        'no_referensi' => 'TRX-1',
        'dibayar_oleh' => $oleh->id,
    ]);

    expect($penerimaan->refresh()->tanggal_jatuh_tempo?->toDateString())->toBe('2026-12-25')
        ->and($penerimaan->status)->toBe('aktif')
        ->and($penerimaan->no_po_sp)->toBe('PO-001')
        ->and($penerimaan->diskon_faktur_rupiah)->toBe('28251.67')
        ->and($penerimaan->materai)->toBe('10000.00')
        ->and($penerimaan->koreksi)->toBe('-5000.00')
        ->and($penerimaan->ppn_nominal)->toBe('59045.98')
        ->and($detail->refresh()->diskon_persen)->toBe('10.00')
        ->and($detail->diskon_rupiah)->toBe('10000.00')
        ->and($penerimaan->pembayaranSupplier)->toHaveCount(1)
        ->and($pembayaran->status)->toBe('aktif')
        ->and($pembayaran->metodeBayar->id)->toBe($metode->id)
        ->and($pembayaran->dibayarOleh->id)->toBe($oleh->id);
});

test('faktur utuh dapat dibatalkan dan stoknya dikembalikan nol', function () {
    $supplier = Supplier::create(['nama' => 'PT Farma']);
    $obat = buatObatPenerimaan();
    $oleh = User::factory()->create();

    $penerimaan = app(PenerimaanService::class)->simpan(dataPenerimaan($supplier, [
        barisPenerimaan($obat, '10', '1000'),
        barisPenerimaan($obat, '5', '1000'),
    ]), $oleh);

    $hasil = app(PenerimaanService::class)->batalkan($penerimaan, $oleh, 'Salah input harga');

    expect($hasil->status)->toBe('batal')
        ->and($hasil->alasan_batal)->toBe('Salah input harga')
        ->and($hasil->dibatalkan_oleh)->toBe($oleh->id)
        ->and($hasil->dibatalkan_pada)->not->toBeNull()
        ->and(StokBatch::pluck('jumlah_sisa')->toArray())->toBe(['0.000', '0.000'])
        ->and(MutasiStok::where('jenis_mutasi', 'batal_penerimaan')->count())->toBe(2)
        ->and(MutasiStok::where('jenis_mutasi', 'batal_penerimaan')->where('jumlah', '>', 0)->count())->toBe(0);
});

test('pembatalan faktur yang batchnya sebagian terpakai ditolak', function () {
    $supplier = Supplier::create(['nama' => 'PT Farma']);
    $obat = buatObatPenerimaan();
    $oleh = User::factory()->create();

    $penerimaan = app(PenerimaanService::class)->simpan(dataPenerimaan($supplier, [
        barisPenerimaan($obat, '10', '1000'),
    ]), $oleh);

    app(StokService::class)->kurangi(
        $obat,
        '4',
        'penjualan_umum',
        $penerimaan->penerimaanDetail->first(),
        $oleh,
    );

    expect(fn () => app(PenerimaanService::class)->batalkan($penerimaan, $oleh, 'Salah input'))
        ->toThrow(InvalidArgumentException::class)
        ->and(StokBatch::sole()->jumlah_sisa)->toBe('6.000')
        ->and($penerimaan->refresh()->status)->toBe('aktif');
});

test('alasan pembatalan wajib diisi', function () {
    $supplier = Supplier::create(['nama' => 'PT Farma']);
    $obat = buatObatPenerimaan();
    $oleh = User::factory()->create();

    $penerimaan = app(PenerimaanService::class)->simpan(dataPenerimaan($supplier, [
        barisPenerimaan($obat),
    ]), $oleh);

    expect(fn () => app(PenerimaanService::class)->batalkan($penerimaan, $oleh, '  '))
        ->toThrow(InvalidArgumentException::class);
});

test('nomor faktur yang sama bisa diinput ulang setelah dibatalkan', function () {
    $supplier = Supplier::create(['nama' => 'PT Farma']);
    $obat = buatObatPenerimaan();
    $oleh = User::factory()->create();
    $data = dataPenerimaan($supplier, [barisPenerimaan($obat)], ['no_faktur' => 'F-ULANG-1']);

    $pertama = app(PenerimaanService::class)->simpan($data, $oleh);
    app(PenerimaanService::class)->batalkan($pertama, $oleh, 'Salah supplier');

    $kedua = app(PenerimaanService::class)->simpan($data, $oleh);

    expect($kedua->id)->not->toBe($pertama->id)
        ->and(Penerimaan::where('status', 'aktif')->count())->toBe(1);
});

test('retur supplier baru atas faktur batal ditolak', function () {
    $supplier = Supplier::create(['nama' => 'PT Farma']);
    $obat = buatObatPenerimaan();
    $oleh = User::factory()->create();

    $penerimaan = app(PenerimaanService::class)->simpan(dataPenerimaan($supplier, [
        barisPenerimaan($obat, '10', '1000'),
    ]), $oleh);
    $batchId = StokBatch::sole()->id;

    app(PenerimaanService::class)->batalkan($penerimaan, $oleh, 'Salah input');

    expect(fn () => app(ReturSupplierService::class)->simpan([
        'penerimaan_id' => $penerimaan->id,
        'alasan' => 'rusak',
        'tanggal' => today()->toDateString(),
        'detail' => [['stok_batch_id' => $batchId, 'jumlah' => '1']],
    ], $oleh))->toThrow(InvalidArgumentException::class);
});

test('obat nonaktif ditolak', function () {
    $supplier = Supplier::create(['nama' => 'PT Farma']);
    $obat = buatObatPenerimaan(ganti: ['aktif' => false]);
    $oleh = User::factory()->create();

    expect(fn () => app(PenerimaanService::class)->simpan(dataPenerimaan($supplier, [
        barisPenerimaan($obat),
    ]), $oleh))->toThrow(InvalidArgumentException::class)
        ->and(Penerimaan::count())->toBe(0)
        ->and(StokBatch::count())->toBe(0);
});

test('supplier nonaktif ditolak', function () {
    $supplier = Supplier::create(['nama' => 'PT Farma', 'aktif' => false]);
    $obat = buatObatPenerimaan();
    $oleh = User::factory()->create();

    expect(fn () => app(PenerimaanService::class)->simpan(dataPenerimaan($supplier, [
        barisPenerimaan($obat),
    ]), $oleh))->toThrow(InvalidArgumentException::class)
        ->and(Penerimaan::count())->toBe(0);
});

test('baris duplikat obat bets dan ED dalam satu faktur ditolak', function () {
    $supplier = Supplier::create(['nama' => 'PT Farma']);
    $obat = buatObatPenerimaan();
    $oleh = User::factory()->create();
    $sama = [
        'nomor_bets' => 'B-DUP-1',
        'tanggal_kedaluwarsa' => today()->addYear()->toDateString(),
    ];

    expect(fn () => app(PenerimaanService::class)->simpan(dataPenerimaan($supplier, [
        barisPenerimaan($obat, ganti: $sama),
        barisPenerimaan($obat, ganti: $sama),
    ]), $oleh))->toThrow(InvalidArgumentException::class)
        ->and(Penerimaan::count())->toBe(0)
        ->and(StokBatch::count())->toBe(0);
});

test('ED mode bulan tahun tersimpan sebagai akhir bulan', function () {
    $supplier = Supplier::create(['nama' => 'PT Farma']);
    $obat = buatObatPenerimaan();
    $oleh = User::factory()->create();

    $penerimaan = app(PenerimaanService::class)->simpan(dataPenerimaan($supplier, [
        barisPenerimaan($obat, ganti: ['ed_mode' => 'bulan_tahun', 'ed_bulan' => 2, 'ed_tahun' => 2028]),
    ]), $oleh);

    expect($penerimaan->penerimaanDetail->first()->tanggal_kedaluwarsa->toDateString())->toBe('2028-02-29')
        ->and(StokBatch::sole()->tanggal_kedaluwarsa->toDateString())->toBe('2028-02-29');
});

test('ED bulan tahun bulan berjalan diterima', function () {
    $supplier = Supplier::create(['nama' => 'PT Farma']);
    $obat = buatObatPenerimaan();
    $oleh = User::factory()->create();

    app(PenerimaanService::class)->simpan(dataPenerimaan($supplier, [
        barisPenerimaan($obat, ganti: [
            'ed_mode' => 'bulan_tahun',
            'ed_bulan' => (int) now()->format('n'),
            'ed_tahun' => (int) now()->format('Y'),
        ]),
    ]), $oleh);

    expect(StokBatch::sole()->tanggal_kedaluwarsa->toDateString())->toBe(now()->endOfMonth()->toDateString());
});

test('ED kosong tersimpan lima tahun dari tanggal faktur', function () {
    $supplier = Supplier::create(['nama' => 'PT Farma']);
    $obat = buatObatPenerimaan();
    $oleh = User::factory()->create();

    $data = dataPenerimaan($supplier, [
        barisPenerimaan($obat, ganti: ['ed_mode' => 'kosong']),
    ], ['tanggal_faktur' => '2026-11-25', 'tanggal_terima' => '2026-11-26']);

    app(PenerimaanService::class)->simpan($data, $oleh);

    expect(StokBatch::sole()->tanggal_kedaluwarsa->toDateString())->toBe('2031-11-25');
});

test('total faktur memakai diskon, ppn dari DPP, materai, dan koreksi', function () {
    $supplier = Supplier::create(['nama' => 'PT Farma']);
    $obatA = buatObatPenerimaan();
    $obatB = buatObatPenerimaan();
    $obatC = buatObatPenerimaan();
    $oleh = User::factory()->create();

    $penerimaan = app(PenerimaanService::class)->simpan(dataPenerimaan($supplier, [
        barisPenerimaan($obatA, '100', '1000', ['diskon_mode' => 'persen', 'diskon_value' => '10']),
        barisPenerimaan($obatB, '10', '50000', ['diskon_mode' => 'rupiah', 'diskon_value' => '25000']),
        barisPenerimaan($obatC, '2.5', '13.33'),
    ], [
        'ppn_persen' => '11',
        'diskon_faktur_mode' => 'persen',
        'diskon_faktur_value' => '5',
        'materai' => '10000',
        'koreksi' => '-5000',
        'no_po_sp' => 'PO-7',
        'tanggal_jatuh_tempo' => '2026-12-25',
    ]), $oleh);

    $detailA = $penerimaan->penerimaanDetail->firstWhere('obat_id', $obatA->id);
    $detailB = $penerimaan->penerimaanDetail->firstWhere('obat_id', $obatB->id);

    expect($penerimaan->total)->toBe('600827.64')
        ->and($penerimaan->diskon_faktur_rupiah)->toBe('28251.67')
        ->and($penerimaan->ppn_nominal)->toBe('59045.98')
        ->and($penerimaan->materai)->toBe('10000.00')
        ->and($penerimaan->koreksi)->toBe('-5000.00')
        ->and($penerimaan->no_po_sp)->toBe('PO-7')
        ->and($penerimaan->tanggal_jatuh_tempo->toDateString())->toBe('2026-12-25')
        ->and($detailA->diskon_persen)->toBe('10.00')
        ->and($detailA->diskon_rupiah)->toBe('10000.00')
        ->and($detailB->diskon_persen)->toBeNull()
        ->and($detailB->diskon_rupiah)->toBe('25000.00')
        ->and(StokBatch::where('obat_id', $obatA->id)->sole()->harga_beli)->toBe('1000.00');
});

test('diskon item melebihi nilai baris ditolak', function () {
    $supplier = Supplier::create(['nama' => 'PT Farma']);
    $obat = buatObatPenerimaan();
    $oleh = User::factory()->create();

    expect(fn () => app(PenerimaanService::class)->simpan(dataPenerimaan($supplier, [
        barisPenerimaan($obat, '10', '1000', ['diskon_mode' => 'rupiah', 'diskon_value' => '10001']),
    ]), $oleh))->toThrow(InvalidArgumentException::class)
        ->and(Penerimaan::count())->toBe(0);
});

test('diskon faktur melebihi sisa subtotal ditolak', function () {
    $supplier = Supplier::create(['nama' => 'PT Farma']);
    $obat = buatObatPenerimaan();
    $oleh = User::factory()->create();

    expect(fn () => app(PenerimaanService::class)->simpan(dataPenerimaan($supplier, [
        barisPenerimaan($obat, '10', '1000'),
    ], ['diskon_faktur_mode' => 'rupiah', 'diskon_faktur_value' => '10001']), $oleh))
        ->toThrow(InvalidArgumentException::class)
        ->and(Penerimaan::count())->toBe(0);
});

test('total negatif akibat koreksi ditolak', function () {
    $supplier = Supplier::create(['nama' => 'PT Farma']);
    $obat = buatObatPenerimaan();
    $oleh = User::factory()->create();

    expect(fn () => app(PenerimaanService::class)->simpan(dataPenerimaan($supplier, [
        barisPenerimaan($obat, '1', '1000'),
    ], ['koreksi' => '-5000']), $oleh))
        ->toThrow(InvalidArgumentException::class)
        ->and(Penerimaan::count())->toBe(0);
});

test('opname batal tidak memblokir pembatalan faktur', function () {
    $supplier = Supplier::create(['nama' => 'PT Farma']);
    $obat = buatObatPenerimaan();
    $oleh = User::factory()->create();

    $penerimaan = app(PenerimaanService::class)->simpan(dataPenerimaan($supplier, [
        barisPenerimaan($obat, '10', '1000'),
    ]), $oleh);

    $opname = app(OpnameService::class)->simpan(['tanggal' => today()->toDateString()], $oleh);
    app(OpnameService::class)->batal($opname, $oleh);

    $hasil = app(PenerimaanService::class)->batalkan($penerimaan, $oleh, 'Salah input');

    expect($hasil->status)->toBe('batal');
});

test('nilai diskon tanpa mode ditolak', function () {
    $supplier = Supplier::create(['nama' => 'PT Farma']);
    $obat = buatObatPenerimaan();
    $oleh = User::factory()->create();

    expect(fn () => app(PenerimaanService::class)->simpan(dataPenerimaan($supplier, [
        barisPenerimaan($obat, '10', '1000', ['diskon_value' => '1000']),
    ]), $oleh))->toThrow(InvalidArgumentException::class)
        ->and(Penerimaan::count())->toBe(0);
});

test('mode diskon tanpa nilai ditolak', function () {
    $supplier = Supplier::create(['nama' => 'PT Farma']);
    $obat = buatObatPenerimaan();
    $oleh = User::factory()->create();

    expect(fn () => app(PenerimaanService::class)->simpan(dataPenerimaan($supplier, [
        barisPenerimaan($obat, '10', '1000', ['diskon_mode' => 'persen']),
    ]), $oleh))->toThrow(InvalidArgumentException::class)
        ->and(Penerimaan::count())->toBe(0);
});

test('nilai diskon faktur tanpa mode ditolak', function () {
    $supplier = Supplier::create(['nama' => 'PT Farma']);
    $obat = buatObatPenerimaan();
    $oleh = User::factory()->create();

    expect(fn () => app(PenerimaanService::class)->simpan(dataPenerimaan($supplier, [
        barisPenerimaan($obat, '10', '1000'),
    ], ['diskon_faktur_value' => '1000']), $oleh))
        ->toThrow(InvalidArgumentException::class)
        ->and(Penerimaan::count())->toBe(0);
});

test('ED mode bulan tahun tanpa bulan dan tahun ditolak dengan pesan wajib diisi', function () {
    $supplier = Supplier::create(['nama' => 'PT Farma']);
    $obat = buatObatPenerimaan();
    $oleh = User::factory()->create();

    expect(fn () => app(PenerimaanService::class)->simpan(dataPenerimaan($supplier, [
        barisPenerimaan($obat, ganti: ['ed_mode' => 'bulan_tahun']),
    ]), $oleh))->toThrow(InvalidArgumentException::class, 'wajib diisi')
        ->and(Penerimaan::count())->toBe(0);
});

test('opname final memblokir pembatalan faktur', function () {
    $supplier = Supplier::create(['nama' => 'PT Farma']);
    $obat = buatObatPenerimaan();
    $oleh = User::factory()->create();

    $penerimaan = app(PenerimaanService::class)->simpan(dataPenerimaan($supplier, [
        barisPenerimaan($obat, '10', '1000'),
    ]), $oleh);

    $opname = app(OpnameService::class)->simpan(['tanggal' => today()->toDateString()], $oleh);
    app(OpnameService::class)->finalkan($opname, $oleh);

    expect(fn () => app(PenerimaanService::class)->batalkan($penerimaan, $oleh, 'Salah input'))
        ->toThrow(InvalidArgumentException::class)
        ->and($penerimaan->refresh()->status)->toBe('aktif');
});

test('retur supplier draf memblokir pembatalan faktur', function () {
    $supplier = Supplier::create(['nama' => 'PT Farma']);
    $obat = buatObatPenerimaan();
    $oleh = User::factory()->create();

    $penerimaan = app(PenerimaanService::class)->simpan(dataPenerimaan($supplier, [
        barisPenerimaan($obat, '10', '1000'),
    ]), $oleh);

    app(ReturSupplierService::class)->simpan([
        'penerimaan_id' => $penerimaan->id,
        'alasan' => 'rusak',
        'tanggal' => today()->toDateString(),
        'detail' => [['stok_batch_id' => StokBatch::sole()->id, 'jumlah' => '2']],
    ], $oleh);

    expect(fn () => app(PenerimaanService::class)->batalkan($penerimaan, $oleh, 'Salah input'))
        ->toThrow(InvalidArgumentException::class)
        ->and(StokBatch::sole()->jumlah_sisa)->toBe('10.000')
        ->and($penerimaan->refresh()->status)->toBe('aktif');
});

test('referensi retur pasien memblokir pembatalan faktur walau sisa penuh', function () {
    $supplier = Supplier::create(['nama' => 'PT Farma']);
    $obat = buatObatPenerimaan();
    $oleh = User::factory()->create();

    $penerimaan = app(PenerimaanService::class)->simpan(dataPenerimaan($supplier, [
        barisPenerimaan($obat, '10', '1000'),
    ]), $oleh);
    $batch = StokBatch::sole();

    $retur = ReturPasien::create([
        'no_retur' => 'RP-UJI-1',
        'alasan' => 'Obat dikembalikan utuh',
        'tanggal' => today()->toDateString(),
    ]);
    ReturPasienDetail::create([
        'retur_id' => $retur->id,
        'obat_id' => $obat->id,
        'stok_batch_id' => $batch->id,
        'jumlah' => '2',
        'nilai_kembali' => '2000',
    ]);

    expect(fn () => app(PenerimaanService::class)->batalkan($penerimaan, $oleh, 'Salah input'))
        ->toThrow(InvalidArgumentException::class)
        ->and($batch->fresh()->jumlah_sisa)->toBe('10.000');
});

test('ED bulan tahun yang sudah lewat seluruhnya ditolak', function () {
    $supplier = Supplier::create(['nama' => 'PT Farma']);
    $obat = buatObatPenerimaan();
    $oleh = User::factory()->create();

    expect(fn () => app(PenerimaanService::class)->simpan(dataPenerimaan($supplier, [
        barisPenerimaan($obat, ganti: ['ed_mode' => 'bulan_tahun', 'ed_bulan' => 1, 'ed_tahun' => 2020]),
    ]), $oleh))->toThrow(InvalidArgumentException::class)
        ->and(Penerimaan::count())->toBe(0);
});
