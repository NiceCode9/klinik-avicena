<?php

use App\Models\Apotek\PenjualanUmum;
use App\Models\Billing\Pembayaran;
use App\Models\Billing\Tagihan;
use App\Models\Billing\TagihanDetail;
use App\Models\Erm\Pemeriksaan;
use App\Models\Lab\Permintaan;
use App\Models\Lab\PermintaanDetail;
use App\Models\Master\Dokter;
use App\Models\Master\MetodeBayar;
use App\Models\Master\Pasien;
use App\Models\Master\PemeriksaanLab;
use App\Models\Master\Poli;
use App\Models\Registrasi\Kunjungan;
use App\Models\Sys\Pengaturan;
use App\Models\User;
use App\Services\Billing\TagihanService;
use App\Services\Erm\Exceptions\DataTerkunciException;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * @return array{0: Kunjungan, 1: Pemeriksaan, 2: User}
 */
function buatKunjunganTagihan(float $tarif = 75000): array
{
    $poli = Poli::factory()->create(['kode' => 'INT', 'nama' => 'Poli Penyakit Dalam', 'aktif' => true]);
    $pasien = Pasien::factory()->create();
    $dokter = Dokter::factory()->create(['poli_id' => $poli->id, 'tarif_konsultasi' => $tarif]);
    $user = User::factory()->create();
    $kunjungan = Kunjungan::factory()->create([
        'pasien_id' => $pasien->id,
        'jenis_kunjungan' => 'poli',
        'status' => 'diperiksa',
        'dibuat_oleh' => $user->id,
    ]);
    $pemeriksaan = Pemeriksaan::factory()->create([
        'kunjungan_id' => $kunjungan->id,
        'poli_id' => $poli->id,
        'dokter_id' => $dokter->id,
        'tarif_konsultasi' => $tarif,
    ]);

    return [$kunjungan, $pemeriksaan, $user];
}

function buatPermintaanLabTagihan(Kunjungan $kunjungan, array $tarif = [30000, 15000], bool $dikunci = true): Permintaan
{
    $permintaan = Permintaan::factory()->for($kunjungan)->create(['dikunci' => $dikunci]);

    foreach ($tarif as $indeks => $nilai) {
        $lab = PemeriksaanLab::create([
            'kode' => 'L'.fake()->unique()->numerify('#####').$indeks,
            'nama' => 'Pemeriksaan '.$indeks,
            'tarif' => $nilai,
            'aktif' => true,
        ]);
        PermintaanDetail::create([
            'permintaan_id' => $permintaan->id,
            'pemeriksaan_lab_id' => $lab->id,
            'tarif' => $nilai,
        ]);
    }

    return $permintaan;
}

test('susunFarmasi tanpa resep tetap membuat konsultasi dan biaya tambahan tepat satu baris', function () {
    Pengaturan::create(['kunci' => 'uang_kopi', 'nilai' => '5000']);
    Pengaturan::create(['kunci' => 'simpanan_default', 'nilai' => '10000']);
    [$kunjungan] = buatKunjunganTagihan(75000);

    $tagihan = app(TagihanService::class)->susunFarmasi($kunjungan);

    expect($tagihan->jenis)->toBe('farmasi')
        ->and($tagihan->tagihanDetail()->where('komponen', 'konsultasi')->count())->toBe(1)
        ->and($tagihan->tagihanDetail()->where('komponen', 'uang_kopi')->count())->toBe(1)
        ->and($tagihan->tagihanDetail()->where('komponen', 'simpanan')->count())->toBe(1)
        ->and((string) $tagihan->total)->toBe('90000.00');
});

test('susunFarmasi idempoten saat dipanggil berulang', function () {
    [$kunjungan] = buatKunjunganTagihan(50000);

    $pertama = app(TagihanService::class)->susunFarmasi($kunjungan);
    $idAwal = $pertama->tagihanDetail()->pluck('id')->sort()->values()->all();
    $kedua = app(TagihanService::class)->susunFarmasi($kunjungan);

    expect($kedua->id)->toBe($pertama->id)
        ->and($kedua->tagihanDetail()->pluck('id')->sort()->values()->all())->toBe($idAwal)
        ->and(Tagihan::where('kunjungan_id', $kunjungan->id)->where('jenis', 'farmasi')->count())->toBe(1);
});

