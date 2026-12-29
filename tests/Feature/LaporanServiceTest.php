<?php

use App\Models\Apotek\Penerimaan;
use App\Models\Apotek\PenerimaanDetail;
use App\Models\Apotek\PengeluaranResep;
use App\Models\Apotek\PenjualanUmum;
use App\Models\Apotek\PenjualanUmumDetail;
use App\Models\Apotek\ReturPasien;
use App\Models\Apotek\ReturPasienDetail;
use App\Models\Apotek\ReturSupplier;
use App\Models\Apotek\StokBatch;
use App\Models\Billing\Pembayaran;
use App\Models\Billing\Shift;
use App\Models\Billing\Tagihan;
use App\Models\Billing\TagihanDetail;
use App\Models\Erm\Pemeriksaan;
use App\Models\Erm\Resep;
use App\Models\Erm\ResepItem;
use App\Models\Lab\Permintaan;
use App\Models\Lab\PermintaanDetail;
use App\Models\Master\Dokter;
use App\Models\Master\KategoriObat;
use App\Models\Master\MetodeBayar;
use App\Models\Master\Obat;
use App\Models\Master\Pasien;
use App\Models\Master\PemeriksaanLab;
use App\Models\Master\Poli;
use App\Models\Master\Radiologi as MasterRadiologi;
use App\Models\Master\Satuan;
use App\Models\Master\Supplier;
use App\Models\Rad\Permintaan as PermintaanRadiologi;
use App\Models\Rad\PermintaanDetail as PermintaanDetailRadiologi;
use App\Models\Registrasi\Kunjungan;
use App\Models\User;
use App\Services\Apotek\PembayaranSupplierService;
use App\Services\Apotek\PenerimaanService;
use App\Services\Apotek\ReturSupplierService;
use App\Services\Apotek\StokService;
use App\Services\Billing\LaporanService;
use App\Services\Billing\SetoranDokterService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function buatShiftLaporan(User $kasir, ?string $dibuka = null): Shift
{
    return Shift::create([
        'pengguna_id' => $kasir->id,
        'status' => 'terbuka',
        'dibuka_pada' => $dibuka ?? now(),
    ]);
}

function buatTagihanLaporan(string $total = '50000'): Tagihan
{
    return Tagihan::create([
        'no_tagihan' => 'TG-'.fake()->unique()->numerify('######'),
        'jenis' => 'farmasi',
        'subtotal' => $total,
        'diskon' => '0',
        'total' => $total,
        'status' => 'belum_bayar',
    ]);
}

function buatPembayaranLaporan(
    Tagihan $tagihan,
    Shift $shift,
    User $kasir,
    string $jumlah,
    string $metode = 'Tunai',
    string $kembalian = '0',
    ?string $waktu = null,
): Pembayaran {
    $metodeBayar = MetodeBayar::firstOrCreate(['nama' => $metode], ['aktif' => true]);

    return Pembayaran::create([
        'tagihan_id' => $tagihan->id,
        'metode_bayar_id' => $metodeBayar->id,
        'shift_id' => $shift->id,
        'kasir_id' => $kasir->id,
        'jumlah_bayar' => $jumlah,
        'kembalian' => $kembalian,
        'dibayar_pada' => $waktu ?? now(),
    ]);
}

test('rekap shift menjumlahkan pembayaran bersih per metode', function () {
    $kasir = User::factory()->create(['nama' => 'Kasir A']);
    $shift = buatShiftLaporan($kasir);
    $tagihan = buatTagihanLaporan();

    buatPembayaranLaporan($tagihan, $shift, $kasir, '60000', 'Tunai', '5000');
    buatPembayaranLaporan($tagihan, $shift, $kasir, '40000', 'Transfer Bank');

    $shiftLain = buatShiftLaporan($kasir);
    buatPembayaranLaporan($tagihan, $shiftLain, $kasir, '10000', 'Tunai', '0', now()->subMonth()->toDateTimeString());

    $hasil = app(LaporanService::class)->rekapShift(today(), today());

    $tunai = $hasil->firstWhere('metode', 'Tunai');
    $transfer = $hasil->firstWhere('metode', 'Transfer Bank');

    expect($hasil)->toHaveCount(2)
        ->and($tunai['jumlah'])->toBe('55000.00')
        ->and($tunai['kasir'])->toBe('Kasir A')
        ->and($transfer['jumlah'])->toBe('40000.00');
});

function buatObatLaporan(string $golongan = 'keras', ?string $margin = '20.00'): Obat
{
    $kategori = KategoriObat::firstOrCreate(['nama' => 'Umum']);
    $satuan = Satuan::firstOrCreate(['nama' => 'tablet']);

    return Obat::create([
        'kode' => 'OBT-'.Str::upper(Str::random(6)),
        'nama' => 'Obat '.$golongan,
        'kategori_obat_id' => $kategori->id,
        'satuan_id' => $satuan->id,
        'golongan' => $golongan,
        'margin_persen' => $margin,
        'aktif' => true,
    ]);
}

