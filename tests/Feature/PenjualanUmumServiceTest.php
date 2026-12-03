<?php

use App\Models\Apotek\MutasiStok;
use App\Models\Apotek\Penerimaan;
use App\Models\Apotek\PenerimaanDetail;
use App\Models\Apotek\PenjualanUmum;
use App\Models\Apotek\PenjualanUmumDetail;
use App\Models\Apotek\StokBatch;
use App\Models\Billing\Tagihan;
use App\Models\Master\KategoriObat;
use App\Models\Master\Obat;
use App\Models\Master\Pasien;
use App\Models\Master\Satuan;
use App\Models\Master\Supplier;
use App\Models\Registrasi\Kunjungan;
use App\Models\User;
use App\Services\Apotek\Exceptions\StokTidakCukupException;
use App\Services\Apotek\PenjualanUmumService;
use App\Services\Apotek\StokService;
use App\Services\Billing\TagihanService;
use App\Services\Erm\Exceptions\DataTerkunciException;
use App\Services\Registrasi\StatusKunjunganService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function buatObatJual(?string $margin = '20.00'): Obat
{
    $kategori = KategoriObat::firstOrCreate(['nama' => 'Umum']);
    $satuan = Satuan::firstOrCreate(['nama' => 'tablet']);

    return Obat::create([
        'kode' => 'OBT-'.Str::upper(Str::random(6)),
        'nama' => 'Paracetamol',
        'kategori_obat_id' => $kategori->id,
        'satuan_id' => $satuan->id,
        'golongan' => 'bebas',
        'margin_persen' => $margin,
        'aktif' => true,
    ]);
}

function buatBatchJual(Obat $obat, string $jumlah, string $hna, ?string $ppn = null, ?string $kedaluwarsa = null): StokBatch
{
    $supplier = Supplier::firstOrCreate(['nama' => 'Supplier Uji']);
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
        'tanggal_kedaluwarsa' => $kedaluwarsa ?? today()->addYear()->toDateString(),
        'jumlah' => $jumlah,
        'harga_beli' => $hna,
    ]);

    return app(StokService::class)->tambahBatch($detail);
}

test('penjualan memotong stok FEFO dan mencatat batch per baris', function () {
    $user = User::factory()->create();
    $obat = buatObatJual();
    $dekat = buatBatchJual($obat, '3', '10000', null, today()->addMonth()->toDateString());
    $jauh = buatBatchJual($obat, '10', '10000', null, today()->addYear()->toDateString());

    $penjualan = app(PenjualanUmumService::class)->simpan([
        'nama_pembeli' => 'Budi',
        'detail' => [['obat_id' => $obat->id, 'jumlah' => '5']],
    ], $user);

    $detail = $penjualan->penjualanUmumDetail()->orderBy('id')->get();

    expect((float) $dekat->fresh()->jumlah_sisa)->toBe(0.0)
        ->and((float) $jauh->fresh()->jumlah_sisa)->toBe(8.0)
        ->and($detail)->toHaveCount(2)
        ->and($detail[0]->stok_batch_id)->toBe($dekat->id)
        ->and((float) $detail[0]->jumlah)->toBe(3.0)
        ->and($detail[1]->stok_batch_id)->toBe($jauh->id)
        ->and((float) $detail[1]->jumlah)->toBe(2.0)
        ->and(MutasiStok::where('jenis_mutasi', 'penjualan_umum')->count())->toBe(2)
        ->and(MutasiStok::where('referensi_tipe', 'apt_penjualan_umum')->where('referensi_id', $penjualan->id)->count())->toBe(2);
});

test('harga memakai HNA + PPN + margin dan total dihitung server-side', function () {
    $user = User::factory()->create();
    $obat = buatObatJual('20.00');
    buatBatchJual($obat, '10', '10000', '10');

    $penjualan = app(PenjualanUmumService::class)->simpan([
        'nama_pembeli' => 'Budi',
        'detail' => [['obat_id' => $obat->id, 'jumlah' => '2']],
    ], $user);

    $detail = $penjualan->penjualanUmumDetail()->firstOrFail();

    expect((float) $detail->harga_satuan)->toBe(13200.0)
        ->and((float) $detail->subtotal)->toBe(26400.0)
        ->and((float) $penjualan->total)->toBe(26400.0)
        ->and($penjualan->status)->toBe('menunggu_bayar');
});

