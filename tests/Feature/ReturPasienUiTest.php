<?php

use App\Models\Apotek\Penerimaan;
use App\Models\Apotek\PenerimaanDetail;
use App\Models\Apotek\PengeluaranResep;
use App\Models\Apotek\PenjualanUmum;
use App\Models\Apotek\ReturPasien;
use App\Models\Apotek\StokBatch;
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
use App\Models\Sys\Pengaturan;
use App\Models\User;
use App\Services\Apotek\PenjualanUmumService;
use App\Services\Apotek\ReturPasienService;
use App\Services\Apotek\StokService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    Pengaturan::updateOrCreate(
        ['kunci' => 'retur_pasien_diizinkan'],
        ['nilai' => '1'],
    );
});

function buatObatReturPasienUi(): Obat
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

function buatBatchReturPasienUi(Obat $obat, string $jumlah, ?string $kedaluwarsa = null): StokBatch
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

function buatResepReturPasienUi(Pasien $pasien, array $baris): Resep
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

function buatPenjualanReturPasienUi(Pasien $pasien, User $user, Obat $obat, StokBatch $batch, string $jumlah): PenjualanUmum
{
    return app(PenjualanUmumService::class)->simpan([
        'pasien_id' => $pasien->id,
        'detail' => [['obat_id' => $obat->id, 'jumlah' => $jumlah]],
    ], $user);
}

test('apoteker dapat membuka daftar dan form retur pasien', function () {
    $apoteker = penggunaDenganIzin(['dasbor', 'apotek.retur_pasien']);
    $pasien = Pasien::factory()->create(['nama_lengkap' => 'Siti Aminah']);

    $this->actingAs($apoteker)->get(route('retur-pasien.index'))->assertOk();
    $this->actingAs($apoteker)->get(route('retur-pasien.create'))->assertOk();

    $this->actingAs($apoteker)
        ->get(route('retur-pasien.create', ['pasien_id' => $pasien->id]))
        ->assertOk()
        ->assertSee('Siti Aminah');
});

test('form menampilkan sumber resep dan penjualan milik pasien', function () {
    $apoteker = penggunaDenganIzin(['dasbor', 'apotek.retur_pasien']);
    $pasien = Pasien::factory()->create();
    $obat = buatObatReturPasienUi();
    $batch = buatBatchReturPasienUi($obat, '10');
    $penjualan = buatPenjualanReturPasienUi($pasien, $apoteker, $obat, $batch, '4');
    $resep = buatResepReturPasienUi($pasien, [['obat' => $obat, 'batch' => $batch, 'jumlah' => '4', 'harga' => '12000']]);

    $this->actingAs($apoteker)
        ->get(route('retur-pasien.create', ['pasien_id' => $pasien->id, 'sumber_tipe' => 'resep']))
        ->assertOk()
        ->assertSee($resep->no_resep);

    $this->actingAs($apoteker)
        ->get(route('retur-pasien.create', ['pasien_id' => $pasien->id, 'sumber_tipe' => 'penjualan']))
        ->assertOk()
        ->assertSee($penjualan->no_penjualan);
});

test('store menyimpan draf tanpa menambah stok dan mengarahkan ke detail', function () {
    $apoteker = penggunaDenganIzin(['dasbor', 'apotek.retur_pasien']);
    $pasien = Pasien::factory()->create();
    $obat = buatObatReturPasienUi();
    $batch = buatBatchReturPasienUi($obat, '10');
    $penjualan = buatPenjualanReturPasienUi($pasien, $apoteker, $obat, $batch, '4');

    $response = $this->actingAs($apoteker)->post(route('retur-pasien.store'), [
        'pasien_id' => $pasien->id,
        'sumber_tipe' => 'penjualan',
        'sumber_id' => $penjualan->id,
        'alasan' => 'Obat tidak cocok',
        'tanggal' => today()->toDateString(),
        'obat_utuh' => '1',
        'detail' => [['stok_batch_id' => $batch->id, 'jumlah' => '2']],
    ]);

    $retur = ReturPasien::firstOrFail();

    $response->assertRedirect(route('retur-pasien.show', $retur));
    expect($retur->disetujui_oleh)->toBeNull()
        ->and((float) $batch->fresh()->jumlah_sisa)->toBe(6.0);
});

