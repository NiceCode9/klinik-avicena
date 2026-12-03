<?php

use App\Events\ReturPasienDisetujui;
use App\Models\Apotek\MutasiStok;
use App\Models\Apotek\Penerimaan;
use App\Models\Apotek\PenerimaanDetail;
use App\Models\Apotek\PengeluaranResep;
use App\Models\Apotek\PenjualanUmum;
use App\Models\Apotek\ReturPasien;
use App\Models\Apotek\StokBatch;
use App\Models\Billing\Tagihan;
use App\Models\Billing\TagihanDetail;
use App\Models\Erm\Pemeriksaan;
use App\Models\Erm\Resep;
use App\Models\Erm\ResepItem;
use App\Models\Master\Dokter;
use App\Models\Master\KategoriObat;
use App\Models\Master\Obat;
use App\Models\Master\Pasien;
use App\Models\Master\Poli;
use App\Models\Master\Satuan;
use App\Models\Master\Supplier;
use App\Models\Registrasi\Kunjungan;
use App\Models\Sys\LogAktivitas;
use App\Models\Sys\Pengaturan;
use App\Models\User;
use App\Services\Apotek\PenjualanUmumService;
use App\Services\Apotek\ReturPasienService;
use App\Services\Apotek\StokService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    Pengaturan::updateOrCreate(
        ['kunci' => 'retur_pasien_diizinkan'],
        ['nilai' => '1'],
    );
});

function buatObatReturPasien(): Obat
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

function buatBatchReturPasien(Obat $obat, string $jumlah, ?string $kedaluwarsa = null): StokBatch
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
        'tanggal_kedaluwarsa' => $kedaluwarsa ?? today()->addYear()->toDateString(),
        'jumlah' => $jumlah,
        'harga_beli' => '10000',
    ]);

    return app(StokService::class)->tambahBatch($detail);
}

function buatResepReturPasien(Pasien $pasien, array $baris): Resep
{
    $poli = Poli::factory()->create();
    $dokter = Dokter::factory()->create(['poli_id' => $poli->id]);
    $kunjungan = Kunjungan::create([
        'no_kunjungan' => 'KJ-'.Str::upper(Str::random(8)),
        'pasien_id' => $pasien->id,
        'tanggal_kunjungan' => today(),
        'jenis_kunjungan' => 'poli',
        'status' => 'farmasi',
        'waktu_datang' => now(),
        'dibuat_oleh' => User::factory()->create()->id,
    ]);
    $pemeriksaan = Pemeriksaan::create([
        'kunjungan_id' => $kunjungan->id,
        'poli_id' => $poli->id,
        'dokter_id' => $dokter->id,
    ]);
    $resep = Resep::create([
        'pemeriksaan_id' => $pemeriksaan->id,
        'dokter_id' => $dokter->id,
        'no_resep' => 'R-'.Str::upper(Str::random(8)),
        'status' => 'diserahkan',
    ]);

    foreach ($baris as $item) {
        $resepItem = ResepItem::create([
            'resep_id' => $resep->id,
            'jenis' => 'reguler',
            'obat_id' => $item['obat']->id,
            'jumlah' => $item['jumlah'],
        ]);
        PengeluaranResep::create([
            'resep_item_id' => $resepItem->id,
            'obat_id' => $item['obat']->id,
            'stok_batch_id' => $item['batch']->id,
            'jumlah' => $item['jumlah'],
            'harga_jual_satuan' => $item['harga'],
        ]);
    }

    return $resep->fresh(['pemeriksaan.kunjungan']);
}

function buatPenjualanReturPasien(Pasien $pasien, User $user, Obat $obat, StokBatch $batch, string $jumlah): PenjualanUmum
{
    return app(PenjualanUmumService::class)->simpan([
        'pasien_id' => $pasien->id,
        'detail' => [['obat_id' => $obat->id, 'jumlah' => $jumlah]],
    ], $user);
}