test('lintas batch beda harga memakai subtotal per baris, bukan rata-rata', function () {
    $user = User::factory()->create();
    $obat = buatObatJual('20.00');
    buatBatchJual($obat, '3', '10000', null, today()->addMonth()->toDateString());
    buatBatchJual($obat, '5', '11111.11', null, today()->addMonths(2)->toDateString());

    $penjualan = app(PenjualanUmumService::class)->simpan([
        'nama_pembeli' => 'Budi',
        'detail' => [['obat_id' => $obat->id, 'jumlah' => '8']],
    ], $user);

    $detail = $penjualan->penjualanUmumDetail()->orderBy('id')->get();

    expect((float) $detail[0]->harga_satuan)->toBe(12000.0)
        ->and((float) $detail[0]->subtotal)->toBe(36000.0)
        ->and((float) $detail[1]->harga_satuan)->toBe(13333.33)
        ->and((float) $detail[1]->subtotal)->toBe(66666.65)
        ->and((float) $penjualan->total)->toBe(102666.65)
        ->and((float) $penjualan->total)->toBe((float) $detail->sum(fn ($baris) => (float) $baris->subtotal));
});

test('stok kurang pada baris kedua membatalkan seluruh penjualan', function () {
    $user = User::factory()->create();
    $obatA = buatObatJual();
    $obatB = buatObatJual();
    $batchA = buatBatchJual($obatA, '10', '10000');
    buatBatchJual($obatB, '1', '10000');
    $pasien = Pasien::factory()->create();

    expect(fn () => app(PenjualanUmumService::class)->simpan([
        'pasien_id' => $pasien->id,
        'detail' => [
            ['obat_id' => $obatA->id, 'jumlah' => '2'],
            ['obat_id' => $obatB->id, 'jumlah' => '99'],
        ],
    ], $user))->toThrow(StokTidakCukupException::class);

    expect(PenjualanUmum::count())->toBe(0)
        ->and(PenjualanUmumDetail::count())->toBe(0)
        ->and(MutasiStok::where('jenis_mutasi', 'penjualan_umum')->count())->toBe(0)
        ->and(Kunjungan::count())->toBe(0)
        ->and((float) $batchA->fresh()->jumlah_sisa)->toBe(10.0);
});

test('margin kosong pada baris kedua membatalkan seluruh penjualan', function () {
    $user = User::factory()->create();
    $obatValid = buatObatJual();
    $obatKosong = buatObatJual(null);
    $batchValid = buatBatchJual($obatValid, '10', '10000');
    $batchKosong = buatBatchJual($obatKosong, '10', '10000');
    $pasien = Pasien::factory()->create();

    expect(fn () => app(PenjualanUmumService::class)->simpan([
        'pasien_id' => $pasien->id,
        'detail' => [
            ['obat_id' => $obatValid->id, 'jumlah' => '2'],
            ['obat_id' => $obatKosong->id, 'jumlah' => '1'],
        ],
    ], $user))->toThrow(InvalidArgumentException::class, 'Margin obat');

    expect(PenjualanUmum::count())->toBe(0)
        ->and(PenjualanUmumDetail::count())->toBe(0)
        ->and(MutasiStok::where('jenis_mutasi', 'penjualan_umum')->count())->toBe(0)
        ->and(Kunjungan::count())->toBe(0)
        ->and((float) $batchValid->fresh()->jumlah_sisa)->toBe(10.0)
        ->and((float) $batchKosong->fresh()->jumlah_sisa)->toBe(10.0);
});

test('batch kedaluwarsa tidak dijual', function () {
    $user = User::factory()->create();
    $obat = buatObatJual();
    buatBatchJual($obat, '100', '10000', null, today()->subDay()->toDateString());
    buatBatchJual($obat, '1', '10000');

    expect(fn () => app(PenjualanUmumService::class)->simpan([
        'nama_pembeli' => 'Budi',
        'detail' => [['obat_id' => $obat->id, 'jumlah' => '2']],
    ], $user))->toThrow(StokTidakCukupException::class);
});

test('pasien dipilih membuat kunjungan apotek_umum berstatus farmasi', function () {
    $user = User::factory()->create();
    $pasien = Pasien::factory()->create();
    $obat = buatObatJual();
    buatBatchJual($obat, '10', '10000');

    $penjualan = app(PenjualanUmumService::class)->simpan([
        'pasien_id' => $pasien->id,
        'detail' => [['obat_id' => $obat->id, 'jumlah' => '1']],
    ], $user);

    $kunjungan = $penjualan->kunjungan;

    expect($kunjungan)->not->toBeNull()
        ->and($kunjungan->jenis_kunjungan)->toBe('apotek_umum')
        ->and($kunjungan->status)->toBe('farmasi')
        ->and($penjualan->pasien_id)->toBe($pasien->id);
});