test('pengaturan nonaktif menampilkan error dan tidak menyimpan', function () {
    Pengaturan::updateOrCreate(['kunci' => 'retur_pasien_diizinkan'], ['nilai' => '0']);
    $apoteker = penggunaDenganIzin(['dasbor', 'apotek.retur_pasien']);
    $pasien = Pasien::factory()->create();
    $obat = buatObatReturPasienUi();
    $batch = buatBatchReturPasienUi($obat, '10');
    $penjualan = buatPenjualanReturPasienUi($pasien, $apoteker, $obat, $batch, '4');

    $this->actingAs($apoteker)
        ->from(route('retur-pasien.create', ['pasien_id' => $pasien->id]))
        ->post(route('retur-pasien.store'), [
            'pasien_id' => $pasien->id,
            'sumber_tipe' => 'penjualan',
            'sumber_id' => $penjualan->id,
            'alasan' => 'Obat tidak cocok',
            'tanggal' => today()->toDateString(),
            'obat_utuh' => '1',
            'detail' => [['stok_batch_id' => $batch->id, 'jumlah' => '2']],
        ])
        ->assertSessionHasErrors('retur');

    expect(ReturPasien::count())->toBe(0);
});

test('pengguna tanpa izin retur pasien ditolak', function () {
    $user = penggunaDenganIzin(['dasbor']);

    $this->actingAs($user)->get(route('retur-pasien.index'))->assertForbidden();
    $this->actingAs($user)->post(route('retur-pasien.store'), [])->assertForbidden();
});

test('pengguna hanya lihat tidak dapat membuat retur', function () {
    $user = penggunaHanyaLihat('apotek.retur_pasien');

    $this->actingAs($user)->get(route('retur-pasien.index'))->assertOk();
    $this->actingAs($user)->get(route('retur-pasien.create'))->assertForbidden();
});

test('halaman detail menampilkan nomor, sumber, batch, dan tombol setujui', function () {
    $apoteker = penggunaDenganIzin(['dasbor', 'apotek.retur_pasien']);
    $pasien = Pasien::factory()->create();
    $obat = buatObatReturPasienUi();
    $batch = buatBatchReturPasienUi($obat, '10');
    $penjualan = buatPenjualanReturPasienUi($pasien, $apoteker, $obat, $batch, '4');
    $retur = app(ReturPasienService::class)->simpan([
        'pasien_id' => $pasien->id,
        'sumber_tipe' => 'penjualan',
        'sumber_id' => $penjualan->id,
        'alasan' => 'Obat tidak cocok',
        'tanggal' => today()->toDateString(),
        'obat_utuh' => true,
        'detail' => [['stok_batch_id' => $batch->id, 'jumlah' => '2']],
    ], $apoteker);

    $this->actingAs($apoteker)
        ->get(route('retur-pasien.show', $retur))
        ->assertOk()
        ->assertSee($retur->no_retur)
        ->assertSee($penjualan->no_penjualan)
        ->assertSee($batch->nomor_bets)
        ->assertSee('Setujui');
});

test('setujui dari halaman detail menambah stok batch asal', function () {
    $apoteker = penggunaDenganIzin(['dasbor', 'apotek.retur_pasien']);
    $pasien = Pasien::factory()->create();
    $obat = buatObatReturPasienUi();
    $batch = buatBatchReturPasienUi($obat, '10');
    $penjualan = buatPenjualanReturPasienUi($pasien, $apoteker, $obat, $batch, '4');
    $retur = app(ReturPasienService::class)->simpan([
        'pasien_id' => $pasien->id,
        'sumber_tipe' => 'penjualan',
        'sumber_id' => $penjualan->id,
        'alasan' => 'Obat tidak cocok',
        'tanggal' => today()->toDateString(),
        'obat_utuh' => true,
        'detail' => [['stok_batch_id' => $batch->id, 'jumlah' => '2']],
    ], $apoteker);

    $this->actingAs($apoteker)
        ->post(route('retur-pasien.setujui', $retur))
        ->assertRedirect(route('retur-pasien.show', $retur));

    expect($retur->fresh()->disetujui_oleh)->toBe($apoteker->id)
        ->and((float) $batch->fresh()->jumlah_sisa)->toBe(8.0);
});

test('retur yang sudah disetujui tidak dapat disetujui lagi', function () {
    $apoteker = penggunaDenganIzin(['dasbor', 'apotek.retur_pasien']);
    $pasien = Pasien::factory()->create();
    $obat = buatObatReturPasienUi();
    $batch = buatBatchReturPasienUi($obat, '10');
    $penjualan = buatPenjualanReturPasienUi($pasien, $apoteker, $obat, $batch, '4');
    $retur = app(ReturPasienService::class)->simpan([
        'pasien_id' => $pasien->id,
        'sumber_tipe' => 'penjualan',
        'sumber_id' => $penjualan->id,
        'alasan' => 'Obat tidak cocok',
        'tanggal' => today()->toDateString(),
        'obat_utuh' => true,
        'detail' => [['stok_batch_id' => $batch->id, 'jumlah' => '2']],
    ], $apoteker);
    app(ReturPasienService::class)->setujui($retur, $apoteker);

    $this->actingAs($apoteker)->post(route('retur-pasien.setujui', $retur))->assertForbidden();

    expect((float) $batch->fresh()->jumlah_sisa)->toBe(8.0);
});