function buatTagihanLunasReturPasien(Resep|PenjualanUmum $sumber): Tagihan
{
    if ($sumber instanceof PenjualanUmum) {
        $tagihan = Tagihan::where('penjualan_umum_id', $sumber->id)->firstOrFail();
        $tagihan->update(['status' => 'lunas']);

        return $tagihan;
    }

    return Tagihan::create([
        'no_tagihan' => 'TG-'.Str::upper(Str::random(8)),
        'kunjungan_id' => $sumber->pemeriksaan->kunjungan_id,
        'jenis' => 'farmasi',
        'subtotal' => '0',
        'diskon' => '0',
        'total' => '0',
        'status' => 'lunas',
    ]);
}

function buatTagihanResepReturPasien(Resep $resep, string $total): Tagihan
{
    $tagihan = Tagihan::create([
        'no_tagihan' => 'TG-'.Str::upper(Str::random(8)),
        'kunjungan_id' => $resep->pemeriksaan->kunjungan_id,
        'jenis' => 'farmasi',
        'subtotal' => $total,
        'diskon' => '0',
        'total' => $total,
        'status' => 'belum_bayar',
    ]);

    TagihanDetail::create([
        'tagihan_id' => $tagihan->id,
        'komponen' => 'obat',
        'referensi_tipe' => 'erm_resep_item',
        'referensi_id' => null,
        'deskripsi' => 'Obat',
        'jumlah' => '1',
        'harga_satuan' => $total,
        'subtotal' => $total,
    ]);

    return $tagihan;
}

function dataReturPasien(Pasien $pasien, string $tipe, int $id, array $detail, array $ganti = []): array
{
    return $ganti + [
        'pasien_id' => $pasien->id,
        'sumber_tipe' => $tipe,
        'sumber_id' => $id,
        'alasan' => 'Obat tidak cocok',
        'tanggal' => today()->toDateString(),
        'obat_utuh' => true,
        'detail' => $detail,
    ];
}

test('pengaturan nonaktif menolak pembuatan retur', function () {
    Pengaturan::updateOrCreate(['kunci' => 'retur_pasien_diizinkan'], ['nilai' => '0']);
    $user = User::factory()->create();
    $pasien = Pasien::factory()->create();
    $obat = buatObatReturPasien();
    $batch = buatBatchReturPasien($obat, '10');
    $resep = buatResepReturPasien($pasien, [['obat' => $obat, 'batch' => $batch, 'jumlah' => '10', 'harga' => '12000']]);

    expect(fn () => app(ReturPasienService::class)->simpan(dataReturPasien($pasien, 'resep', $resep->id, [
        ['stok_batch_id' => $batch->id, 'jumlah' => '2'],
    ]), $user))->toThrow(InvalidArgumentException::class, 'tidak diizinkan');

    expect(ReturPasien::count())->toBe(0);
});

test('simpan membuat draf penjualan tanpa menambah stok dan menghitung nilai kembali', function () {
    $user = User::factory()->create();
    $pasien = Pasien::factory()->create();
    $obat = buatObatReturPasien();
    $batch = buatBatchReturPasien($obat, '10');
    $penjualan = buatPenjualanReturPasien($pasien, $user, $obat, $batch, '4');

    $retur = app(ReturPasienService::class)->simpan(dataReturPasien($pasien, 'penjualan', $penjualan->id, [
        ['stok_batch_id' => $batch->id, 'jumlah' => '2'],
    ]), $user);

    expect($retur->disetujui_oleh)->toBeNull()
        ->and($retur->no_retur)->toMatch('/^RP-\d{8}-\d{4}$/')
        ->and($retur->pasien_id)->toBe($pasien->id)
        ->and($retur->penjualan_id)->toBe($penjualan->id)
        ->and($retur->resep_id)->toBeNull()
        ->and($retur->returPasienDetail()->count())->toBe(1)
        ->and((float) $retur->returPasienDetail()->firstOrFail()->nilai_kembali)->toBe(24000.0)
        ->and((float) $retur->total_pengembalian)->toBe(24000.0)
        ->and((float) $batch->fresh()->jumlah_sisa)->toBe(6.0)
        ->and(MutasiStok::where('jenis_mutasi', 'retur_pasien')->count())->toBe(0)
        ->and(LogAktivitas::where('aksi', 'tambah_retur_pasien')->where('data_id', $retur->id)->exists())->toBeTrue();
});