function buatBatchLaporan(Obat $obat, string $hna = '10000', ?string $ppn = '10', string $jumlah = '100'): StokBatch
{
    $supplier = Supplier::firstOrCreate(['nama' => 'Supplier Laporan']);
    $penerimaan = Penerimaan::create([
        'no_faktur' => 'F-'.Str::upper(Str::random(8)),
        'supplier_id' => $supplier->id,
        'tanggal_faktur' => today(),
        'tanggal_terima' => today(),
        'ppn_persen' => $ppn,
        'total' => '0',
    ]);
    $detail = PenerimaanDetail::create([
        'penerimaan_id' => $penerimaan->id,
        'obat_id' => $obat->id,
        'nomor_bets' => 'B-'.Str::upper(Str::random(6)),
        'tanggal_kedaluwarsa' => today()->addYear()->toDateString(),
        'jumlah' => $jumlah,
        'harga_beli' => $hna,
    ]);

    return app(StokService::class)->tambahBatch($detail);
}

/**
 * @return array{resep: Resep, kunjungan: Kunjungan}
 */
function siapkanResepLaporan(): array
{
    $pasien = Pasien::factory()->create();
    $poli = Poli::factory()->create();
    $dokter = Dokter::factory()->create(['poli_id' => $poli->id]);
    $kunjungan = Kunjungan::factory()->create([
        'pasien_id' => $pasien->id,
        'jenis_kunjungan' => 'poli',
        'status' => 'farmasi',
    ]);
    $pemeriksaan = Pemeriksaan::factory()->create([
        'kunjungan_id' => $kunjungan->id,
        'poli_id' => $poli->id,
        'dokter_id' => $dokter->id,
        'tarif_konsultasi' => '0',
    ]);
    $resep = Resep::create([
        'pemeriksaan_id' => $pemeriksaan->id,
        'dokter_id' => $dokter->id,
        'no_resep' => 'R-'.Str::upper(Str::random(8)),
        'status' => 'diserahkan',
        'diserahkan_pada' => now(),
    ]);

    return ['resep' => $resep, 'kunjungan' => $kunjungan];
}

function buatPenjualanResepLaporan(StokBatch $batch, string $jumlah = '2', string $harga = '13200'): Tagihan
{
    $siap = siapkanResepLaporan();
    $item = ResepItem::create([
        'resep_id' => $siap['resep']->id,
        'jenis' => 'reguler',
        'obat_id' => $batch->obat_id,
        'jumlah' => $jumlah,
        'harga_satuan' => $harga,
    ]);
    PengeluaranResep::create([
        'resep_item_id' => $item->id,
        'obat_id' => $batch->obat_id,
        'stok_batch_id' => $batch->id,
        'jumlah' => $jumlah,
        'harga_jual_satuan' => $harga,
    ]);
    $total = bcmul($jumlah, $harga, 2);

    return Tagihan::create([
        'no_tagihan' => 'TG-'.fake()->unique()->numerify('######'),
        'kunjungan_id' => $siap['kunjungan']->id,
        'jenis' => 'farmasi',
        'subtotal' => $total,
        'diskon' => '0',
        'total' => $total,
        'status' => 'belum_bayar',
    ]);
}

function buatPenjualanUmumLaporan(StokBatch $batch, string $jumlah = '1', string $harga = '13200'): Tagihan
{
    $total = bcmul($jumlah, $harga, 2);
    $penjualan = PenjualanUmum::create([
        'no_penjualan' => 'PJ-'.Str::upper(Str::random(8)),
        'tanggal' => today(),
        'total' => $total,
        'status' => 'menunggu_bayar',
    ]);
    PenjualanUmumDetail::create([
        'penjualan_id' => $penjualan->id,
        'obat_id' => $batch->obat_id,
        'stok_batch_id' => $batch->id,
        'jumlah' => $jumlah,
        'harga_satuan' => $harga,
        'subtotal' => $total,
    ]);

    return Tagihan::create([
        'no_tagihan' => 'TG-'.fake()->unique()->numerify('######'),
        'penjualan_umum_id' => $penjualan->id,
        'jenis' => 'farmasi',
        'subtotal' => $total,
        'diskon' => '0',
        'total' => $total,
        'status' => 'belum_bayar',
    ]);
}

function buatReturLaporan(Tagihan $tagihan, StokBatch $batch, string $jumlah, string $nilai, User $penyetuju): ReturPasien
{
    $resep = $tagihan->kunjungan_id === null
        ? null
        : Resep::whereHas('pemeriksaan', fn ($query) => $query->where('kunjungan_id', $tagihan->kunjungan_id))->firstOrFail();

    $retur = ReturPasien::create([
        'no_retur' => 'RT-'.Str::upper(Str::random(8)),
        'resep_id' => $resep?->id,
        'penjualan_id' => $tagihan->penjualan_umum_id,
        'alasan' => 'Uji laporan',
        'tanggal' => today(),
        'total_pengembalian' => $nilai,
        'disetujui_oleh' => $penyetuju->id,
    ]);
    ReturPasienDetail::create([
        'retur_id' => $retur->id,
        'obat_id' => $batch->obat_id,
        'stok_batch_id' => $batch->id,
        'jumlah' => $jumlah,
        'nilai_kembali' => $nilai,
    ]);

    return $retur;
}

