<?php

use App\Models\Apotek\PenjualanUmum;
use App\Models\Billing\Pembayaran;
use App\Models\Billing\Shift;
use App\Models\Billing\Tagihan;
use App\Models\Erm\Pemeriksaan;
use App\Models\Erm\Resep;
use App\Models\Lab\Hasil;
use App\Models\Lab\Permintaan;
use App\Models\Lab\PermintaanDetail;
use App\Models\Master\Dokter;
use App\Models\Master\MetodeBayar;
use App\Models\Master\ParameterLab;
use App\Models\Master\Pasien;
use App\Models\Master\PemeriksaanLab;
use App\Models\Master\Poli;
use App\Models\Registrasi\Kunjungan;
use App\Models\User;
use App\Services\Billing\PembayaranService;
use App\Services\Erm\Exceptions\DataTerkunciException;
use App\Services\Registrasi\StatusKunjunganService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * @return array{0: Kunjungan, 1: ?Pemeriksaan, 2: User}
 */
function buatKunjunganPembayaran(string $status = 'farmasi', string $jenis = 'poli'): array
{
    $user = User::factory()->create();
    $pasien = Pasien::factory()->create();
    $kunjungan = Kunjungan::factory()->create([
        'pasien_id' => $pasien->id,
        'jenis_kunjungan' => $jenis,
        'status' => $status,
        'dibuat_oleh' => $user->id,
    ]);

    if ($jenis !== 'poli') {
        return [$kunjungan, null, $user];
    }

    $poli = Poli::factory()->create(['kode' => 'INT', 'nama' => 'Poli Penyakit Dalam', 'aktif' => true]);
    $dokter = Dokter::factory()->create(['poli_id' => $poli->id, 'tarif_konsultasi' => 50000]);
    $pemeriksaan = Pemeriksaan::factory()->create([
        'kunjungan_id' => $kunjungan->id,
        'poli_id' => $poli->id,
        'dokter_id' => $dokter->id,
        'tarif_konsultasi' => 50000,
        'dikunci' => false,
    ]);

    return [$kunjungan, $pemeriksaan, $user];
}

function buatTagihanPembayaran(Kunjungan|PenjualanUmum $sumber, string $jenis = 'farmasi', string $total = '100000'): Tagihan
{
    $kunci = $sumber instanceof Kunjungan
        ? ['kunjungan_id' => $sumber->id]
        : ['penjualan_umum_id' => $sumber->id];

    return Tagihan::create($kunci + [
        'no_tagihan' => 'TG-'.fake()->unique()->numerify('######'),
        'jenis' => $jenis,
        'subtotal' => $total,
        'diskon' => '0',
        'total' => $total,
        'status' => 'belum_bayar',
    ]);
}

function buatShiftPembayaran(User $kasir, string $status = 'terbuka'): Shift
{
    return Shift::create([
        'pengguna_id' => $kasir->id,
        'status' => $status,
        'dibuka_pada' => now(),
        'ditutup_pada' => $status === 'tertutup' ? now() : null,
    ]);
}

function buatMetodePembayaran(string $nama = 'Tunai', bool $aktif = true): MetodeBayar
{
    return MetodeBayar::create(['nama' => $nama, 'aktif' => $aktif]);
}

test('bayar menolak kasir tanpa shift terbuka', function () {
    [$kunjungan, , $kasir] = buatKunjunganPembayaran();
    $tagihan = buatTagihanPembayaran($kunjungan);
    $metode = buatMetodePembayaran();

    expect(fn () => app(PembayaranService::class)->bayar($tagihan, $metode, '100000', $kasir))
        ->toThrow(InvalidArgumentException::class);

    buatShiftPembayaran($kasir, 'tertutup');

    expect(fn () => app(PembayaranService::class)->bayar($tagihan, $metode, '100000', $kasir))
        ->toThrow(InvalidArgumentException::class)
        ->and(Pembayaran::count())->toBe(0);
});