test('retur resep membaca batch dan harga dari pengeluaran resep', function () {
    $user = User::factory()->create();
    $pasien = Pasien::factory()->create();
    $obat = buatObatReturPasien();
    $batch = buatBatchReturPasien($obat, '10');
    $batch->update(['jumlah_sisa' => '0']);
    $resep = buatResepReturPasien($pasien, [['obat' => $obat, 'batch' => $batch, 'jumlah' => '10', 'harga' => '15000']]);

    $retur = app(ReturPasienService::class)->simpan(dataReturPasien($pasien, 'resep', $resep->id, [
        ['stok_batch_id' => $batch->id, 'jumlah' => '3'],
    ]), $user);

    expect($retur->resep_id)->toBe($resep->id)
        ->and($retur->penjualan_id)->toBeNull()
        ->and((float) $retur->total_pengembalian)->toBe(45000.0)
        ->and((float) $batch->fresh()->jumlah_sisa)->toBe(0.0);
});

test('jumlah melebihi sumber ditolak', function () {
    $user = User::factory()->create();
    $pasien = Pasien::factory()->create();
    $obat = buatObatReturPasien();
    $batch = buatBatchReturPasien($obat, '10');
    $penjualan = buatPenjualanReturPasien($pasien, $user, $obat, $batch, '2');

    expect(fn () => app(ReturPasienService::class)->simpan(dataReturPasien($pasien, 'penjualan', $penjualan->id, [
        ['stok_batch_id' => $batch->id, 'jumlah' => '3'],
    ]), $user))->toThrow(InvalidArgumentException::class, 'melebihi');

    expect(ReturPasien::count())->toBe(0);
});

test('pasien atau sumber yang tidak cocok ditolak', function () {
    $user = User::factory()->create();
    $pasien = Pasien::factory()->create();
    $lain = Pasien::factory()->create();
    $obat = buatObatReturPasien();
    $batch = buatBatchReturPasien($obat, '10');
    $penjualan = buatPenjualanReturPasien($lain, $user, $obat, $batch, '2');

    expect(fn () => app(ReturPasienService::class)->simpan(dataReturPasien($pasien, 'penjualan', $penjualan->id, [
        ['stok_batch_id' => $batch->id, 'jumlah' => '1'],
    ]), $user))->toThrow(InvalidArgumentException::class);

    expect(ReturPasien::count())->toBe(0);
});

test('tagihan lunas menolak pembuatan retur', function () {
    $user = User::factory()->create();
    $pasien = Pasien::factory()->create();
    $obat = buatObatReturPasien();
    $batch = buatBatchReturPasien($obat, '10');
    $penjualan = buatPenjualanReturPasien($pasien, $user, $obat, $batch, '4');
    buatTagihanLunasReturPasien($penjualan);

    expect(fn () => app(ReturPasienService::class)->simpan(dataReturPasien($pasien, 'penjualan', $penjualan->id, [
        ['stok_batch_id' => $batch->id, 'jumlah' => '2'],
    ]), $user))->toThrow(InvalidArgumentException::class, 'lunas');

    expect(ReturPasien::count())->toBe(0);
});

test('tagihan lunas pada resep menolak pembuatan retur', function () {
    $user = User::factory()->create();
    $pasien = Pasien::factory()->create();
    $obat = buatObatReturPasien();
    $batch = buatBatchReturPasien($obat, '10');
    $resep = buatResepReturPasien($pasien, [['obat' => $obat, 'batch' => $batch, 'jumlah' => '4', 'harga' => '12000']]);
    buatTagihanLunasReturPasien($resep);

    expect(fn () => app(ReturPasienService::class)->simpan(dataReturPasien($pasien, 'resep', $resep->id, [
        ['stok_batch_id' => $batch->id, 'jumlah' => '2'],
    ]), $user))->toThrow(InvalidArgumentException::class, 'lunas');

    expect(ReturPasien::count())->toBe(0);
});