test('penjualan apotek memisahkan poli dan umum serta menghitung hpp', function () {
    $obat = buatObatLaporan('keras');
    $batch = buatBatchLaporan($obat, '10000', '10');

    buatPenjualanResepLaporan($batch, '2');
    buatPenjualanUmumLaporan($batch, '1');

    $hasil = app(LaporanService::class)->penjualanApotek(today(), today());

    expect($hasil['sumber']['poli']['pendapatan'])->toBe('26400.00')
        ->and($hasil['sumber']['umum']['pendapatan'])->toBe('13200.00')
        ->and($hasil['neto']['pendapatan'])->toBe('39600.00')
        ->and($hasil['neto']['hpp'])->toBe('33000.00')
        ->and($hasil['neto']['laba'])->toBe('6600.00');
});

test('penjualan apotek mengurangi retur disetujui', function () {
    $user = User::factory()->create();
    $obat = buatObatLaporan('keras');
    $batch = buatBatchLaporan($obat, '10000', '10');
    $tagihanResep = buatPenjualanResepLaporan($batch, '2');
    buatPenjualanUmumLaporan($batch, '1');
    buatReturLaporan($tagihanResep, $batch, '1', '13200', $user);

    $hasil = app(LaporanService::class)->penjualanApotek(today(), today());

    expect($hasil['sumber']['poli']['pendapatan'])->toBe('26400.00')
        ->and($hasil['sumber']['umum']['pendapatan'])->toBe('13200.00')
        ->and($hasil['sumber']['retur']['pendapatan'])->toBe('-13200.00')
        ->and($hasil['neto']['pendapatan'])->toBe('26400.00')
        ->and($hasil['neto']['hpp'])->toBe('22000.00')
        ->and($hasil['neto']['laba'])->toBe('4400.00');
});

test('penjualan apotek mengeluarkan tagihan batal', function () {
    $obat = buatObatLaporan('keras');
    $batch = buatBatchLaporan($obat, '10000', '10');
    $tagihan = buatPenjualanResepLaporan($batch, '2');

    $tagihan->update(['status' => 'batal']);

    $hasil = app(LaporanService::class)->penjualanApotek(today(), today());

    expect($hasil['sumber']['poli']['pendapatan'])->toBe('0.00')
        ->and($hasil['dibatalkan'])->toBe('26400.00');
});

test('penjualan apotek memecah racikan ke golongan bahan', function () {
    $keras = buatObatLaporan('keras');
    $bebas = buatObatLaporan('bebas');
    $batchKeras = buatBatchLaporan($keras, '10000', '10');
    $batchBebas = buatBatchLaporan($bebas, '5000', '10');

    $siap = siapkanResepLaporan();
    $item = ResepItem::create([
        'resep_id' => $siap['resep']->id,
        'jenis' => 'racikan',
        'obat_id' => null,
        'nama_racikan' => 'Racikan uji',
        'jumlah' => '1',
        'harga_satuan' => '26400',
    ]);
    PengeluaranResep::create([
        'resep_item_id' => $item->id,
        'obat_id' => $keras->id,
        'stok_batch_id' => $batchKeras->id,
        'jumlah' => '1',
        'harga_jual_satuan' => '13200',
    ]);
    PengeluaranResep::create([
        'resep_item_id' => $item->id,
        'obat_id' => $bebas->id,
        'stok_batch_id' => $batchBebas->id,
        'jumlah' => '2',
        'harga_jual_satuan' => '6600',
    ]);
    Tagihan::create([
        'no_tagihan' => 'TG-'.fake()->unique()->numerify('######'),
        'kunjungan_id' => $siap['kunjungan']->id,
        'jenis' => 'farmasi',
        'subtotal' => '26400',
        'diskon' => '0',
        'total' => '26400',
        'status' => 'belum_bayar',
    ]);

    $hasil = app(LaporanService::class)->penjualanApotek(today(), today());
    $golongan = $hasil['golongan']->keyBy('golongan');

    expect($golongan['keras']['pendapatan'])->toBe('13200.00')
        ->and($golongan['keras']['hpp'])->toBe('11000.00')
        ->and($golongan['bebas']['pendapatan'])->toBe('13200.00')
        ->and($golongan['bebas']['hpp'])->toBe('11000.00');
});

test('penjualan apotek menghitung jasa racik dan embalase tanpa hpp', function () {
    $siap = siapkanResepLaporan();
    $obat = buatObatLaporan('keras');
    $item = ResepItem::create([
        'resep_id' => $siap['resep']->id,
        'jenis' => 'reguler',
        'obat_id' => $obat->id,
        'jumlah' => '1',
        'harga_satuan' => '0',
    ]);
    $tagihan = Tagihan::create([
        'no_tagihan' => 'TG-'.fake()->unique()->numerify('######'),
        'kunjungan_id' => $siap['kunjungan']->id,
        'jenis' => 'farmasi',
        'subtotal' => '7000',
        'diskon' => '0',
        'total' => '7000',
        'status' => 'belum_bayar',
    ]);
    TagihanDetail::create([
        'tagihan_id' => $tagihan->id,
        'komponen' => 'jasa_racik',
        'referensi_tipe' => 'erm_resep_item',
        'referensi_id' => $item->id,
        'deskripsi' => 'Jasa racik',
        'jumlah' => '1',
        'harga_satuan' => '5000',
        'subtotal' => '5000',
    ]);
    TagihanDetail::create([
        'tagihan_id' => $tagihan->id,
        'komponen' => 'embalase',
        'referensi_tipe' => 'erm_resep_item',
        'referensi_id' => $item->id,
        'deskripsi' => 'Embalase',
        'jumlah' => '1',
        'harga_satuan' => '2000',
        'subtotal' => '2000',
    ]);

    $hasil = app(LaporanService::class)->penjualanApotek(today(), today());

    expect($hasil['sumber']['jasa']['pendapatan'])->toBe('7000.00')
        ->and($hasil['sumber']['jasa']['hpp'])->toBe('0.00')
        ->and($hasil['neto']['laba'])->toBe('7000.00');
});