test('tanpa pasien memakai nama pembeli dan nomor berurutan', function () {
    $user = User::factory()->create();
    $obat = buatObatJual();
    buatBatchJual($obat, '10', '10000');

    $pertama = app(PenjualanUmumService::class)->simpan([
        'nama_pembeli' => 'Budi',
        'detail' => [['obat_id' => $obat->id, 'jumlah' => '1']],
    ], $user);
    $kedua = app(PenjualanUmumService::class)->simpan([
        'nama_pembeli' => 'Siti',
        'detail' => [['obat_id' => $obat->id, 'jumlah' => '1']],
    ], $user);

    expect($pertama->kunjungan_id)->toBeNull()
        ->and($pertama->pasien_id)->toBeNull()
        ->and($pertama->nama_pembeli)->toBe('Budi')
        ->and($pertama->no_penjualan)->toMatch('/^PJ-\d{8}-0001$/')
        ->and($kedua->no_penjualan)->toMatch('/^PJ-\d{8}-0002$/')
        ->and(Tagihan::where('penjualan_umum_id', $pertama->id)->exists())->toBeTrue();
});

test('penjualan membuat tagihan farmasi hanya dengan komponen obat', function () {
    $user = User::factory()->create();
    $obat = buatObatJual('20.00');
    buatBatchJual($obat, '10', '10000', '10');

    $penjualan = app(PenjualanUmumService::class)->simpan([
        'nama_pembeli' => 'Budi',
        'detail' => [['obat_id' => $obat->id, 'jumlah' => '2']],
    ], $user);

    $tagihan = Tagihan::sole();
    $baris = $penjualan->penjualanUmumDetail()->sole();
    $detail = $tagihan->tagihanDetail()->sole();

    expect($tagihan->penjualan_umum_id)->toBe($penjualan->id)
        ->and($tagihan->kunjungan_id)->toBeNull()
        ->and($tagihan->jenis)->toBe('farmasi')
        ->and($tagihan->tagihanDetail()->where('komponen', '!=', 'obat')->count())->toBe(0)
        ->and((string) $tagihan->subtotal)->toBe((string) $penjualan->total)
        ->and((string) $tagihan->total)->toBe((string) $penjualan->total)
        ->and($detail->komponen)->toBe('obat')
        ->and($detail->referensi_tipe)->toBe('apt_penjualan_umum_detail')
        ->and($detail->referensi_id)->toBe($baris->id)
        ->and((string) $detail->jumlah)->toBe('1.00')
        ->and((string) $detail->harga_satuan)->toBe((string) $baris->subtotal)
        ->and((string) $detail->subtotal)->toBe((string) $baris->subtotal)
        ->and((float) $penjualan->total)->toBe(26400.0)
        ->and((float) $penjualan->total)->toBe((float) $penjualan->penjualanUmumDetail()->sum('subtotal'));
});

test('satu baris obat per batch penjualan', function () {
    $user = User::factory()->create();
    $obat = buatObatJual();
    buatBatchJual($obat, '3', '10000', null, today()->addMonth()->toDateString());
    buatBatchJual($obat, '10', '10000', null, today()->addYear()->toDateString());

    $penjualan = app(PenjualanUmumService::class)->simpan([
        'nama_pembeli' => 'Budi',
        'detail' => [['obat_id' => $obat->id, 'jumlah' => '5']],
    ], $user);

    $tagihan = Tagihan::sole();
    $idJual = $penjualan->penjualanUmumDetail()->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
    $idReferensi = $tagihan->tagihanDetail()->orderBy('id')->pluck('referensi_id')->map(fn ($id) => (int) $id)->all();

    expect($penjualan->penjualanUmumDetail()->count())->toBe(2)
        ->and($tagihan->tagihanDetail()->count())->toBe(2)
        ->and($idReferensi)->toBe($idJual)
        ->and((string) $tagihan->total)->toBe((string) $penjualan->total);
});

test('gagal membuat tagihan membatalkan seluruh penjualan', function () {
    $user = User::factory()->create();
    $obat = buatObatJual();
    $batch = buatBatchJual($obat, '10', '10000');

    $this->mock(TagihanService::class, function ($mock) {
        $mock->shouldReceive('susunFarmasi')->once()->andThrow(new RuntimeException('gagal tagihan'));
    });

    expect(fn () => app(PenjualanUmumService::class)->simpan([
        'nama_pembeli' => 'Budi',
        'detail' => [['obat_id' => $obat->id, 'jumlah' => '2']],
    ], $user))->toThrow(RuntimeException::class, 'gagal tagihan');

    expect(PenjualanUmum::count())->toBe(0)
        ->and(PenjualanUmumDetail::count())->toBe(0)
        ->and(Tagihan::count())->toBe(0)
        ->and(MutasiStok::where('jenis_mutasi', 'penjualan_umum')->count())->toBe(0)
        ->and((float) $batch->fresh()->jumlah_sisa)->toBe(10.0);
});