test('batch dari sumber lain ditolak', function () {
    $user = User::factory()->create();
    $pasien = Pasien::factory()->create();
    $obatA = buatObatReturPasien();
    $obatB = buatObatReturPasien();
    $batchA = buatBatchReturPasien($obatA, '10');
    $batchB = buatBatchReturPasien($obatB, '10');
    $penjualanA = buatPenjualanReturPasien($pasien, $user, $obatA, $batchA, '2');
    buatPenjualanReturPasien($pasien, $user, $obatB, $batchB, '2');

    expect(fn () => app(ReturPasienService::class)->simpan(dataReturPasien($pasien, 'penjualan', $penjualanA->id, [
        ['stok_batch_id' => $batchB->id, 'jumlah' => '1'],
    ]), $user))->toThrow(InvalidArgumentException::class, 'sumber');

    expect(ReturPasien::count())->toBe(0);
});

test('batch yang sama dua kali ditolak', function () {
    $user = User::factory()->create();
    $pasien = Pasien::factory()->create();
    $obat = buatObatReturPasien();
    $batch = buatBatchReturPasien($obat, '10');
    $penjualan = buatPenjualanReturPasien($pasien, $user, $obat, $batch, '4');

    expect(fn () => app(ReturPasienService::class)->simpan(dataReturPasien($pasien, 'penjualan', $penjualan->id, [
        ['stok_batch_id' => $batch->id, 'jumlah' => '1'],
        ['stok_batch_id' => $batch->id, 'jumlah' => '2'],
    ]), $user))->toThrow(InvalidArgumentException::class, 'sama');

    expect(ReturPasien::count())->toBe(0);
});

test('obat yang belum dikonfirmasi utuh ditolak', function () {
    $user = User::factory()->create();
    $pasien = Pasien::factory()->create();
    $obat = buatObatReturPasien();
    $batch = buatBatchReturPasien($obat, '10');
    $penjualan = buatPenjualanReturPasien($pasien, $user, $obat, $batch, '4');

    expect(fn () => app(ReturPasienService::class)->simpan(dataReturPasien($pasien, 'penjualan', $penjualan->id, [
        ['stok_batch_id' => $batch->id, 'jumlah' => '2'],
    ], ['obat_utuh' => false]), $user))->toThrow(InvalidArgumentException::class);

    expect(ReturPasien::count())->toBe(0);
});

test('dua draf di hari yang sama mendapat nomor berurutan', function () {
    $user = User::factory()->create();
    $pasien = Pasien::factory()->create();
    $obat = buatObatReturPasien();
    $batch = buatBatchReturPasien($obat, '10');
    $penjualan = buatPenjualanReturPasien($pasien, $user, $obat, $batch, '4');

    $pertama = app(ReturPasienService::class)->simpan(dataReturPasien($pasien, 'penjualan', $penjualan->id, [
        ['stok_batch_id' => $batch->id, 'jumlah' => '1'],
    ]), $user);
    $kedua = app(ReturPasienService::class)->simpan(dataReturPasien($pasien, 'penjualan', $penjualan->id, [
        ['stok_batch_id' => $batch->id, 'jumlah' => '2'],
    ]), $user);

    expect($pertama->no_retur)->toMatch('/^RP-\d{8}-0001$/')
        ->and($kedua->no_retur)->toMatch('/^RP-\d{8}-0002$/');
});