test('susunFarmasi memakai tarif konsultasi snapshot pemeriksaan', function () {
    [$kunjungan, $pemeriksaan] = buatKunjunganTagihan(50000);
    $pemeriksaan->dokter->update(['tarif_konsultasi' => 90000]);

    $tagihan = app(TagihanService::class)->susunFarmasi($kunjungan);
    $konsultasi = $tagihan->tagihanDetail()->where('komponen', 'konsultasi')->first();

    expect((string) $konsultasi->harga_satuan)->toBe('50000.00');
});

test('tagihan farmasi lunas tidak bisa disusun ulang', function () {
    [$kunjungan] = buatKunjunganTagihan();
    $tagihan = app(TagihanService::class)->susunFarmasi($kunjungan);
    $tagihan->update(['status' => 'lunas']);

    expect(fn () => app(TagihanService::class)->susunFarmasi($kunjungan))
        ->toThrow(DataTerkunciException::class);
});

test('susunFarmasi penjualan umum membuat tagihan farmasi tanpa biaya poli', function () {
    $penjualan = PenjualanUmum::create([
        'no_penjualan' => 'PJ-0001',
        'tanggal' => today(),
        'status' => 'menunggu_bayar',
    ]);

    $tagihan = app(TagihanService::class)->susunFarmasi($penjualan);

    expect($tagihan->penjualan_umum_id)->toBe($penjualan->id)
        ->and($tagihan->kunjungan_id)->toBeNull()
        ->and($tagihan->jenis)->toBe('farmasi')
        ->and($tagihan->tagihanDetail()->count())->toBe(0);
});

test('susunFarmasi menolak kunjungan non-poli', function () {
    [$kunjungan] = buatKunjunganTagihan();
    $kunjungan->update(['jenis_kunjungan' => 'lab_mandiri']);

    expect(fn () => app(TagihanService::class)->susunFarmasi($kunjungan))
        ->toThrow(InvalidArgumentException::class);

    expect(Tagihan::where('kunjungan_id', $kunjungan->id)->exists())->toBeFalse();
});

test('susunFarmasi ulang tidak menghapus baris obat yang ditambahkan layanan apotek', function () {
    [$kunjungan] = buatKunjunganTagihan(75000);
    $tagihan = app(TagihanService::class)->susunFarmasi($kunjungan);
    app(TagihanService::class)->tambahDetail($tagihan, [
        'komponen' => 'obat',
        'referensi_tipe' => 'erm_resep_item',
        'referensi_id' => 1,
        'deskripsi' => 'Paracetamol',
        'harga_satuan' => '12000',
    ]);

    app(TagihanService::class)->susunFarmasi($kunjungan);

    expect($tagihan->tagihanDetail()->where('komponen', 'obat')->count())->toBe(1)
        ->and((string) $tagihan->refresh()->total)->toBe('87000.00');
});

test('susunFarmasi membuang konsultasi yang menunjuk pemeriksaan lama', function () {
    [$kunjungan, $pemeriksaanLama] = buatKunjunganTagihan(50000);
    $tagihan = app(TagihanService::class)->susunFarmasi($kunjungan);

    $pemeriksaanBaru = Pemeriksaan::factory()->create([
        'kunjungan_id' => $kunjungan->id,
        'poli_id' => $pemeriksaanLama->poli_id,
        'dokter_id' => $pemeriksaanLama->dokter_id,
        'tarif_konsultasi' => 60000,
    ]);

    app(TagihanService::class)->susunFarmasi($kunjungan);

    $konsultasi = $tagihan->tagihanDetail()->where('komponen', 'konsultasi')->get();

    expect($konsultasi)->toHaveCount(1)
        ->and($konsultasi->first()->referensi_id)->toBe($pemeriksaanBaru->id)
        ->and((string) $konsultasi->first()->harga_satuan)->toBe('60000.00');
});

