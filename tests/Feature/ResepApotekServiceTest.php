<?php

use App\Models\Apotek\Penerimaan;
use App\Models\Apotek\PenerimaanDetail;
use App\Models\Apotek\StokBatch;
use App\Models\Erm\Pemeriksaan;
use App\Models\Erm\Resep;
use App\Models\Master\Dokter;
use App\Models\Master\KategoriObat;
use App\Models\Master\Obat;
use App\Models\Master\Pasien;
use App\Models\Master\Poli;
use App\Models\Master\Satuan;
use App\Models\Master\Supplier;
use App\Models\User;
use App\Services\Apotek\Exceptions\StokTidakCukupException;
use App\Services\Apotek\ResepApotekService;
use App\Services\Apotek\StokService;
use App\Services\Erm\PemeriksaanService;
use App\Services\Erm\ResepService;
use App\Services\Registrasi\AntreanService;
use App\Services\Registrasi\KunjunganService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
});

function setupResepApotekService(): array
{
    $poli = Poli::factory()->create(['kode' => 'INT', 'nama' => 'Poli Penyakit Dalam', 'aktif' => true]);
    $pasien = Pasien::factory()->create();
    $dokter = Dokter::factory()->create(['poli_id' => $poli->id]);
    $user = User::factory()->create();
    $kunjungan = app(KunjunganService::class)->buatKunjunganPoli($pasien, $poli, $dokter, $user);
    $antrean = app(AntreanService::class)->ambilNomor($poli, $kunjungan);
    app(KunjunganService::class)->simpanTtv($kunjungan, [
        'tekanan_darah_sistolik' => 120,
        'tekanan_darah_diastolik' => 80,
        'nadi' => 80,
        'frekuensi_napas' => 18,
        'suhu' => 36.5,
        'berat_badan' => 60.5,
        'tinggi_badan' => 170,
        'saturasi_oksigen' => 98,
        'gula_darah' => 110,
        'skala_nyeri' => 3,
    ], $user);
    $kunjungan->refresh();
    $antrean->refresh();
    app(AntreanService::class)->panggil($antrean);
    $antrean->refresh();
    $pemeriksaan = app(PemeriksaanService::class)->mulai($antrean, $dokter, $user);

    return [$pemeriksaan, $user];
}

function buatObatApotek(?string $margin = '20.00'): Obat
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

function buatBatchApotek(Obat $obat, string $jumlah, string $hna, ?string $ppn = null, ?string $kedaluwarsa = null): StokBatch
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

function buatResepReguler(Pemeriksaan $pemeriksaan, User $oleh, array $items): Resep
{
    $resep = app(ResepService::class)->buatResep($pemeriksaan, $oleh);

    foreach ($items as $item) {
        app(ResepService::class)->tambahItem($resep, $item + ['jenis' => 'reguler'], $oleh);
    }

    return $resep->fresh(['resepItem.obat']);
}

test('stokPerItem hanya menjumlahkan batch belum kedaluwarsa', function () {
    [$pemeriksaan, $user] = setupResepApotekService();
    $obat = buatObatApotek();
    buatBatchApotek($obat, '5', '10000', null, today()->subDay()->toDateString());
    buatBatchApotek($obat, '7', '10000', null, today()->addMonth()->toDateString());

    $resep = buatResepReguler($pemeriksaan, $user, [
        ['obat_id' => $obat->id, 'jumlah' => 1],
    ]);

    $stok = app(ResepApotekService::class)->stokPerItem($resep);

    expect($stok[$obat->id])->toBe('7.00');
});

test('validasi mengubah status dan mencatat apoteker', function () {
    [$pemeriksaan, $user] = setupResepApotekService();
    $obat = buatObatApotek();
    buatBatchApotek($obat, '10', '10000');
    $resep = buatResepReguler($pemeriksaan, $user, [
        ['obat_id' => $obat->id, 'jumlah' => 10],
    ]);

    $hasil = app(ResepApotekService::class)->validasi($resep, $user);

    expect($hasil->status)->toBe('divalidasi')
        ->and($hasil->apoteker_id)->toBe($user->id)
        ->and($hasil->divalidasi_pada)->not->toBeNull()
        ->and(StokBatch::first()->jumlah_sisa)->toBe('10.00');
});

test('validasi menolak stok kurang tanpa mengubah status', function () {
    [$pemeriksaan, $user] = setupResepApotekService();
    $obat = buatObatApotek();
    buatBatchApotek($obat, '5', '10000');
    $resep = buatResepReguler($pemeriksaan, $user, [
        ['obat_id' => $obat->id, 'jumlah' => 10],
    ]);

    expect(fn () => app(ResepApotekService::class)->validasi($resep, $user))
        ->toThrow(StokTidakCukupException::class);

    expect($resep->fresh()->status)->toBe('diterbitkan');
});

test('validasi menolak resep racikan dan resep tanpa item', function () {
    [$pemeriksaan, $user] = setupResepApotekService();
    $obat = buatObatApotek();
    buatBatchApotek($obat, '10', '10000');

    $kosong = buatResepReguler($pemeriksaan, $user, []);
    expect(fn () => app(ResepApotekService::class)->validasi($kosong, $user))
        ->toThrow(InvalidArgumentException::class, 'Resep tidak memiliki item.');

    $racikan = app(ResepService::class)->buatResep($pemeriksaan, $user);
    app(ResepService::class)->tambahItem($racikan, [
        'jenis' => 'racikan',
        'nama_racikan' => 'Puyer',
        'jumlah' => 1,
        'bahan' => [['obat_id' => $obat->id, 'jumlah_bahan' => 1, 'satuan_id' => $obat->satuan_id]],
    ], $user);

    expect(fn () => app(ResepApotekService::class)->validasi($racikan, $user))
        ->toThrow(InvalidArgumentException::class);
});

test('validasi menolak status selain diterbitkan', function () {
    [$pemeriksaan, $user] = setupResepApotekService();
    $obat = buatObatApotek();
    buatBatchApotek($obat, '10', '10000');
    $resep = buatResepReguler($pemeriksaan, $user, [
        ['obat_id' => $obat->id, 'jumlah' => 1],
    ]);
    $resep->update(['status' => 'divalidasi']);

    expect(fn () => app(ResepApotekService::class)->validasi($resep, $user))
        ->toThrow(InvalidArgumentException::class);
});