test('setujui menambah stok ke batch asal dan mengisi penyetuju', function () {
    $user = User::factory()->create();
    $pasien = Pasien::factory()->create();
    $obat = buatObatReturPasien();
    $batch = buatBatchReturPasien($obat, '10');
    $penjualan = buatPenjualanReturPasien($pasien, $user, $obat, $batch, '4');
    $retur = app(ReturPasienService::class)->simpan(dataReturPasien($pasien, 'penjualan', $penjualan->id, [
        ['stok_batch_id' => $batch->id, 'jumlah' => '2'],
    ]), $user);

    $retur = app(ReturPasienService::class)->setujui($retur, $user);

    expect($retur->disetujui_oleh)->toBe($user->id)
        ->and((float) $batch->fresh()->jumlah_sisa)->toBe(8.0)
        ->and(MutasiStok::where('jenis_mutasi', 'retur_pasien')->count())->toBe(1)
        ->and(MutasiStok::where('jenis_mutasi', 'retur_pasien')->where('referensi_tipe', 'apt_retur_pasien')->where('referensi_id', $retur->id)->exists())->toBeTrue()
        ->and(LogAktivitas::where('aksi', 'setujui_retur_pasien')->where('data_id', $retur->id)->exists())->toBeTrue();
});

test('setujui menyesuaikan tagihan penjualan dengan baris pengurang', function () {
    $user = User::factory()->create();
    $pasien = Pasien::factory()->create();
    $obat = buatObatReturPasien();
    $batch = buatBatchReturPasien($obat, '10');
    $penjualan = buatPenjualanReturPasien($pasien, $user, $obat, $batch, '4');
    $tagihan = $penjualan->tagihan()->firstOrFail();
    $totalAwal = (string) $tagihan->total;

    $retur = app(ReturPasienService::class)->simpan(dataReturPasien($pasien, 'penjualan', $penjualan->id, [
        ['stok_batch_id' => $batch->id, 'jumlah' => '2'],
    ]), $user);

    app(ReturPasienService::class)->setujui($retur, $user);

    $detailRetur = $retur->returPasienDetail()->sole();
    $baris = $tagihan->fresh()->tagihanDetail()->where('referensi_tipe', 'apt_retur_pasien_detail')->sole();

    expect((string) $baris->subtotal)->toBe('-24000.00')
        ->and((string) $baris->harga_satuan)->toBe('-24000.00')
        ->and($baris->komponen)->toBe('obat')
        ->and($baris->referensi_id)->toBe($detailRetur->id)
        ->and((string) $tagihan->fresh()->subtotal)->toBe(bcsub($totalAwal, '24000', 2))
        ->and((string) $tagihan->fresh()->total)->toBe(bcsub($totalAwal, '24000', 2))
        ->and($tagihan->fresh()->status)->toBe('belum_bayar');
});

test('setujui menyesuaikan tagihan resep dengan baris pengurang', function () {
    $user = User::factory()->create();
    $pasien = Pasien::factory()->create();
    $obat = buatObatReturPasien();
    $batch = buatBatchReturPasien($obat, '10');
    $resep = buatResepReturPasien($pasien, [
        ['obat' => $obat, 'batch' => $batch, 'jumlah' => '4', 'harga' => '12000'],
    ]);
    $tagihan = buatTagihanResepReturPasien($resep, '48000');

    $retur = app(ReturPasienService::class)->simpan(dataReturPasien($pasien, 'resep', $resep->id, [
        ['stok_batch_id' => $batch->id, 'jumlah' => '2'],
    ]), $user);

    app(ReturPasienService::class)->setujui($retur, $user);

    $baris = $tagihan->fresh()->tagihanDetail()->where('referensi_tipe', 'apt_retur_pasien_detail')->sole();

    expect((string) $baris->subtotal)->toBe('-24000.00')
        ->and((string) $tagihan->fresh()->total)->toBe('24000.00');
});