test('uang kopi tetap memakai snapshot pengaturan saat tagihan pertama dibentuk', function () {
    Pengaturan::create(['kunci' => 'uang_kopi', 'nilai' => '5000']);
    [$kunjungan] = buatKunjunganTagihan(50000);
    $tagihan = app(TagihanService::class)->susunFarmasi($kunjungan);

    Pengaturan::where('kunci', 'uang_kopi')->update(['nilai' => '7000']);
    app(TagihanService::class)->susunFarmasi($kunjungan);

    expect((string) $tagihan->tagihanDetail()->where('komponen', 'uang_kopi')->first()->harga_satuan)->toBe('5000.00');
});

test('susunLab membuat rincian dari snapshot tarif permintaan', function () {
    [$kunjungan] = buatKunjunganTagihan();
    buatPermintaanLabTagihan($kunjungan, [30000, 15000]);

    $tagihan = app(TagihanService::class)->susunLab($kunjungan);

    expect($tagihan)->not->toBeNull()
        ->and($tagihan->jenis)->toBe('lab')
        ->and($tagihan->tagihanDetail()->count())->toBe(2)
        ->and((string) $tagihan->total)->toBe('45000.00');
});

test('susunLab idempoten saat dipanggil berulang', function () {
    [$kunjungan] = buatKunjunganTagihan();
    buatPermintaanLabTagihan($kunjungan, [20000]);

    $pertama = app(TagihanService::class)->susunLab($kunjungan);
    $idAwal = $pertama->tagihanDetail()->pluck('id')->all();
    $kedua = app(TagihanService::class)->susunLab($kunjungan);

    expect($kedua->id)->toBe($pertama->id)
        ->and($kedua->tagihanDetail()->pluck('id')->all())->toBe($idAwal)
        ->and(Tagihan::where('kunjungan_id', $kunjungan->id)->where('jenis', 'lab')->count())->toBe(1);
});

test('susunLab menunggu semua permintaan lab terkunci', function () {
    [$kunjungan] = buatKunjunganTagihan();
    buatPermintaanLabTagihan($kunjungan, [10000], false);

    expect(app(TagihanService::class)->susunLab($kunjungan))->toBeNull()
        ->and(Tagihan::where('kunjungan_id', $kunjungan->id)->where('jenis', 'lab')->exists())->toBeFalse();
});

test('tagihan lab lunas tidak bisa disusun ulang', function () {
    [$kunjungan] = buatKunjunganTagihan();
    buatPermintaanLabTagihan($kunjungan, [20000]);
    $tagihan = app(TagihanService::class)->susunLab($kunjungan);
    $tagihan->update(['status' => 'lunas']);

    expect(fn () => app(TagihanService::class)->susunLab($kunjungan))
        ->toThrow(DataTerkunciException::class);
});

test('susunLab menghapus baris lab dari permintaan yang dibatalkan selama tagihan belum lunas', function () {
    [$kunjungan] = buatKunjunganTagihan();
    buatPermintaanLabTagihan($kunjungan, [20000]);
    $dibatalkan = buatPermintaanLabTagihan($kunjungan, [15000]);

    $tagihan = app(TagihanService::class)->susunLab($kunjungan);
    expect((string) $tagihan->total)->toBe('35000.00');

    $dibatalkan->update(['status' => 'batal']);

    $tagihan = app(TagihanService::class)->susunLab($kunjungan);

    expect($tagihan->tagihanDetail()->count())->toBe(1)
        ->and((string) $tagihan->total)->toBe('20000.00');
});