test('penjualan apotek menghitung sisa tagihan belum dibayar', function () {
    $obat = buatObatLaporan('keras');
    $batch = buatBatchLaporan($obat, '10000', '10');
    $tagihan = buatPenjualanResepLaporan($batch, '1');

    $kasir = User::factory()->create();
    $shift = buatShiftLaporan($kasir);
    buatPembayaranLaporan($tagihan, $shift, $kasir, '6000', 'Tunai', '1000');

    $hasil = app(LaporanService::class)->penjualanApotek(today(), today());

    expect($hasil['belum_dibayar'])->toBe('8200.00');
});

test('laporan lab memisahkan kategori lab dan radiologi', function () {
    $pasien = Pasien::factory()->create();
    $kunjungan = Kunjungan::factory()->create([
        'pasien_id' => $pasien->id,
        'jenis_kunjungan' => 'lab_mandiri',
        'status' => 'lab',
    ]);
    $permintaan = Permintaan::factory()->for($kunjungan)->create(['dikunci' => true]);

    $lab = PemeriksaanLab::create(['kode' => 'LAB-1', 'nama' => 'Darah', 'tarif' => '50000', 'kategori' => 'lab', 'aktif' => true]);
    $radiologi = PemeriksaanLab::create(['kode' => 'RAD-1', 'nama' => 'Rontgen', 'tarif' => '100000', 'kategori' => 'radiologi', 'aktif' => true]);

    $detailLab = PermintaanDetail::create(['permintaan_id' => $permintaan->id, 'pemeriksaan_lab_id' => $lab->id, 'tarif' => '50000']);
    $detailRadiologi = PermintaanDetail::create(['permintaan_id' => $permintaan->id, 'pemeriksaan_lab_id' => $radiologi->id, 'tarif' => '100000']);

    $tagihan = Tagihan::create([
        'no_tagihan' => 'TG-'.fake()->unique()->numerify('######'),
        'kunjungan_id' => $kunjungan->id,
        'jenis' => 'lab',
        'subtotal' => '150000',
        'diskon' => '0',
        'total' => '150000',
        'status' => 'belum_bayar',
    ]);

    foreach ([[$detailLab, '50000'], [$detailRadiologi, '100000']] as [$detail, $subtotal]) {
        TagihanDetail::create([
            'tagihan_id' => $tagihan->id,
            'komponen' => 'lab',
            'referensi_tipe' => 'lab_permintaan_detail',
            'referensi_id' => $detail->id,
            'deskripsi' => 'Pemeriksaan',
            'jumlah' => '1',
            'harga_satuan' => $subtotal,
            'subtotal' => $subtotal,
        ]);
    }

    $hasil = app(LaporanService::class)->pendapatanLab(today(), today());

    expect($hasil['lab']['jumlah'])->toBe('50000.00')
        ->and($hasil['radiologi']['jumlah'])->toBe('100000.00');

    $tagihan->update(['status' => 'batal']);

    expect(app(LaporanService::class)->pendapatanLab(today(), today()))->toBeEmpty();
});

test('pendapatanRadiologi mengelompokkan per bidang dan mengabaikan tagihan batal', function () {
    $kunjungan = Kunjungan::factory()->create([
        'jenis_kunjungan' => 'radiologi_mandiri',
        'status' => 'radiologi',
    ]);
    $permintaan = PermintaanRadiologi::factory()->for($kunjungan)->create(['dikunci' => true]);
    $rad = MasterRadiologi::create(['kode' => 'RAD-1', 'nama' => 'Thorax PA', 'bidang' => 'XRAY', 'harga_umum' => '85000', 'aktif' => true]);
    $detail = PermintaanDetailRadiologi::create(['permintaan_id' => $permintaan->id, 'radiologi_id' => $rad->id, 'tarif' => '85000']);

    $tagihan = Tagihan::create([
        'no_tagihan' => 'TG-'.fake()->unique()->numerify('######'),
        'kunjungan_id' => $kunjungan->id,
        'jenis' => 'radiologi',
        'subtotal' => '85000',
        'diskon' => '0',
        'total' => '85000',
        'status' => 'belum_bayar',
    ]);

    TagihanDetail::create([
        'tagihan_id' => $tagihan->id,
        'komponen' => 'radiologi',
        'referensi_tipe' => 'rad_permintaan_detail',
        'referensi_id' => $detail->id,
        'deskripsi' => 'Thorax PA',
        'jumlah' => '1',
        'harga_satuan' => '85000',
        'subtotal' => '85000',
    ]);

    $hasil = app(LaporanService::class)->pendapatanRadiologi(today(), today());

    expect($hasil['XRAY']['jumlah'])->toBe('85000.00')
        ->and($hasil['XRAY']['baris'])->toBe(1);

    $tagihan->update(['status' => 'batal']);

    expect(app(LaporanService::class)->pendapatanRadiologi(today(), today()))->toBeEmpty();
});