test('sesuaikan tagihan retur idempoten', function () {
    $user = User::factory()->create();
    $pasien = Pasien::factory()->create();
    $obat = buatObatReturPasien();
    $batch = buatBatchReturPasien($obat, '10');
    $penjualan = buatPenjualanReturPasien($pasien, $user, $obat, $batch, '4');

    $retur = app(ReturPasienService::class)->simpan(dataReturPasien($pasien, 'penjualan', $penjualan->id, [
        ['stok_batch_id' => $batch->id, 'jumlah' => '2'],
    ]), $user);

    app(ReturPasienService::class)->setujui($retur, $user);

    $tagihan = $penjualan->tagihan()->firstOrFail();
    $baris = $tagihan->tagihanDetail()->where('referensi_tipe', 'apt_retur_pasien_detail')->sole();
    $totalAwal = (string) $tagihan->fresh()->total;

    app(ReturPasienService::class)->sesuaikanTagihan($retur);

    expect($tagihan->fresh()->tagihanDetail()->where('referensi_tipe', 'apt_retur_pasien_detail')->count())->toBe(1)
        ->and($tagihan->fresh()->tagihanDetail()->where('referensi_tipe', 'apt_retur_pasien_detail')->sole()->id)->toBe($baris->id)
        ->and((string) $tagihan->fresh()->total)->toBe($totalAwal);
});

test('retur ditolak bila total tagihan menjadi negatif setelah diskon', function () {
    $user = User::factory()->create();
    $pasien = Pasien::factory()->create();
    $obat = buatObatReturPasien();
    $batch = buatBatchReturPasien($obat, '10');
    $penjualan = buatPenjualanReturPasien($pasien, $user, $obat, $batch, '4');
    $tagihan = $penjualan->tagihan()->firstOrFail();
    $tagihan->update(['diskon' => '40000', 'total' => '8000']);

    $retur = app(ReturPasienService::class)->simpan(dataReturPasien($pasien, 'penjualan', $penjualan->id, [
        ['stok_batch_id' => $batch->id, 'jumlah' => '2'],
    ]), $user);

    expect(fn () => app(ReturPasienService::class)->setujui($retur, $user))
        ->toThrow(InvalidArgumentException::class, 'melebihi sisa tagihan');

    expect($retur->fresh()->disetujui_oleh)->toBeNull()
        ->and((float) $batch->fresh()->jumlah_sisa)->toBe(6.0)
        ->and(MutasiStok::where('jenis_mutasi', 'retur_pasien')->count())->toBe(0)
        ->and(TagihanDetail::where('referensi_tipe', 'apt_retur_pasien_detail')->count())->toBe(0)
        ->and((string) $tagihan->fresh()->subtotal)->toBe('48000.00')
        ->and((string) $tagihan->fresh()->total)->toBe('8000.00');
});

test('setujui menolak tagihan yang menjadi lunas setelah draf', function () {
    $user = User::factory()->create();
    $pasien = Pasien::factory()->create();
    $obat = buatObatReturPasien();
    $batch = buatBatchReturPasien($obat, '10');
    $penjualan = buatPenjualanReturPasien($pasien, $user, $obat, $batch, '4');
    $retur = app(ReturPasienService::class)->simpan(dataReturPasien($pasien, 'penjualan', $penjualan->id, [
        ['stok_batch_id' => $batch->id, 'jumlah' => '2'],
    ]), $user);
    buatTagihanLunasReturPasien($penjualan);

    expect(fn () => app(ReturPasienService::class)->setujui($retur, $user))
        ->toThrow(InvalidArgumentException::class, 'lunas');

    expect($retur->fresh()->disetujui_oleh)->toBeNull()
        ->and((float) $batch->fresh()->jumlah_sisa)->toBe(6.0)
        ->and(MutasiStok::where('jenis_mutasi', 'retur_pasien')->count())->toBe(0)
        ->and(TagihanDetail::where('referensi_tipe', 'apt_retur_pasien_detail')->count())->toBe(0);
});