test('susunLab membersihkan baris batal walau ada permintaan lain yang belum terkunci', function () {
    [$kunjungan] = buatKunjunganTagihan();
    buatPermintaanLabTagihan($kunjungan, [20000]);
    $dibatalkan = buatPermintaanLabTagihan($kunjungan, [15000]);
    $tagihan = app(TagihanService::class)->susunLab($kunjungan);

    expect((string) $tagihan->total)->toBe('35000.00');

    $dibatalkan->update(['status' => 'batal']);
    buatPermintaanLabTagihan($kunjungan, [10000], false);

    expect(app(TagihanService::class)->susunLab($kunjungan))->toBeNull()
        ->and($tagihan->fresh()->tagihanDetail()->count())->toBe(1)
        ->and((string) $tagihan->fresh()->total)->toBe('20000.00');
});

test('susunLab menghapus tagihan lab yang belum lunas saat semua permintaan dibatalkan', function () {
    [$kunjungan] = buatKunjunganTagihan();
    $permintaan = buatPermintaanLabTagihan($kunjungan, [20000]);
    app(TagihanService::class)->susunLab($kunjungan);

    $permintaan->update(['status' => 'batal']);

    expect(app(TagihanService::class)->susunLab($kunjungan))->toBeNull()
        ->and(Tagihan::where('kunjungan_id', $kunjungan->id)->where('jenis', 'lab')->exists())->toBeFalse()
        ->and(TagihanDetail::where('komponen', 'lab')->exists())->toBeFalse();
});

test('susunLab tidak menghapus baris lab saat tagihan lab sudah lunas', function () {
    [$kunjungan] = buatKunjunganTagihan();
    buatPermintaanLabTagihan($kunjungan, [20000]);
    $dibatalkan = buatPermintaanLabTagihan($kunjungan, [15000]);
    $tagihan = app(TagihanService::class)->susunLab($kunjungan);
    $dibatalkan->update(['status' => 'batal']);
    $tagihan->update(['status' => 'lunas']);

    expect(fn () => app(TagihanService::class)->susunLab($kunjungan))
        ->toThrow(DataTerkunciException::class)
        ->and($tagihan->tagihanDetail()->count())->toBe(2);
});

test('satu kunjungan memiliki satu tagihan farmasi dan satu tagihan lab', function () {
    [$kunjungan] = buatKunjunganTagihan(40000);
    buatPermintaanLabTagihan($kunjungan, [20000]);

    $farmasi = app(TagihanService::class)->susunFarmasi($kunjungan);
    $lab = app(TagihanService::class)->susunLab($kunjungan);

    expect(Tagihan::where('kunjungan_id', $kunjungan->id)->count())->toBe(2)
        ->and($farmasi->id)->not->toBe($lab->id)
        ->and($farmasi->jenis)->toBe('farmasi')
        ->and($lab->jenis)->toBe('lab')
        ->and((string) $farmasi->total)->toBe('40000.00')
        ->and((string) $lab->total)->toBe('20000.00');
});

test('total selalu subtotal dikurangi diskon dengan bcmath', function () {
    Pengaturan::create(['kunci' => 'uang_kopi', 'nilai' => '1500.10']);
    Pengaturan::create(['kunci' => 'simpanan_default', 'nilai' => '2500.20']);
    [$kunjungan] = buatKunjunganTagihan(1000.05);

    $tagihan = app(TagihanService::class)->susunFarmasi($kunjungan);
    $tagihan->update(['diskon' => '500.05']);
    app(TagihanService::class)->tambahDetail($tagihan, [
        'komponen' => 'lainnya',
        'deskripsi' => 'Biaya tambahan',
        'harga_satuan' => '0.10',
    ]);

    $tagihan->refresh();

    expect((string) $tagihan->subtotal)->toBe('5000.45')
        ->and((string) $tagihan->total)->toBe('4500.40');
});