function buatKonsultasiLaporan(Shift $shift, User $kasir, string $total): void
{
    $poli = Poli::factory()->create();
    $pasien = Pasien::factory()->create();
    $dokter = Dokter::factory()->create(['poli_id' => $poli->id]);
    $kunjungan = Kunjungan::factory()->create([
        'pasien_id' => $pasien->id,
        'jenis_kunjungan' => 'poli',
        'status' => 'farmasi',
    ]);
    $pemeriksaan = Pemeriksaan::factory()->create([
        'kunjungan_id' => $kunjungan->id,
        'poli_id' => $poli->id,
        'dokter_id' => $dokter->id,
        'tarif_konsultasi' => $total,
    ]);
    $tagihan = Tagihan::create([
        'no_tagihan' => 'TG-'.fake()->unique()->numerify('######'),
        'kunjungan_id' => $kunjungan->id,
        'jenis' => 'farmasi',
        'subtotal' => $total,
        'diskon' => '0',
        'total' => $total,
        'status' => 'lunas',
    ]);
    TagihanDetail::create([
        'tagihan_id' => $tagihan->id,
        'komponen' => 'konsultasi',
        'referensi_tipe' => 'erm_pemeriksaan',
        'referensi_id' => $pemeriksaan->id,
        'deskripsi' => 'Biaya periksa',
        'jumlah' => '1',
        'harga_satuan' => $total,
        'subtotal' => $total,
    ]);
    buatPembayaranLaporan($tagihan, $shift, $kasir, $total, 'Tunai');
}

test('laporan setoran dokter mengelompokkan per shift', function () {
    $kasirA = User::factory()->create(['nama' => 'Kasir A']);
    $kasirB = User::factory()->create(['nama' => 'Kasir B']);
    $shiftA = buatShiftLaporan($kasirA);
    $shiftB = buatShiftLaporan($kasirB);

    buatKonsultasiLaporan($shiftA, $kasirA, '50000');
    buatKonsultasiLaporan($shiftB, $kasirB, '40000');

    $kasirC = User::factory()->create(['nama' => 'Kasir C']);
    $shiftC = buatShiftLaporan($kasirC);
    buatKonsultasiLaporan($shiftC, $kasirC, '30000');
    Pembayaran::where('shift_id', $shiftC->id)->update(['dibayar_pada' => now()->subDay()]);

    $hasil = app(SetoranDokterService::class)->laporan(today(), today());

    $barisA = $hasil->firstWhere('shift_id', $shiftA->id);
    $barisB = $hasil->firstWhere('shift_id', $shiftB->id);

    expect($hasil)->toHaveCount(2)
        ->and($barisA['kasir'])->toBe('Kasir A')
        ->and($barisA['jumlah'])->toBe('50000.00')
        ->and($barisB['kasir'])->toBe('Kasir B')
        ->and($barisB['jumlah'])->toBe('40000.00');
});

test('laporan apotek tidak menghitung penjualan di luar rentang tanggal', function () {
    $obat = buatObatLaporan('keras');
    $batch = buatBatchLaporan($obat, '10000', '10');

    $resep = buatPenjualanResepLaporan($batch, '2');
    Resep::whereHas('pemeriksaan', fn ($query) => $query->where('kunjungan_id', $resep->kunjungan_id))
        ->update(['diserahkan_pada' => now()->subDay()]);

    $umum = buatPenjualanUmumLaporan($batch, '1');
    PenjualanUmum::whereKey($umum->penjualan_umum_id)->update(['tanggal' => now()->subDay()->toDateString()]);

    $hasil = app(LaporanService::class)->penjualanApotek(today(), today());

    expect($hasil['sumber']['poli']['pendapatan'])->toBe('0.00')
        ->and($hasil['sumber']['umum']['pendapatan'])->toBe('0.00')
        ->and($hasil['neto']['pendapatan'])->toBe('0.00');
});

test('laporan lab tidak menghitung tagihan di luar rentang tanggal', function () {
    $pasien = Pasien::factory()->create();
    $kunjungan = Kunjungan::factory()->create([
        'pasien_id' => $pasien->id,
        'jenis_kunjungan' => 'lab_mandiri',
        'status' => 'lab',
    ]);
    $permintaan = Permintaan::factory()->for($kunjungan)->create(['dikunci' => true]);
    $pemeriksaan = PemeriksaanLab::create(['kode' => 'LAB-2', 'nama' => 'Darah', 'tarif' => '50000', 'kategori' => 'lab', 'aktif' => true]);
    $detail = PermintaanDetail::create(['permintaan_id' => $permintaan->id, 'pemeriksaan_lab_id' => $pemeriksaan->id, 'tarif' => '50000']);
    $tagihan = Tagihan::create([
        'no_tagihan' => 'TG-'.fake()->unique()->numerify('######'),
        'kunjungan_id' => $kunjungan->id,
        'jenis' => 'lab',
        'subtotal' => '50000',
        'diskon' => '0',
        'total' => '50000',
        'status' => 'belum_bayar',
    ]);
    TagihanDetail::create([
        'tagihan_id' => $tagihan->id,
        'komponen' => 'lab',
        'referensi_tipe' => 'lab_permintaan_detail',
        'referensi_id' => $detail->id,
        'deskripsi' => 'Pemeriksaan',
        'jumlah' => '1',
        'harga_satuan' => '50000',
        'subtotal' => '50000',
    ]);
    $tagihan->update(['created_at' => now()->subDay()]);

    expect(app(LaporanService::class)->pendapatanLab(today(), today()))->toBeEmpty();
});

