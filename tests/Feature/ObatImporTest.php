<?php

use App\Models\Master\KategoriObat;
use App\Models\Master\Obat;
use App\Models\Master\Satuan;
use App\Models\User;
use App\Services\Master\ObatImporService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;

uses(RefreshDatabase::class);

function berkasCsvObat(string $isi): UploadedFile
{
    return UploadedFile::fake()->createWithContent('obat.csv', $isi);
}

function headerCsvObat(): string
{
    return 'ID Brg,Nama (Unit),Qty Sekarang,Satuan,"Faktur (-PPN, -Disc)",Exp Date,Stock Limit,Total (Rp),Kategori,Principal';
}

test('impor membuat obat aktif dengan satuan dan kategori baru', function () {
    $berkas = berkasCsvObat(headerCsvObat()."\n"
        .'17459000,ACARBOSE 50,1655000,Tablet,1197000,3/1/2028,0,1.98E+07,Obat (Medis),-'."\n"
        .'16741001,OBAT RACE,100,Capsul,5000,1/1/2027,1000,500000,Alat Kesehatan (Alkes),-');

    $ringkasan = app(ObatImporService::class)->impor($berkas, User::factory()->create());

    expect($ringkasan['ditambah'])->toBe(2)
        ->and($ringkasan['dilewati'])->toBe(0);

    $acarbose = Obat::where('kode', '17459000')->firstOrFail();

    expect($acarbose->nama)->toBe('ACARBOSE 50')
        ->and($acarbose->satuan->nama)->toBe('Tablet')
        ->and($acarbose->kategoriObat->nama)->toBe('Obat (Medis)')
        ->and($acarbose->stok_minimum)->toBe('0.000')
        ->and($acarbose->golongan)->toBe('bebas')
        ->and($acarbose->margin_persen)->toBeNull()
        ->and($acarbose->aktif)->toBeTrue();

    $race = Obat::where('kode', '16741001')->firstOrFail();

    expect($race->satuan->nama)->toBe('Kapsul')
        ->and($race->kategoriObat->nama)->toBe('Alat Kesehatan (Alkes)')
        ->and($race->stok_minimum)->toBe('1000.000');

    expect(Satuan::whereRaw('LOWER(nama) = ?', ['kapsul'])->count())->toBe(1);
});

test('impor melewati kode dan nama yang sudah ada serta baris tidak valid', function () {
    $satuan = Satuan::create(['nama' => 'Tablet']);
    Obat::create([
        'kode' => '99999999',
        'nama' => 'SUDAH ADA',
        'satuan_id' => $satuan->id,
        'golongan' => 'bebas',
        'aktif' => true,
    ]);

    $berkas = berkasCsvObat(headerCsvObat()."\n"
        .'11111111,OBAT SATU,10,Tablet,1000,1/1/2027,0,10000,Obat (Medis),-'."\n"
        .'11111111,OBAT DUPLIKAT FILE,10,Tablet,1000,1/1/2027,0,10000,Obat (Medis),-'."\n"
        .'99999999,OBAT KODE LAMA,10,Tablet,1000,1/1/2027,0,10000,Obat (Medis),-'."\n"
        .'22222222,sudah ada,10,Tablet,1000,1/1/2027,0,10000,Obat (Medis),-'."\n"
        .'33333333,,10,Tablet,1000,1/1/2027,0,10000,Obat (Medis),-'."\n"
        .'44444444,OBAT LIMIT SALAH,10,Tablet,1000,1/1/2027,abc,10000,Obat (Medis),-');

    $ringkasan = app(ObatImporService::class)->impor($berkas, User::factory()->create());

    expect($ringkasan['ditambah'])->toBe(1)
        ->and($ringkasan['dilewati'])->toBe(5)
        ->and(Obat::where('nama', 'OBAT SATU')->exists())->toBeTrue()
        ->and(Obat::where('nama', 'OBAT DUPLIKAT FILE')->exists())->toBeFalse()
        ->and(Obat::count())->toBe(2);
});

test('impor menolak berkas tanpa header wajib', function () {
    $berkas = berkasCsvObat("Kolom Lain,Nilai\nfoo,bar");

    expect(fn () => app(ObatImporService::class)->impor($berkas, User::factory()->create()))
        ->toThrow(InvalidArgumentException::class, 'Header CSV tidak lengkap');
});

test('impor lewat HTTP menyimpan ringkasan dan menambah obat', function () {
    $user = penggunaDenganIzin(['dasbor', 'master.obat']);
    $berkas = berkasCsvObat(headerCsvObat()."\n"
        .'17459000,ACARBOSE 50,1655000,Tablet,1197000,3/1/2028,0,1.98E+07,Obat (Medis),-');

    $this->actingAs($user)
        ->post(route('obat.impor.simpan'), ['berkas' => $berkas])
        ->assertRedirect(route('obat.impor'))
        ->assertSessionHas('ringkasan', fn ($r) => $r['ditambah'] === 1);

    expect(Obat::where('kode', '17459000')->exists())->toBeTrue();
});

test('impor lewat HTTP menolak berkas tanpa header wajib', function () {
    $user = penggunaDenganIzin(['dasbor', 'master.obat']);
    $berkas = berkasCsvObat("Kolom Lain,Nilai\nfoo,bar");

    $this->actingAs($user)
        ->from(route('obat.impor'))
        ->post(route('obat.impor.simpan'), ['berkas' => $berkas])
        ->assertRedirect(route('obat.impor'))
        ->assertSessionHasErrors('berkas');

    expect(Obat::count())->toBe(0);
});