test('setujui menolak tagihan yang dibatalkan', function () {
    $user = User::factory()->create();
    $pasien = Pasien::factory()->create();
    $obat = buatObatReturPasien();
    $batch = buatBatchReturPasien($obat, '10');
    $penjualan = buatPenjualanReturPasien($pasien, $user, $obat, $batch, '4');
    $retur = app(ReturPasienService::class)->simpan(dataReturPasien($pasien, 'penjualan', $penjualan->id, [
        ['stok_batch_id' => $batch->id, 'jumlah' => '2'],
    ]), $user);

    Tagihan::where('penjualan_umum_id', $penjualan->id)->update(['status' => 'batal']);

    expect(fn () => app(ReturPasienService::class)->setujui($retur, $user))
        ->toThrow(InvalidArgumentException::class, 'dibatalkan');

    expect($retur->fresh()->disetujui_oleh)->toBeNull()
        ->and((float) $batch->fresh()->jumlah_sisa)->toBe(6.0)
        ->and(MutasiStok::where('jenis_mutasi', 'retur_pasien')->count())->toBe(0);
});

test('stok kembali ke batch asal untuk sumber resep', function () {
    $user = User::factory()->create();
    $pasien = Pasien::factory()->create();
    $obat = buatObatReturPasien();
    $batch = buatBatchReturPasien($obat, '10');
    $batch->update(['jumlah_sisa' => '0']);
    $resep = buatResepReturPasien($pasien, [['obat' => $obat, 'batch' => $batch, 'jumlah' => '10', 'harga' => '15000']]);
    $retur = app(ReturPasienService::class)->simpan(dataReturPasien($pasien, 'resep', $resep->id, [
        ['stok_batch_id' => $batch->id, 'jumlah' => '3'],
    ]), $user);

    app(ReturPasienService::class)->setujui($retur, $user);

    expect((float) $batch->fresh()->jumlah_sisa)->toBe(3.0)
        ->and((float) MutasiStok::where('stok_batch_id', $batch->id)->where('jenis_mutasi', 'retur_pasien')->sole()->jumlah)->toBe(3.0);
});

test('setujui menolak bila jumlah retur melebihi sisa setelah retur lain disetujui', function () {
    $user = User::factory()->create();
    $pasien = Pasien::factory()->create();
    $obat = buatObatReturPasien();
    $batch = buatBatchReturPasien($obat, '10');
    $penjualan = buatPenjualanReturPasien($pasien, $user, $obat, $batch, '4');

    $pertama = app(ReturPasienService::class)->simpan(dataReturPasien($pasien, 'penjualan', $penjualan->id, [
        ['stok_batch_id' => $batch->id, 'jumlah' => '3'],
    ]), $user);
    $kedua = app(ReturPasienService::class)->simpan(dataReturPasien($pasien, 'penjualan', $penjualan->id, [
        ['stok_batch_id' => $batch->id, 'jumlah' => '2'],
    ]), $user);

    app(ReturPasienService::class)->setujui($pertama, $user);

    expect(fn () => app(ReturPasienService::class)->setujui($kedua, $user))
        ->toThrow(InvalidArgumentException::class, 'melebihi');

    expect($kedua->fresh()->disetujui_oleh)->toBeNull()
        ->and((float) $batch->fresh()->jumlah_sisa)->toBe(9.0)
        ->and(MutasiStok::where('jenis_mutasi', 'retur_pasien')->count())->toBe(1);
});

test('setujui kedua kali ditolak dan stok tidak bertambah dua kali', function () {
    $user = User::factory()->create();
    $pasien = Pasien::factory()->create();
    $obat = buatObatReturPasien();
    $batch = buatBatchReturPasien($obat, '10');
    $penjualan = buatPenjualanReturPasien($pasien, $user, $obat, $batch, '4');
    $retur = app(ReturPasienService::class)->simpan(dataReturPasien($pasien, 'penjualan', $penjualan->id, [
        ['stok_batch_id' => $batch->id, 'jumlah' => '2'],
    ]), $user);
    app(ReturPasienService::class)->setujui($retur, $user);

    expect(fn () => app(ReturPasienService::class)->setujui($retur, $user))
        ->toThrow(InvalidArgumentException::class);

    expect((float) $batch->fresh()->jumlah_sisa)->toBe(8.0)
        ->and(MutasiStok::where('jenis_mutasi', 'retur_pasien')->count())->toBe(1);
});