test('penjualan umum yang dibatalkan tidak masuk penjualan', function () {
    $obat = buatObatLaporan('keras');
    $batch = buatBatchLaporan($obat, '10000', '10');
    $tagihan = buatPenjualanUmumLaporan($batch, '1');

    $tagihan->update(['status' => 'batal']);

    $hasil = app(LaporanService::class)->penjualanApotek(today(), today());

    expect($hasil['sumber']['umum']['pendapatan'])->toBe('0.00')
        ->and($hasil['dibatalkan'])->toBe('13200.00');
});

test('retur dari tagihan batal tidak dihitung', function () {
    $user = User::factory()->create();
    $obat = buatObatLaporan('keras');
    $batch = buatBatchLaporan($obat, '10000', '10');
    $tagihan = buatPenjualanResepLaporan($batch, '2');
    buatReturLaporan($tagihan, $batch, '1', '13200', $user);

    $tagihan->update(['status' => 'batal']);

    $hasil = app(LaporanService::class)->penjualanApotek(today(), today());

    expect($hasil['sumber']['poli']['pendapatan'])->toBe('0.00')
        ->and($hasil['sumber']['retur']['pendapatan'])->toBe('0.00');
});

test('laporan setoran tidak menjalankan query per shift', function () {
    $kasir = User::factory()->create();
    buatKonsultasiLaporan(buatShiftLaporan($kasir), $kasir, '50000');

    DB::enableQueryLog();
    app(SetoranDokterService::class)->laporan(today(), today());
    $satuShift = count(DB::getQueryLog());
    DB::flushQueryLog();

    for ($i = 0; $i < 4; $i++) {
        buatKonsultasiLaporan(buatShiftLaporan($kasir), $kasir, '50000');
    }
    DB::flushQueryLog();

    app(SetoranDokterService::class)->laporan(today(), today());

    expect(count(DB::getQueryLog()))->toBe($satuShift);
});

test('total laporan dijumlahkan dengan bcmath', function () {
    $baris = collect([['jumlah' => '0.10'], ['jumlah' => '0.20']]);

    expect(app(LaporanService::class)->total($baris))->toBe('0.30');
});

function buatFakturPembelianLap(Supplier $supplier, User $oleh, string $noFaktur, string $tanggalFaktur): Penerimaan
{
    $satuan = Satuan::firstOrCreate(['nama' => 'Tablet '.fake()->unique()->numerify('###')]);
    $obat = Obat::create([
        'kode' => 'OBT-'.Str::upper(Str::random(6)),
        'nama' => 'Obat Beli '.Str::upper(Str::random(4)),
        'satuan_id' => $satuan->id,
        'golongan' => 'bebas',
        'aktif' => true,
    ]);

    return app(PenerimaanService::class)->simpan([
        'no_faktur' => $noFaktur,
        'supplier_id' => $supplier->id,
        'tanggal_faktur' => $tanggalFaktur,
        'tanggal_terima' => $tanggalFaktur,
        'detail' => [[
            'obat_id' => $obat->id,
            'nomor_bets' => 'B-'.Str::upper(Str::random(6)),
            'tanggal_kedaluwarsa' => today()->addYear()->toDateString(),
            'jumlah' => '10',
            'harga_beli' => '1000',
        ]],
    ], $oleh);
}

test('rekap pembelian per supplier memakai posisi tutup buku per rentang', function () {
    $oleh = User::factory()->create();
    $supplierA = Supplier::create(['nama' => 'PT Alpha']);
    $supplierB = Supplier::create(['nama' => 'PT Beta']);
    $metode = MetodeBayar::create(['nama' => 'Transfer', 'aktif' => true]);

    $fakturA = buatFakturPembelianLap($supplierA, $oleh, 'F-BELI-A', '2026-11-25');
    $fakturB = buatFakturPembelianLap($supplierB, $oleh, 'F-BELI-B', '2026-11-25');
    buatFakturPembelianLap($supplierA, $oleh, 'F-BELI-LUAR', '2026-10-25');
    $batal = buatFakturPembelianLap($supplierA, $oleh, 'F-BELI-BATAL', '2026-11-26');
    app(PenerimaanService::class)->batalkan($batal, $oleh, 'Salah input');

    $bayar = fn (Penerimaan $p, string $jumlah, string $tanggal) => app(PembayaranSupplierService::class)->bayar($p, [
        'tanggal_bayar' => $tanggal,
        'jumlah_bayar' => $jumlah,
        'metode_bayar_id' => $metode->id,
    ], $oleh);

    $bayar($fakturA, '4000', '2026-11-26');
    $bayar($fakturA, '3000', '2026-12-05');
    $bayar($fakturB, '10000', '2026-11-26');

    $batchA = StokBatch::where('obat_id', $fakturA->penerimaanDetail->first()->obat_id)->sole();
    $retur = app(ReturSupplierService::class)->simpan([
        'penerimaan_id' => $fakturA->id,
        'alasan' => 'rusak',
        'tanggal' => '2026-11-28',
        'detail' => [['stok_batch_id' => $batchA->id, 'jumlah' => '2']],
    ], $oleh);
    app(ReturSupplierService::class)->kirim($retur, $oleh);
    app(ReturSupplierService::class)->terima($retur, $oleh);
    ReturSupplier::whereKey($retur->id)->update(['updated_at' => '2026-12-05 10:00:00']);

    $layanan = app(LaporanService::class);

    $november = $layanan->pembelianPerSupplier(Carbon::parse('2026-11-01'), Carbon::parse('2026-11-30'));
    $perSupplierNov = $november['baris']->keyBy('supplier');

    expect($perSupplierNov['PT Alpha'])->toMatchArray([
        'jumlah_faktur' => 1,
        'total' => '10000.00',
        'terbayar' => '4000.00',
        'kredit' => '0.00',
        'sisa' => '6000.00',
    ])->and($perSupplierNov['PT Beta']['sisa'])->toBe('0.00')
        ->and($november['total'])->toMatchArray([
            'jumlah_faktur' => 2,
            'total' => '20000.00',
            'terbayar' => '14000.00',
            'kredit' => '0.00',
            'sisa' => '6000.00',
        ]);

    $desember = $layanan->pembelianPerSupplier(Carbon::parse('2026-11-01'), Carbon::parse('2026-12-31'));
    $perSupplierDes = $desember['baris']->keyBy('supplier');

    expect($perSupplierDes['PT Alpha'])->toMatchArray([
        'jumlah_faktur' => 1,
        'total' => '10000.00',
        'terbayar' => '7000.00',
        'kredit' => '2000.00',
        'sisa' => '1000.00',
    ])->and($desember['total']['sisa'])->toBe('1000.00');
});

