<?php

use App\Models\Apotek\MutasiStok;
use App\Models\Apotek\Opname;
use App\Models\Apotek\Penerimaan;
use App\Models\Apotek\PenerimaanDetail;
use App\Models\Apotek\PenjualanUmum;
use App\Models\Apotek\ReturPasien;
use App\Models\Apotek\ReturSupplier;
use App\Models\Apotek\StokBatch;
use App\Models\Erm\Pemeriksaan;
use App\Models\Erm\Resep;
use App\Models\Erm\ResepItem;
use App\Models\Master\Dokter;
use App\Models\Master\Obat;
use App\Models\Master\Pasien;
use App\Models\Master\Poli;
use App\Models\Master\Satuan;
use App\Models\Master\Supplier;
use App\Models\Registrasi\Kunjungan;
use App\Models\User;
use App\Services\Apotek\KartuStokService;
use App\Services\Apotek\StokService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function buatObatKartu(): Obat
{
    $satuan = Satuan::firstOrCreate(['nama' => 'Tablet '.fake()->unique()->numerify('###')]);

    return Obat::create([
        'kode' => 'OBT-'.Str::upper(Str::random(6)),
        'nama' => 'Obat Kartu '.Str::upper(Str::random(4)),
        'satuan_id' => $satuan->id,
        'golongan' => 'bebas',
        'aktif' => true,
    ]);
}

function buatBatchKartu(Obat $obat, string $jumlah): StokBatch
{
    $supplier = Supplier::firstOrCreate(['nama' => 'Supplier Kartu']);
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
        'tanggal_kedaluwarsa' => today()->addYear()->toDateString(),
        'jumlah' => $jumlah,
        'harga_beli' => '1000',
    ]);

    return app(StokService::class)->tambahBatch($detail);
}

test('saldo berjalan mengikuti urutan kronologis lintas mutasi', function () {
    $user = User::factory()->create();
    $obat = buatObatKartu();
    $batch = buatBatchKartu($obat, '100');
    $detail = $batch->penerimaanDetail;

    app(StokService::class)->kurangi($obat, '30', 'penjualan_umum', $detail, $user);
    app(StokService::class)->kembalikan($batch, '5', 'retur_pasien', $detail, $user);

    $kartu = app(KartuStokService::class)->kartu(
        $obat,
        today()->toDateString(),
        today()->toDateString(),
    );

    expect($kartu['saldo_awal'])->toBe('0.000')
        ->and($kartu['mutasi']->map(fn ($m) => $m->saldo_berjalan)->all())->toBe(['100.000', '70.000', '75.000'])
        ->and($kartu['total_masuk'])->toBe('105.000')
        ->and($kartu['total_keluar'])->toBe('30.000')
        ->and($kartu['saldo_akhir'])->toBe('75.000');
});

test('saldo berjalan lintas dua batch mengikuti urutan kronologis', function () {
    $user = User::factory()->create();
    $obat = buatObatKartu();
    $batch1 = buatBatchKartu($obat, '100');
    $batch2 = buatBatchKartu($obat, '50');

    app(StokService::class)->kurangi($obat, '30', 'penjualan_umum', $batch1->penerimaanDetail, $user);

    $kartu = app(KartuStokService::class)->kartu(
        $obat,
        today()->toDateString(),
        today()->toDateString(),
    );

    expect($kartu['mutasi']->map(fn ($m) => $m->saldo_berjalan)->all())->toBe(['100.000', '150.000', '120.000'])
        ->and($kartu['total_masuk'])->toBe('150.000')
        ->and($kartu['total_keluar'])->toBe('30.000')
        ->and($kartu['saldo_akhir'])->toBe('120.000');
});

test('mutasi setelah sampai tidak masuk baris maupun total periode', function () {
    $user = User::factory()->create();
    $obat = buatObatKartu();
    $batch = buatBatchKartu($obat, '100');

    MutasiStok::where('stok_batch_id', $batch->id)
        ->update(['created_at' => now()->addDay()]);

    $kartu = app(KartuStokService::class)->kartu(
        $obat,
        today()->toDateString(),
        today()->toDateString(),
    );

    expect($kartu['saldo_awal'])->toBe('0.000')
        ->and($kartu['mutasi']->count())->toBe(0)
        ->and($kartu['total_masuk'])->toBe('0.000')
        ->and($kartu['saldo_akhir'])->toBe('0.000');
});

test('saldo awal memuat mutasi sebelum periode dan mutasi lama tidak masuk baris', function () {
    $user = User::factory()->create();
    $obat = buatObatKartu();
    $batch = buatBatchKartu($obat, '100');
    $detail = $batch->penerimaanDetail;

    MutasiStok::where('stok_batch_id', $batch->id)
        ->update(['created_at' => now()->subDay()]);

    app(StokService::class)->kurangi($obat, '30', 'penjualan_umum', $detail, $user);

    $kartu = app(KartuStokService::class)->kartu(
        $obat,
        today()->toDateString(),
        today()->toDateString(),
    );

    expect($kartu['saldo_awal'])->toBe('100.000')
        ->and($kartu['mutasi']->count())->toBe(1)
        ->and($kartu['mutasi']->first()->saldo_berjalan)->toBe('70.000')
        ->and($kartu['total_masuk'])->toBe('0.000')
        ->and($kartu['total_keluar'])->toBe('30.000')
        ->and($kartu['saldo_akhir'])->toBe('70.000');
});