test('tambahDetail memperbarui uang kopi dan simpanan tanpa menggandakan baris', function () {
    Pengaturan::create(['kunci' => 'uang_kopi', 'nilai' => '5000']);
    Pengaturan::create(['kunci' => 'simpanan_default', 'nilai' => '10000']);
    [$kunjungan] = buatKunjunganTagihan(50000);
    $tagihan = app(TagihanService::class)->susunFarmasi($kunjungan);

    app(TagihanService::class)->tambahDetail($tagihan, [
        'komponen' => 'uang_kopi',
        'deskripsi' => 'Uang kopi',
        'harga_satuan' => '7000',
    ]);
    app(TagihanService::class)->tambahDetail($tagihan, [
        'komponen' => 'simpanan',
        'deskripsi' => 'Simpanan',
        'harga_satuan' => '12000',
    ]);

    app(TagihanService::class)->susunFarmasi($kunjungan);

    expect($tagihan->tagihanDetail()->where('komponen', 'uang_kopi')->count())->toBe(1)
        ->and($tagihan->tagihanDetail()->where('komponen', 'simpanan')->count())->toBe(1)
        ->and((string) $tagihan->tagihanDetail()->where('komponen', 'uang_kopi')->first()->harga_satuan)->toBe('7000.00')
        ->and((string) $tagihan->tagihanDetail()->where('komponen', 'simpanan')->first()->harga_satuan)->toBe('12000.00')
        ->and((string) $tagihan->refresh()->total)->toBe('69000.00');
});

test('subtotal detail dibulatkan ke dua desimal untuk jumlah pecahan', function () {
    [$kunjungan] = buatKunjunganTagihan(1000);
    $tagihan = app(TagihanService::class)->susunFarmasi($kunjungan);

    $detail = app(TagihanService::class)->tambahDetail($tagihan, [
        'komponen' => 'lainnya',
        'deskripsi' => 'Biaya pecahan',
        'jumlah' => '1.5',
        'harga_satuan' => '10.01',
    ]);

    expect((string) $detail->subtotal)->toBe('15.02');
});

test('subtotal detail negatif tidak kehilangan satu sen', function () {
    [$kunjungan] = buatKunjunganTagihan(50000);
    $tagihan = app(TagihanService::class)->susunFarmasi($kunjungan);

    $detail = app(TagihanService::class)->tambahDetail($tagihan, [
        'komponen' => 'obat',
        'referensi_tipe' => 'apt_retur_pasien_detail',
        'referensi_id' => 99,
        'deskripsi' => 'Retur obat',
        'jumlah' => '1',
        'harga_satuan' => '-15000',
    ]);

    expect((string) $detail->subtotal)->toBe('-15000.00')
        ->and((string) $tagihan->refresh()->total)->toBe('35000.00');
});

test('tagihan dianggap lunas saat jumlah pembayaran mencapai total', function () {
    [$kunjungan] = buatKunjunganTagihan(75000);
    $tagihan = app(TagihanService::class)->susunFarmasi($kunjungan);
    $metode = MetodeBayar::create(['nama' => 'Tunai', 'aktif' => true]);
    $kasir = User::factory()->create();

    Pembayaran::create([
        'tagihan_id' => $tagihan->id,
        'metode_bayar_id' => $metode->id,
        'jumlah_bayar' => '50000.00',
        'kembalian' => '0',
        'kasir_id' => $kasir->id,
        'dibayar_pada' => now(),
    ]);
    expect(app(TagihanService::class)->lunas($tagihan->refresh()))->toBeFalse();

    Pembayaran::create([
        'tagihan_id' => $tagihan->id,
        'metode_bayar_id' => $metode->id,
        'jumlah_bayar' => '25000.00',
        'kembalian' => '0',
        'kasir_id' => $kasir->id,
        'dibayar_pada' => now(),
    ]);

    expect(app(TagihanService::class)->lunas($tagihan->refresh()))->toBeTrue();
});

test('batalkan menandai tagihan batal dan mencatat log', function () {
    [$kunjungan] = buatKunjunganTagihan(50000);
    $tagihan = app(TagihanService::class)->susunFarmasi($kunjungan);
    $admin = User::factory()->create();
    $total = (string) $tagihan->total;

    $hasil = app(TagihanService::class)->batalkan($tagihan, $admin, 'Pasien tidak kembali');

    expect($hasil->status)->toBe('batal')
        ->and((string) $hasil->total)->toBe($total)
        ->and($hasil->tagihanDetail()->count())->toBeGreaterThan(0);

    $this->assertDatabaseHas('sys_log_aktivitas', [
        'pengguna_id' => $admin->id,
        'aksi' => 'batalkan_tagihan',
        'nama_tabel' => 'bil_tagihan',
        'data_id' => $tagihan->id,
    ]);
});