test('bayar transfer wajib nama bank dan pengirim', function () {
    [$kunjungan, , $kasir] = buatKunjunganPembayaran();
    buatShiftPembayaran($kasir);
    $tagihan = buatTagihanPembayaran($kunjungan);
    $metode = buatMetodePembayaran('Transfer Bank');

    expect(fn () => app(PembayaranService::class)->bayar($tagihan, $metode, '100000', $kasir))
        ->toThrow(InvalidArgumentException::class)
        ->and(fn () => app(PembayaranService::class)->bayar($tagihan, $metode, '100000', $kasir, 'BCA'))
        ->toThrow(InvalidArgumentException::class);

    $pembayaran = app(PembayaranService::class)->bayar($tagihan, $metode, '100000', $kasir, 'BCA', 'Budi', 'TRX-1');

    expect($pembayaran->nama_bank)->toBe('BCA')
        ->and($pembayaran->nama_pengirim)->toBe('Budi')
        ->and($pembayaran->no_referensi)->toBe('TRX-1');
});

test('bayar tunai menyimpan shift kasir dan mencatat log', function () {
    [$kunjungan, , $kasir] = buatKunjunganPembayaran();
    $shift = buatShiftPembayaran($kasir);
    $tagihan = buatTagihanPembayaran($kunjungan);
    $metode = buatMetodePembayaran();

    $pembayaran = app(PembayaranService::class)->bayar($tagihan, $metode, '100000', $kasir);

    expect($pembayaran->shift_id)->toBe($shift->id)
        ->and($pembayaran->kasir_id)->toBe($kasir->id)
        ->and($pembayaran->jumlah_bayar)->toBe('100000.00')
        ->and($pembayaran->kembalian)->toBe('0.00');

    $this->assertDatabaseHas('sys_log_aktivitas', [
        'pengguna_id' => $kasir->id,
        'aksi' => 'bayar_tagihan',
        'nama_tabel' => 'bil_pembayaran',
        'data_id' => $pembayaran->id,
    ]);
});

test('kurang bayar belum melunasi dan tidak mengunci pemeriksaan', function () {
    [$kunjungan, $pemeriksaan, $kasir] = buatKunjunganPembayaran();
    buatShiftPembayaran($kasir);
    $tagihan = buatTagihanPembayaran($kunjungan);
    $metode = buatMetodePembayaran();

    $pembayaran = app(PembayaranService::class)->bayar($tagihan, $metode, '40000', $kasir);

    expect($pembayaran->kembalian)->toBe('0.00')
        ->and($tagihan->fresh()->status)->toBe('belum_bayar')
        ->and($pemeriksaan->fresh()->dikunci)->toBeFalse()
        ->and($kunjungan->fresh()->status)->toBe('farmasi');
});

test('pelunasan farmasi mengunci ERM dan menyelesaikan kunjungan', function () {
    [$kunjungan, $pemeriksaan, $kasir] = buatKunjunganPembayaran();
    buatShiftPembayaran($kasir);
    $tagihan = buatTagihanPembayaran($kunjungan);
    $metode = buatMetodePembayaran();

    app(PembayaranService::class)->bayar($tagihan, $metode, '40000', $kasir);
    app(PembayaranService::class)->bayar($tagihan, $metode, '60000', $kasir);

    expect($tagihan->fresh()->status)->toBe('lunas')
        ->and($pemeriksaan->fresh()->dikunci)->toBeTrue()
        ->and($pemeriksaan->fresh()->dikunci_pada)->not->toBeNull()
        ->and($kunjungan->fresh()->status)->toBe('selesai');
});

test('kembalian dihitung saat jumlah melebihi sisa', function () {
    [$kunjungan, , $kasir] = buatKunjunganPembayaran();
    buatShiftPembayaran($kasir);
    $tagihan = buatTagihanPembayaran($kunjungan);
    $metode = buatMetodePembayaran();

    app(PembayaranService::class)->bayar($tagihan, $metode, '40000', $kasir);
    $pembayaran = app(PembayaranService::class)->bayar($tagihan, $metode, '80000', $kasir);

    expect($pembayaran->jumlah_bayar)->toBe('80000.00')
        ->and($pembayaran->kembalian)->toBe('20000.00')
        ->and($tagihan->fresh()->status)->toBe('lunas');
});