test('persetujuan gagal pada baris kedua tidak menambah stok baris pertama', function () {
    $user = User::factory()->create();
    $pasien = Pasien::factory()->create();
    $obatA = buatObatReturPasien();
    $obatB = buatObatReturPasien();
    $batchA = buatBatchReturPasien($obatA, '10');
    $batchB = buatBatchReturPasien($obatB, '10');
    $penjualan = app(PenjualanUmumService::class)->simpan([
        'pasien_id' => $pasien->id,
        'detail' => [
            ['obat_id' => $obatA->id, 'jumlah' => '2'],
            ['obat_id' => $obatB->id, 'jumlah' => '2'],
        ],
    ], $user);
    $retur = app(ReturPasienService::class)->simpan(dataReturPasien($pasien, 'penjualan', $penjualan->id, [
        ['stok_batch_id' => $batchA->id, 'jumlah' => '1'],
        ['stok_batch_id' => $batchB->id, 'jumlah' => '2'],
    ]), $user);

    $pesaing = app(ReturPasienService::class)->simpan(dataReturPasien($pasien, 'penjualan', $penjualan->id, [
        ['stok_batch_id' => $batchB->id, 'jumlah' => '2'],
    ]), $user);
    app(ReturPasienService::class)->setujui($pesaing, $user);

    expect(fn () => app(ReturPasienService::class)->setujui($retur, $user))
        ->toThrow(InvalidArgumentException::class, 'melebihi');

    expect($retur->fresh()->disetujui_oleh)->toBeNull()
        ->and((float) $batchA->fresh()->jumlah_sisa)->toBe(8.0)
        ->and((float) $batchB->fresh()->jumlah_sisa)->toBe(10.0)
        ->and(MutasiStok::where('jenis_mutasi', 'retur_pasien')->where('referensi_id', $retur->id)->count())->toBe(0);
});

test('event ReturPasienDisetujui terpancar setelah commit', function () {
    Event::fake([ReturPasienDisetujui::class]);
    $user = User::factory()->create();
    $pasien = Pasien::factory()->create();
    $obat = buatObatReturPasien();
    $batch = buatBatchReturPasien($obat, '10');
    $penjualan = buatPenjualanReturPasien($pasien, $user, $obat, $batch, '4');
    $retur = app(ReturPasienService::class)->simpan(dataReturPasien($pasien, 'penjualan', $penjualan->id, [
        ['stok_batch_id' => $batch->id, 'jumlah' => '2'],
    ]), $user);

    app(ReturPasienService::class)->setujui($retur, $user);

    Event::assertDispatched(ReturPasienDisetujui::class, fn ($event) => $event->retur->id === $retur->id);
});

test('setujui menolak bila pengaturan dinonaktifkan setelah draf', function () {
    $user = User::factory()->create();
    $pasien = Pasien::factory()->create();
    $obat = buatObatReturPasien();
    $batch = buatBatchReturPasien($obat, '10');
    $penjualan = buatPenjualanReturPasien($pasien, $user, $obat, $batch, '4');
    $retur = app(ReturPasienService::class)->simpan(dataReturPasien($pasien, 'penjualan', $penjualan->id, [
        ['stok_batch_id' => $batch->id, 'jumlah' => '2'],
    ]), $user);

    Pengaturan::where('kunci', 'retur_pasien_diizinkan')->update(['nilai' => '0']);

    expect(fn () => app(ReturPasienService::class)->setujui($retur, $user))
        ->toThrow(InvalidArgumentException::class, 'tidak diizinkan');

    expect($retur->fresh()->disetujui_oleh)->toBeNull()
        ->and((float) $batch->fresh()->jumlah_sisa)->toBe(6.0)
        ->and(MutasiStok::where('jenis_mutasi', 'retur_pasien')->count())->toBe(0);
});