test('batalkan menolak tagihan lunas', function () {
    [$kunjungan] = buatKunjunganTagihan(50000);
    $tagihan = app(TagihanService::class)->susunFarmasi($kunjungan);
    $tagihan->update(['status' => 'lunas']);

    expect(fn () => app(TagihanService::class)->batalkan($tagihan, User::factory()->create(), 'Tidak dibayar'))
        ->toThrow(DataTerkunciException::class, 'lunas');

    expect($tagihan->fresh()->status)->toBe('lunas');
});

test('batalkan menolak tagihan berpembayaran', function () {
    [$kunjungan] = buatKunjunganTagihan(50000);
    $tagihan = app(TagihanService::class)->susunFarmasi($kunjungan);
    $metode = MetodeBayar::create(['nama' => 'Tunai', 'aktif' => true]);
    $kasir = User::factory()->create();

    Pembayaran::create([
        'tagihan_id' => $tagihan->id,
        'metode_bayar_id' => $metode->id,
        'jumlah_bayar' => '10000.00',
        'kembalian' => '0',
        'kasir_id' => $kasir->id,
        'dibayar_pada' => now(),
    ]);

    expect(fn () => app(TagihanService::class)->batalkan($tagihan, $kasir, 'Tidak dibayar'))
        ->toThrow(InvalidArgumentException::class, 'pembayaran');

    expect($tagihan->fresh()->status)->toBe('belum_bayar');
});

test('batalkan menolak alasan kosong', function () {
    [$kunjungan] = buatKunjunganTagihan(50000);
    $tagihan = app(TagihanService::class)->susunFarmasi($kunjungan);

    expect(fn () => app(TagihanService::class)->batalkan($tagihan, User::factory()->create(), '   '))
        ->toThrow(InvalidArgumentException::class, 'Alasan');

    expect($tagihan->fresh()->status)->toBe('belum_bayar');
});

test('tagihan batal tidak dapat disusun ulang', function () {
    [$kunjungan] = buatKunjunganTagihan(50000);
    $tagihan = app(TagihanService::class)->susunFarmasi($kunjungan);

    app(TagihanService::class)->batalkan($tagihan, User::factory()->create(), 'Pasien tidak kembali');

    expect(fn () => app(TagihanService::class)->susunFarmasi($kunjungan))
        ->toThrow(DataTerkunciException::class, 'dibatalkan');
});

test('batalkan penjualan umum menandai penjualan batal', function () {
    $penjualan = PenjualanUmum::create([
        'no_penjualan' => 'PJ-0002',
        'tanggal' => today(),
        'status' => 'menunggu_bayar',
    ]);
    $tagihan = app(TagihanService::class)->susunFarmasi($penjualan);

    app(TagihanService::class)->batalkan($tagihan, User::factory()->create(), 'Pembeli tidak kembali');

    expect($tagihan->fresh()->status)->toBe('batal')
        ->and($penjualan->fresh()->status)->toBe('batal');
});

test('ringkasan bayar menghitung sudah dibayar dan sisa', function () {
    [$kunjungan] = buatKunjunganTagihan(50000);
    $tagihan = app(TagihanService::class)->susunFarmasi($kunjungan);
    $metode = MetodeBayar::create(['nama' => 'Tunai', 'aktif' => true]);

    Pembayaran::create([
        'tagihan_id' => $tagihan->id,
        'metode_bayar_id' => $metode->id,
        'jumlah_bayar' => '10000',
        'kembalian' => '0',
        'kasir_id' => User::factory()->create()->id,
        'dibayar_pada' => now(),
    ]);

    expect(app(TagihanService::class)->ringkasanBayar($tagihan->refresh()))
        ->toBe(['dibayar' => '10000.00', 'sisa' => '40000.00']);
});