test('susunFarmasi penjualan umum idempoten', function () {
    $user = User::factory()->create();
    $obat = buatObatJual();
    buatBatchJual($obat, '10', '10000');

    $penjualan = app(PenjualanUmumService::class)->simpan([
        'nama_pembeli' => 'Budi',
        'detail' => [['obat_id' => $obat->id, 'jumlah' => '2']],
    ], $user);

    $tagihan = Tagihan::sole();
    $idAwal = $tagihan->tagihanDetail()->pluck('id')->sort()->values()->all();

    app(TagihanService::class)->susunFarmasi($penjualan);

    expect(Tagihan::count())->toBe(1)
        ->and($tagihan->fresh()->tagihanDetail()->count())->toBe(1)
        ->and($tagihan->fresh()->tagihanDetail()->pluck('id')->sort()->values()->all())->toBe($idAwal)
        ->and((string) $tagihan->fresh()->total)->toBe((string) $penjualan->total);
});

test('tagihan penjualan umum yang lunas tidak bisa disusun ulang', function () {
    $user = User::factory()->create();
    $obat = buatObatJual();
    buatBatchJual($obat, '10', '10000');

    $penjualan = app(PenjualanUmumService::class)->simpan([
        'nama_pembeli' => 'Budi',
        'detail' => [['obat_id' => $obat->id, 'jumlah' => '2']],
    ], $user);

    Tagihan::sole()->update(['status' => 'lunas']);

    expect(fn () => app(TagihanService::class)->susunFarmasi($penjualan))
        ->toThrow(DataTerkunciException::class);
});

test('obat sama di dua baris input dijumlahkan tanpa menggandakan harga', function () {
    $user = User::factory()->create();
    $obat = buatObatJual();
    $batch = buatBatchJual($obat, '10', '10000');

    $penjualan = app(PenjualanUmumService::class)->simpan([
        'nama_pembeli' => 'Budi',
        'detail' => [
            ['obat_id' => $obat->id, 'jumlah' => '1'],
            ['obat_id' => $obat->id, 'jumlah' => '2'],
        ],
    ], $user);

    expect((float) $batch->fresh()->jumlah_sisa)->toBe(7.0)
        ->and($penjualan->penjualanUmumDetail()->count())->toBe(2)
        ->and((float) $penjualan->total)->toBe(36000.0);
});

test('perubahan margin tidak mengubah snapshot penjualan lama', function () {
    $user = User::factory()->create();
    $obat = buatObatJual('20.00');
    buatBatchJual($obat, '10', '10000');

    $penjualan = app(PenjualanUmumService::class)->simpan([
        'nama_pembeli' => 'Budi',
        'detail' => [['obat_id' => $obat->id, 'jumlah' => '1']],
    ], $user);

    $obat->update(['margin_persen' => '50.00']);

    expect((float) $penjualan->penjualanUmumDetail()->firstOrFail()->harga_satuan)->toBe(12000.0)
        ->and((float) $penjualan->fresh()->total)->toBe(12000.0);
});

test('pembatalan penjualan pasien menautkan tagihan ke kunjungan dan menyelesaikannya', function () {
    $user = User::factory()->create();
    $pasien = Pasien::factory()->create();
    $obat = buatObatJual();
    buatBatchJual($obat, '10', '10000');

    $penjualan = app(PenjualanUmumService::class)->simpan([
        'pasien_id' => $pasien->id,
        'detail' => [['obat_id' => $obat->id, 'jumlah' => '1']],
    ], $user);

    $kunjungan = $penjualan->kunjungan;
    $tagihan = Tagihan::where('penjualan_umum_id', $penjualan->id)->firstOrFail();

    expect($kunjungan->status)->toBe('farmasi')
        ->and($tagihan->kunjungan_id)->toBe($kunjungan->id);

    app(TagihanService::class)->batalkan($tagihan, $user, 'Pembeli tidak kembali');
    app(StatusKunjunganService::class)->sinkron($kunjungan, $user);

    expect($penjualan->fresh()->status)->toBe('batal')
        ->and($kunjungan->fresh()->status)->toBe('selesai');
});