test('lunas lab tidak mengubah hasil dan menyelesaikan kunjungan', function () {
    [$kunjungan, , $kasir] = buatKunjunganPembayaran('lab', 'lab_mandiri');
    buatShiftPembayaran($kasir);
    $metode = buatMetodePembayaran();

    $permintaan = Permintaan::factory()->for($kunjungan)->create([
        'sumber' => 'mandiri',
        'status' => 'selesai',
        'dikunci' => true,
    ]);
    $lab = PemeriksaanLab::create([
        'kode' => 'L-'.fake()->unique()->numerify('#####'),
        'nama' => 'Hemoglobin',
        'tarif' => 25000,
        'aktif' => true,
    ]);
    $detail = PermintaanDetail::create([
        'permintaan_id' => $permintaan->id,
        'pemeriksaan_lab_id' => $lab->id,
        'tarif' => 25000,
    ]);
    $parameter = ParameterLab::create([
        'nama_parameter' => 'Hemoglobin',
        'satuan' => 'g/dL',
        'nilai_rujukan_min' => 12,
        'nilai_rujukan_max' => 16,
    ]);
    $lab->parameterLab()->attach($parameter->id, ['urutan' => 0]);
    $hasil = Hasil::create([
        'permintaan_detail_id' => $detail->id,
        'parameter_lab_id' => $parameter->id,
        'nilai' => '11.2',
        'satuan' => 'g/dL',
        'nilai_rujukan' => '12 - 16',
        'penanda' => 'rendah',
        'diinput_oleh' => null,
    ]);
    $tagihan = buatTagihanPembayaran($kunjungan, 'lab', '25000');

    app(PembayaranService::class)->bayar($tagihan, $metode, '25000', $kasir);

    expect($tagihan->fresh()->status)->toBe('lunas')
        ->and($hasil->fresh()->nilai)->toBe('11.2')
        ->and($permintaan->fresh()->dikunci)->toBeTrue()
        ->and($kunjungan->fresh()->status)->toBe('selesai');
});

test('tagihan lunas tidak bisa dibayar lagi', function () {
    [$kunjungan, , $kasir] = buatKunjunganPembayaran();
    buatShiftPembayaran($kasir);
    $tagihan = buatTagihanPembayaran($kunjungan);
    $metode = buatMetodePembayaran();

    app(PembayaranService::class)->bayar($tagihan, $metode, '100000', $kasir);

    expect(fn () => app(PembayaranService::class)->bayar($tagihan, $metode, '10000', $kasir))
        ->toThrow(DataTerkunciException::class);
});

test('pembayaran batal seluruhnya bila sinkron gagal', function () {
    [$kunjungan, $pemeriksaan, $kasir] = buatKunjunganPembayaran();
    buatShiftPembayaran($kasir);
    $tagihan = buatTagihanPembayaran($kunjungan);
    $metode = buatMetodePembayaran();

    $this->mock(StatusKunjunganService::class, function ($mock) {
        $mock->shouldReceive('sinkron')->once()->andThrow(new RuntimeException('gagal sinkron'));
    });

    expect(fn () => app(PembayaranService::class)->bayar($tagihan, $metode, '100000', $kasir))
        ->toThrow(RuntimeException::class, 'gagal sinkron');

    expect(Pembayaran::count())->toBe(0)
        ->and($tagihan->fresh()->status)->toBe('belum_bayar')
        ->and($pemeriksaan->fresh()->dikunci)->toBeFalse();
});

test('tagihan farmasi penjualan umum bisa dibayar tanpa kunjungan', function () {
    $kasir = User::factory()->create();
    buatShiftPembayaran($kasir);
    $penjualan = PenjualanUmum::create([
        'no_penjualan' => 'PJ-'.fake()->unique()->numerify('######'),
        'tanggal' => today(),
        'total' => '50000',
        'status' => 'menunggu_bayar',
    ]);
    $tagihan = buatTagihanPembayaran($penjualan, 'farmasi', '50000');
    $metode = buatMetodePembayaran();

    $pembayaran = app(PembayaranService::class)->bayar($tagihan, $metode, '50000', $kasir);

    expect($pembayaran->exists)->toBeTrue()
        ->and($tagihan->fresh()->status)->toBe('lunas');
});