test('rincian penjualan berfraksi sen cocok dengan ringkasan', function () {
    $obat = buatObatLaporan('keras');
    $batch = buatBatchLaporan($obat, '3333.33', '11', '100');
    buatPenjualanResepLaporan($batch, '0.5', '3700.37');

    $layanan = app(LaporanService::class);
    $rincian = $layanan->penjualanDetail(today(), today());
    $ringkasan = $layanan->penjualanApotek(today(), today());

    $totalPendapatan = $rincian->reduce(fn ($t, $b) => bcadd($t, $b['pendapatan'], 6), '0.000000');
    $totalHpp = $rincian->reduce(fn ($t, $b) => bcadd($t, $b['hpp'], 6), '0.000000');

    expect(bcadd($totalPendapatan, '0.005', 2))->toBe($ringkasan['sumber']['poli']['pendapatan'])
        ->and(bcadd($totalHpp, '0.005', 2))->toBe($ringkasan['sumber']['poli']['hpp']);
});

test('rincian penjualan cocok dengan ringkasan per sumber', function () {
    $user = User::factory()->create();
    $obat = buatObatLaporan('keras');
    $batch = buatBatchLaporan($obat, '10000', '10');
    $tagihanResep = buatPenjualanResepLaporan($batch, '2');
    buatPenjualanUmumLaporan($batch, '1');
    buatReturLaporan($tagihanResep, $batch, '1', '13200', $user);

    $itemResep = ResepItem::latest('id')->first();
    TagihanDetail::create([
        'tagihan_id' => $tagihanResep->id,
        'komponen' => 'jasa_racik',
        'referensi_tipe' => 'erm_resep_item',
        'referensi_id' => $itemResep->id,
        'deskripsi' => 'Jasa racik',
        'jumlah' => '1',
        'harga_satuan' => '5000',
        'subtotal' => '5000',
    ]);

    $layanan = app(LaporanService::class);
    $rincian = $layanan->penjualanDetail(today(), today());
    $ringkasan = $layanan->penjualanApotek(today(), today());

    foreach (['poli', 'umum', 'jasa', 'retur'] as $sumberKunci) {
        $barisSumber = $rincian->where('sumber', $sumberKunci);
        $pendapatan = $barisSumber->reduce(fn ($t, $b) => bcadd($t, $b['pendapatan'], 2), '0.00');
        $hpp = $barisSumber->reduce(fn ($t, $b) => bcadd($t, $b['hpp'], 2), '0.00');

        expect($pendapatan)->toBe($ringkasan['sumber'][$sumberKunci]['pendapatan'])
            ->and($hpp)->toBe($ringkasan['sumber'][$sumberKunci]['hpp']);
    }

    $barisPoli = $rincian->where('sumber', 'poli')->first();
    $barisJasa = $rincian->where('sumber', 'jasa')->first();
    $barisRetur = $rincian->where('sumber', 'retur')->first();

    expect($barisPoli['no_dokumen'])->toBe(Resep::sole()->no_resep)
        ->and($barisPoli['pasien_pembeli'])->not->toBe('-')
        ->and($barisPoli['golongan'])->toBe('keras')
        ->and($barisJasa['obat'])->toBe('Jasa Racik')
        ->and($barisJasa['hpp'])->toBe('0.000000')
        ->and($barisJasa['golongan'])->toBeNull()
        ->and($barisRetur['pendapatan'])->toBe('-13200.000000')
        ->and($barisRetur['hpp'])->toBe('-11000.000000')
        ->and($barisRetur['harga_satuan'])->toBe('13200.00');
});