test('keterangan terisi dari dokumen sumber tiap jenis mutasi', function () {
    $user = User::factory()->create();
    $obat = buatObatKartu();
    $batch = buatBatchKartu($obat, '100');

    $poli = Poli::factory()->create();
    $dokter = Dokter::factory()->create(['poli_id' => $poli->id]);
    $pasien = Pasien::factory()->create(['nama_lengkap' => 'Siti Uji']);
    $kunjungan = Kunjungan::factory()->create(['pasien_id' => $pasien->id]);
    $pemeriksaan = Pemeriksaan::create([
        'kunjungan_id' => $kunjungan->id,
        'poli_id' => $poli->id,
        'dokter_id' => $dokter->id,
    ]);
    $resep = Resep::create([
        'pemeriksaan_id' => $pemeriksaan->id,
        'dokter_id' => $dokter->id,
        'no_resep' => 'RP-UJI-9',
        'status' => 'diserahkan',
    ]);
    $item = ResepItem::create([
        'resep_id' => $resep->id,
        'jenis' => 'reguler',
        'obat_id' => $obat->id,
        'jumlah' => '5',
    ]);
    $penjualan = PenjualanUmum::create([
        'no_penjualan' => 'PJ-UJI-9',
        'tanggal' => today(),
        'total' => '1000',
        'status' => 'lunas',
        'petugas_id' => $user->id,
        'nama_pembeli' => 'Pembeli Umum',
    ]);
    $returSupplier = ReturSupplier::create([
        'no_retur' => 'RS-UJI-9',
        'supplier_id' => $batch->penerimaanDetail->penerimaan->supplier_id,
        'penerimaan_id' => $batch->penerimaanDetail->penerimaan_id,
        'alasan' => 'rusak',
        'tanggal' => today(),
        'status' => 'diterima_supplier',
        'petugas_id' => $user->id,
    ]);
    $returPasien = ReturPasien::create([
        'no_retur' => 'RPAS-UJI-9',
        'pasien_id' => $pasien->id,
        'alasan' => 'Obat utuh',
        'tanggal' => today(),
    ]);
    $opname = Opname::create([
        'no_opname' => 'OP-UJI-9',
        'tanggal' => today(),
        'status' => 'final',
        'apoteker_id' => $user->id,
    ]);

    $buatMutasi = fn (string $jenis, string $jumlah, string $tipe, int $id) => MutasiStok::create([
        'stok_batch_id' => $batch->id,
        'obat_id' => $obat->id,
        'jenis_mutasi' => $jenis,
        'jumlah' => $jumlah,
        'saldo_setelah' => '90.000',
        'referensi_tipe' => $tipe,
        'referensi_id' => $id,
        'dibuat_oleh' => $user->id,
    ]);

    $buatMutasi('resep', '-5', 'erm_resep_item', $item->id);
    $buatMutasi('racikan', '-1', 'erm_resep_item', $item->id);
    $buatMutasi('penjualan_umum', '-2', 'apt_penjualan_umum', $penjualan->id);
    $buatMutasi('retur_supplier', '-3', 'apt_retur_supplier', $returSupplier->id);
    $buatMutasi('retur_pasien', '2', 'apt_retur_pasien', $returPasien->id);
    $buatMutasi('opname_plus', '1', 'apt_opname', $opname->id);

    $kartu = app(KartuStokService::class)->kartu(
        $obat,
        today()->toDateString(),
        today()->toDateString(),
    );
    $tgl = today()->format('d-m-Y');
    $perJenis = $kartu['mutasi']->keyBy('jenis_mutasi');

    expect($perJenis['penerimaan']->keterangan)->toBe('Supplier Kartu')
        ->and($perJenis['resep']->keterangan)->toBe("RP-UJI-9 | {$tgl} | Siti Uji")
        ->and($perJenis['racikan']->keterangan)->toBe("RP-UJI-9 | {$tgl} | Siti Uji")
        ->and($perJenis['penjualan_umum']->keterangan)->toBe("PJ-UJI-9 | {$tgl} | Pembeli Umum")
        ->and($perJenis['retur_supplier']->keterangan)->toBe("RS-UJI-9 | {$tgl} | Supplier Kartu")
        ->and($perJenis['retur_pasien']->keterangan)->toBe("RPAS-UJI-9 | {$tgl} | Siti Uji")
        ->and($perJenis['opname_plus']->keterangan)->toBe('OP-UJI-9');
});