test('bayar menolak jumlah nol, metode tidak aktif, dan tagihan batal', function () {
    [$kunjungan, , $kasir] = buatKunjunganPembayaran();
    buatShiftPembayaran($kasir);
    $tagihan = buatTagihanPembayaran($kunjungan);
    $tunai = buatMetodePembayaran('Tunai');
    $nonaktif = buatMetodePembayaran('Kartu', false);

    expect(fn () => app(PembayaranService::class)->bayar($tagihan, $tunai, '0', $kasir))
        ->toThrow(InvalidArgumentException::class)
        ->and(fn () => app(PembayaranService::class)->bayar($tagihan, $nonaktif, '10000', $kasir))
        ->toThrow(InvalidArgumentException::class);

    $tagihan->update(['status' => 'batal']);

    expect(fn () => app(PembayaranService::class)->bayar($tagihan, $tunai, '10000', $kasir))
        ->toThrow(InvalidArgumentException::class)
        ->and(Pembayaran::count())->toBe(0);
});

test('tagihan lab tetap bisa dibayar saat resep kunjungan masih aktif', function () {
    [$kunjungan, $pemeriksaan, $kasir] = buatKunjunganPembayaran();
    buatShiftPembayaran($kasir);
    $metode = buatMetodePembayaran();
    Resep::factory()->create([
        'pemeriksaan_id' => $pemeriksaan->id,
        'dokter_id' => $pemeriksaan->dokter_id,
        'status' => 'diterbitkan',
    ]);
    $tagihanLab = buatTagihanPembayaran($kunjungan, 'lab', '25000');

    app(PembayaranService::class)->bayar($tagihanLab, $metode, '25000', $kasir);

    expect($tagihanLab->fresh()->status)->toBe('lunas');
});

test('pembayaran farmasi ditolak selama resep masih aktif', function () {
    [$kunjungan, $pemeriksaan, $kasir] = buatKunjunganPembayaran();
    buatShiftPembayaran($kasir);
    $tagihan = buatTagihanPembayaran($kunjungan);
    $metode = buatMetodePembayaran();
    Resep::factory()->create([
        'pemeriksaan_id' => $pemeriksaan->id,
        'dokter_id' => $pemeriksaan->dokter_id,
        'status' => 'diterbitkan',
    ]);

    expect(fn () => app(PembayaranService::class)->bayar($tagihan, $metode, '10000', $kasir))
        ->toThrow(InvalidArgumentException::class)
        ->and(Pembayaran::count())->toBe(0)
        ->and($tagihan->fresh()->status)->toBe('belum_bayar');
});

test('pembayaran farmasi diterima setelah semua resep diserahkan atau batal', function () {
    [$kunjungan, $pemeriksaan, $kasir] = buatKunjunganPembayaran();
    buatShiftPembayaran($kasir);
    $tagihan = buatTagihanPembayaran($kunjungan);
    $metode = buatMetodePembayaran();
    Resep::factory()->create([
        'pemeriksaan_id' => $pemeriksaan->id,
        'dokter_id' => $pemeriksaan->dokter_id,
        'status' => 'diserahkan',
    ]);
    Resep::factory()->create([
        'pemeriksaan_id' => $pemeriksaan->id,
        'dokter_id' => $pemeriksaan->dokter_id,
        'status' => 'batal',
    ]);

    $pembayaran = app(PembayaranService::class)->bayar($tagihan, $metode, $tagihan->total, $kasir);

    expect($pembayaran->fresh()->tagihan->status)->toBe('lunas');
});

test('pembayaran farmasi diterima bila semua resep batal dan kunjungan tanpa resep tetap bisa dibayar', function () {
    [$kunjungan, $pemeriksaan, $kasir] = buatKunjunganPembayaran();
    buatShiftPembayaran($kasir);
    $tagihan = buatTagihanPembayaran($kunjungan);
    $metode = buatMetodePembayaran();
    Resep::factory()->create([
        'pemeriksaan_id' => $pemeriksaan->id,
        'dokter_id' => $pemeriksaan->dokter_id,
        'status' => 'batal',
    ]);

    app(PembayaranService::class)->bayar($tagihan, $metode, $tagihan->total, $kasir);

    expect($tagihan->fresh()->status)->toBe('lunas');

    $kunjunganKedua = Kunjungan::factory()->create([
        'jenis_kunjungan' => 'poli',
        'status' => 'farmasi',
        'dibuat_oleh' => $kasir->id,
    ]);
    $tagihanKedua = buatTagihanPembayaran($kunjunganKedua);

    app(PembayaranService::class)->bayar($tagihanKedua, $metode, $tagihanKedua->total, $kasir);

    expect($tagihanKedua->fresh()->status)->toBe('lunas');
});