test('pengguna hanya lihat tidak bisa impor obat', function () {
    $user = penggunaHanyaLihat('master.obat');
    $berkas = berkasCsvObat(headerCsvObat()."\n"
        .'17459000,ACARBOSE 50,1655000,Tablet,1197000,3/1/2028,0,1.98E+07,Obat (Medis),-');

    $this->actingAs($user)->get(route('obat.impor'))->assertForbidden();
    $this->actingAs($user)->post(route('obat.impor.simpan'), ['berkas' => $berkas])->assertForbidden();

    expect(Obat::count())->toBe(0);
});

test('index obat menampilkan tautan impor bagi pemegang izin tambah', function () {
    $user = penggunaDenganIzin(['dasbor', 'master.obat']);

    $this->actingAs($user)->get(route('obat.index'))
        ->assertOk()
        ->assertSee('Impor CSV');
});

test('kategori kosong tetap bisa diimpor tanpa kategori', function () {
    $berkas = berkasCsvObat(headerCsvObat()."\n"
        .'55555555,OBAT TANPA KATEGORI,10,Botol,1000,1/1/2027,5000,5000000,,-');

    $ringkasan = app(ObatImporService::class)->impor($berkas, User::factory()->create());

    expect($ringkasan['ditambah'])->toBe(1);

    $obat = Obat::where('kode', '55555555')->firstOrFail();

    expect($obat->kategori_obat_id)->toBeNull()
        ->and($obat->stok_minimum)->toBe('5000.000');
});

test('impor ulang berkas yang sama melewati semua baris tanpa menduplikasi', function () {
    $isi = headerCsvObat()."\n"
        .'17459000,ACARBOSE 50,1655000,Tablet,1197000,3/1/2028,0,1.98E+07,Obat (Medis),-';
    $layanan = app(ObatImporService::class);
    $user = User::factory()->create();

    $layanan->impor(berkasCsvObat($isi), $user);
    $kedua = $layanan->impor(berkasCsvObat($isi), $user);

    expect($kedua['ditambah'])->toBe(0)
        ->and($kedua['dilewati'])->toBe(1)
        ->and(Obat::count())->toBe(1);

    // Kategori dari impor pertama harus terpakai ulang, tidak dibuat dobel.
    expect(KategoriObat::where('nama', 'Obat (Medis)')->count())->toBe(1);
});

test('impor membaca kolom margin dan melewati margin tidak valid', function () {
    $berkas = berkasCsvObat("ID Brg,Nama (Unit),Satuan,Kategori,Stock Limit,Margin\n"
        ."66666666,OBAT BERMARGIN,Tablet,Obat (Medis),100,25\n"
        ."77777777,OBAT MARGIN SALAH,Tablet,Obat (Medis),100,abc\n"
        ."88888888,OBAT TANPA MARGIN,Botol,Obat (Medis),0,\n"
        .'99999998,OBAT MARGIN LEBIH,Botol,Obat (Medis),0,150');

    $ringkasan = app(ObatImporService::class)->impor($berkas, User::factory()->create());

    expect($ringkasan['ditambah'])->toBe(2)
        ->and($ringkasan['dilewati'])->toBe(2)
        ->and(Obat::where('kode', '66666666')->firstOrFail()->margin_persen)->toBe('25.00')
        ->and(Obat::where('kode', '88888888')->firstOrFail()->margin_persen)->toBeNull();
});

test('impor membaca kolom golongan dan melewati golongan tidak valid', function () {
    $berkas = berkasCsvObat("ID Brg,Nama (Unit),Satuan,Kategori,Stock Limit,Margin,Golongan\n"
        ."12121212,OBAT KERAS,Tablet,Obat (Medis),100,20,Keras\n"
        ."13131313,OBAT NARKO,Tablet,Obat (Medis),100,20,narkotika\n"
        ."14141414,OBAT TANPA GOLONGAN,Botol,Obat (Medis),0,,\n"
        .'15151515,OBAT GOLONGAN SALAH,Botol,Obat (Medis),0,10,ajaib');

    $ringkasan = app(ObatImporService::class)->impor($berkas, User::factory()->create());

    expect($ringkasan['ditambah'])->toBe(3)
        ->and($ringkasan['dilewati'])->toBe(1)
        ->and(Obat::where('kode', '12121212')->firstOrFail()->golongan)->toBe('keras')
        ->and(Obat::where('kode', '13131313')->firstOrFail()->golongan)->toBe('narkotika')
        ->and(Obat::where('kode', '14141414')->firstOrFail()->golongan)->toBe('bebas');
});

test('template impor obat bisa diunduh pemegang izin tambah saja', function () {
    $user = penggunaDenganIzin(['dasbor', 'master.obat']);

    $this->actingAs($user)->get(route('obat.impor.template'))
        ->assertOk()
        ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
        ->assertSee('ID Brg,Nama (Unit),Satuan,Kategori,Stock Limit,Margin,Golongan');

    $hanyaLihat = penggunaHanyaLihat('master.obat');
    $this->actingAs($hanyaLihat)->get(route('obat.impor.template'))->assertForbidden();
});
