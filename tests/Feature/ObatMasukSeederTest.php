<?php

use App\Models\Apotek\MutasiStok;
use App\Models\Apotek\Penerimaan;
use App\Models\Apotek\StokBatch;
use App\Models\Master\Obat;
use App\Models\Master\Satuan;
use Database\Seeders\ObatMasukContohSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function buatObatKatalogSeeder(string $kode, string $nama, ?string $margin = '20.00', bool $aktif = true): Obat
{
    $satuan = Satuan::firstOrCreate(['nama' => 'Tablet']);

    return Obat::create([
        'kode' => $kode,
        'nama' => $nama,
        'satuan_id' => $satuan->id,
        'golongan' => 'bebas',
        'margin_persen' => $margin,
        'stok_minimum' => 0,
        'aktif' => $aktif,
    ]);
}

test('seeder membuat penerimaan dari obat katalog yang ada', function () {
    buatObatKatalogSeeder('11111111', 'Obat Satu Seeder');
    buatObatKatalogSeeder('22222222', 'Obat Dua Seeder', null);
    buatObatKatalogSeeder('33333333', 'Obat Tiga Seeder');
    buatObatKatalogSeeder('44444444', 'Obat Nonaktif Seeder', '20.00', false);

    $this->seed(ObatMasukContohSeeder::class);

    $penerimaan = Penerimaan::where('no_faktur', 'SEEDER-OBAT-MASUK')->firstOrFail();

    expect($penerimaan->penerimaanDetail)->toHaveCount(3)
        ->and(StokBatch::whereIn('obat_id', Obat::where('aktif', true)->pluck('id'))->where('jumlah_sisa', '>', 0)->count())->toBe(3)
        ->and(Obat::where('kode', '22222222')->first()->margin_persen)->toBe('20.00')
        ->and(MutasiStok::where('jenis_mutasi', 'penerimaan')->count())->toBe(3);
});

test('seeder idempoten bila dijalankan ulang', function () {
    buatObatKatalogSeeder('11111111', 'Obat Satu Seeder');

    $this->seed(ObatMasukContohSeeder::class);
    $this->seed(ObatMasukContohSeeder::class);

    expect(Penerimaan::where('no_faktur', 'SEEDER-OBAT-MASUK')->count())->toBe(1)
        ->and(Penerimaan::first()->penerimaanDetail)->toHaveCount(1);
});

test('seeder membuat obat contoh bila katalog kosong', function () {
    $this->seed(ObatMasukContohSeeder::class);

    expect(Obat::where('kode', 'like', 'SEED-%')->count())->toBeGreaterThanOrEqual(5)
        ->and(Penerimaan::where('no_faktur', 'SEEDER-OBAT-MASUK')->firstOrFail()->penerimaanDetail)
        ->toHaveCount(Obat::where('kode', 'like', 'SEED-%')->count());
});