test('agregasi pembelian dari rincian sama dengan rekap langsung dan urut ketiga memakai id', function () {
    $oleh = User::factory()->create();
    $supplier = Supplier::create(['nama' => 'PT Alpha']);

    // Dibuat berurutan: ZZZ lebih dulu agar urutan id berbeda dari urutan no_faktur.
    buatFakturPembelianLap($supplier, $oleh, 'F-URUT-ZZZ', '2026-11-25');
    buatFakturPembelianLap($supplier, $oleh, 'F-URUT-AAA', '2026-11-25');

    $layanan = app(LaporanService::class);
    $detail = $layanan->pembelianDetail(Carbon::parse('2026-11-01'), Carbon::parse('2026-11-30'));

    expect($detail->map->no_faktur->all())->toBe(['F-URUT-ZZZ', 'F-URUT-AAA'])
        ->and($layanan->pembelianPerSupplierDariDetail($detail))
        ->toMatchArray($layanan->pembelianPerSupplier(Carbon::parse('2026-11-01'), Carbon::parse('2026-11-30')));
});

test('rincian pembelian memakai posisi as-of yang sama dengan rekap', function () {
    $oleh = User::factory()->create();
    $supplier = Supplier::create(['nama' => 'PT Alpha']);
    $metode = MetodeBayar::firstOrCreate(['nama' => 'Transfer'], ['aktif' => true]);
    $faktur = buatFakturPembelianLap($supplier, $oleh, 'F-BELI-DETAIL', '2026-11-25');

    app(PembayaranSupplierService::class)->bayar($faktur, [
        'tanggal_bayar' => '2026-11-26',
        'jumlah_bayar' => '4000',
        'metode_bayar_id' => $metode->id,
    ], $oleh);

    $batch = StokBatch::where('obat_id', $faktur->penerimaanDetail->first()->obat_id)->sole();
    $retur = app(ReturSupplierService::class)->simpan([
        'penerimaan_id' => $faktur->id,
        'alasan' => 'rusak',
        'tanggal' => '2026-11-28',
        'detail' => [['stok_batch_id' => $batch->id, 'jumlah' => '2']],
    ], $oleh);
    app(ReturSupplierService::class)->kirim($retur, $oleh);
    app(ReturSupplierService::class)->terima($retur, $oleh);
    ReturSupplier::whereKey($retur->id)->update(['updated_at' => '2026-12-05 10:00:00']);

    $layanan = app(LaporanService::class);

    $november = $layanan->pembelianDetail(Carbon::parse('2026-11-01'), Carbon::parse('2026-11-30'))->firstWhere('no_faktur', 'F-BELI-DETAIL');
    $desember = $layanan->pembelianDetail(Carbon::parse('2026-11-01'), Carbon::parse('2026-12-31'))->firstWhere('no_faktur', 'F-BELI-DETAIL');

    expect($november)->toMatchArray([
        'tanggal_faktur' => '2026-11-25',
        'supplier' => 'PT Alpha',
        'total' => '10000.00',
        'terbayar' => '4000.00',
        'kredit' => '0.00',
        'sisa' => '6000.00',
    ])->and($desember)->toMatchArray([
        'terbayar' => '4000.00',
        'kredit' => '2000.00',
        'sisa' => '4000.00',
    ]);
});

test('agregasi jasa per resep menjumlahkan komponen per nomor resep', function () {
    $obat = buatObatLaporan('keras');
    $batch = buatBatchLaporan($obat, '10000', '10');
    $tagihan = buatPenjualanResepLaporan($batch, '2');
    $item = ResepItem::latest('id')->first();

    foreach ([
        ['jasa_racik', '5000'],
        ['embalase', '1000'],
        ['embalase', '2000'],
    ] as [$komponen, $subtotal]) {
        TagihanDetail::create([
            'tagihan_id' => $tagihan->id,
            'komponen' => $komponen,
            'referensi_tipe' => 'erm_resep_item',
            'referensi_id' => $item->id,
            'deskripsi' => $komponen,
            'jumlah' => '1',
            'harga_satuan' => $subtotal,
            'subtotal' => $subtotal,
        ]);
    }

    $hasil = app(LaporanService::class)->penjualanJasaPerResep(today(), today());

    expect($hasil)->toHaveCount(1)
        ->and($hasil[0]['jasa_racik'])->toBe('5000.00')
        ->and($hasil[0]['embalase'])->toBe('3000.00')
        ->and($hasil[0]['total'])->toBe('8000.00')
        ->and($hasil[0]['no_resep'])->toBe(Resep::sole()->no_resep)
        ->and($hasil[0]['tanggal'])->toBe(today()->toDateString());
});

test('baris retur pada rincian membawa asal sesuai dokumen asal', function () {
    $user = User::factory()->create();
    $obat = buatObatLaporan('keras');
    $batch = buatBatchLaporan($obat, '10000', '10');
    $tagihanResep = buatPenjualanResepLaporan($batch, '2');
    $tagihanUmum = buatPenjualanUmumLaporan($batch, '1');
    buatReturLaporan($tagihanResep, $batch, '1', '13200', $user);
    buatReturLaporan($tagihanUmum, $batch, '1', '13200', $user);

    $rincian = app(LaporanService::class)->penjualanDetail(today(), today());
    $retur = $rincian->where('sumber', 'retur');

    expect($retur)->toHaveCount(2)
        ->and($retur->contains(fn ($b) => $b['asal'] === 'poli'))->toBeTrue()
        ->and($retur->contains(fn ($b) => $b['asal'] === 'umum'))->toBeTrue();
});
