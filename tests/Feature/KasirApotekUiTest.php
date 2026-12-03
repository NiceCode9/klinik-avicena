<?php

use App\Models\Billing\Pembayaran;
use App\Models\Billing\Shift;
use App\Models\Billing\Tagihan;
use App\Models\Billing\TagihanDetail;
use App\Models\Erm\Pemeriksaan;
use App\Models\Master\Dokter;
use App\Models\Master\MetodeBayar;
use App\Models\Master\Pasien;
use App\Models\Master\Poli;
use App\Models\Registrasi\Kunjungan;
use App\Models\User;
use App\Services\Registrasi\StatusKunjunganService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    buatMenu('dasbor', 'dashboard', 'Dasbor');
    buatMenu('apotek.kasir', 'apotek-kasir.index', 'Kasir Apotek');
});

/**
 * @return array{0: Tagihan, 1: Kunjungan, 2: ?Pemeriksaan}
 */
function buatTagihanKasirApotek(string $jenis = 'farmasi', string $total = '50000'): array
{
    $pasien = Pasien::factory()->create(['nama_lengkap' => 'Budi Santoso']);
    $poli = Poli::factory()->create();
    $dokter = Dokter::factory()->create(['nama' => 'dr. Andi', 'poli_id' => $poli->id]);
    $kunjungan = Kunjungan::factory()->create([
        'pasien_id' => $pasien->id,
        'jenis_kunjungan' => $jenis === 'lab' ? 'lab_mandiri' : 'poli',
        'status' => $jenis === 'lab' ? 'lab' : 'farmasi',
    ]);

    $pemeriksaan = null;

    if ($jenis !== 'lab') {
        $pemeriksaan = Pemeriksaan::factory()->create([
            'kunjungan_id' => $kunjungan->id,
            'poli_id' => $poli->id,
            'dokter_id' => $dokter->id,
            'tarif_konsultasi' => $total,
        ]);
    }

    $tagihan = Tagihan::create([
        'no_tagihan' => 'TG-'.fake()->unique()->numerify('######'),
        'kunjungan_id' => $kunjungan->id,
        'jenis' => $jenis,
        'subtotal' => $total,
        'diskon' => '0',
        'total' => $total,
        'status' => 'belum_bayar',
    ]);

    TagihanDetail::create([
        'tagihan_id' => $tagihan->id,
        'komponen' => $jenis === 'lab' ? 'lab' : 'konsultasi',
        'referensi_tipe' => $jenis === 'lab' ? 'lab_permintaan_detail' : 'erm_pemeriksaan',
        'referensi_id' => $pemeriksaan?->id,
        'deskripsi' => $jenis === 'lab' ? 'Pemeriksaan Lab' : 'Biaya periksa',
        'jumlah' => '1',
        'harga_satuan' => $total,
        'subtotal' => $total,
    ]);

    return [$tagihan, $kunjungan, $pemeriksaan];
}

function buatShiftKasirApotek(User $kasir): Shift
{
    return Shift::create([
        'pengguna_id' => $kasir->id,
        'status' => 'terbuka',
        'dibuka_pada' => now(),
    ]);
}

function buatMetodeKasirApotek(string $nama): MetodeBayar
{
    return MetodeBayar::firstOrCreate(['nama' => $nama], ['aktif' => true]);
}

test('apoteker dapat membuka kasir apotek dan hanya melihat tagihan farmasi', function () {
    $apoteker = penggunaDenganIzin(['dasbor', 'apotek.kasir']);
    [$tagihanFarmasi] = buatTagihanKasirApotek('farmasi');
    [$tagihanLab] = buatTagihanKasirApotek('lab', '25000');

    $this->actingAs($apoteker)
        ->get(route('apotek-kasir.index'))
        ->assertOk()
        ->assertSee($tagihanFarmasi->no_tagihan)
        ->assertDontSee($tagihanLab->no_tagihan);
});

test('pembayaran tanpa shift ditolak', function () {
    $apoteker = penggunaDenganIzin(['dasbor', 'apotek.kasir']);
    [$tagihan] = buatTagihanKasirApotek();
    $metode = buatMetodeKasirApotek('Tunai');

    $this->actingAs($apoteker)
        ->from(route('apotek-kasir.bayar.form', $tagihan))
        ->post(route('apotek-kasir.bayar', $tagihan), [
            'metode_bayar_id' => $metode->id,
            'jumlah' => '50000',
        ])
        ->assertRedirect(route('apotek-kasir.bayar.form', $tagihan))
        ->assertSessionHasErrors('bayar');

    expect(Pembayaran::count())->toBe(0);
});

test('transfer tanpa bank atau pengirim ditolak', function () {
    $apoteker = penggunaDenganIzin(['dasbor', 'apotek.kasir']);
    buatShiftKasirApotek($apoteker);
    [$tagihan] = buatTagihanKasirApotek();
    $transfer = buatMetodeKasirApotek('Transfer Bank');

    $this->actingAs($apoteker)
        ->from(route('apotek-kasir.bayar.form', $tagihan))
        ->post(route('apotek-kasir.bayar', $tagihan), [
            'metode_bayar_id' => $transfer->id,
            'jumlah' => '50000',
        ])
        ->assertRedirect(route('apotek-kasir.bayar.form', $tagihan))
        ->assertSessionHasErrors('bayar');

    expect(Pembayaran::count())->toBe(0);

    $this->actingAs($apoteker)
        ->post(route('apotek-kasir.bayar', $tagihan), [
            'metode_bayar_id' => $transfer->id,
            'jumlah' => '50000',
            'nama_bank' => 'BCA',
            'nama_pengirim' => 'Budi',
            'no_referensi' => 'TRX-1',
        ])
        ->assertRedirect();

    $pembayaran = Pembayaran::sole();

    expect($pembayaran->nama_bank)->toBe('BCA')
        ->and($pembayaran->nama_pengirim)->toBe('Budi')
        ->and($pembayaran->no_referensi)->toBe('TRX-1');
});

test('pembayaran tunai membuat kwitansi dengan data benar', function () {
    $apoteker = penggunaDenganIzin(['dasbor', 'apotek.kasir']);
    buatShiftKasirApotek($apoteker);
    [$tagihan] = buatTagihanKasirApotek('farmasi', '50000');
    $tunai = buatMetodeKasirApotek('Tunai');

    $respons = $this->actingAs($apoteker)->post(route('apotek-kasir.bayar', $tagihan), [
        'metode_bayar_id' => $tunai->id,
        'jumlah' => '60000',
    ]);

    $pembayaran = Pembayaran::sole();
    $respons->assertRedirect(route('apotek-kasir.kwitansi', $pembayaran));

    $this->actingAs($apoteker)
        ->get(route('apotek-kasir.kwitansi', $pembayaran))
        ->assertOk()
        ->assertSee($tagihan->no_tagihan)
        ->assertSee('Budi Santoso')
        ->assertSee('Tunai')
        ->assertSee(number_format(50000, 0, ',', '.'))
        ->assertSee(number_format(10000, 0, ',', '.'))
        ->assertSee('Kembalian');
});

test('kasir hanya lihat tidak dapat membayar', function () {
    $hanyaLihat = penggunaHanyaLihat('apotek.kasir');
    [$tagihan] = buatTagihanKasirApotek();
    $metode = buatMetodeKasirApotek('Tunai');

    $this->actingAs($hanyaLihat)->get(route('apotek-kasir.index'))->assertOk();
    $this->actingAs($hanyaLihat)->get(route('apotek-kasir.bayar.form', $tagihan))->assertForbidden();
    $this->actingAs($hanyaLihat)->post(route('apotek-kasir.bayar', $tagihan), [
        'metode_bayar_id' => $metode->id,
        'jumlah' => '50000',
    ])->assertForbidden();
});

test('buka dan tutup shift mengubah status', function () {
    $apoteker = penggunaDenganIzin(['dasbor', 'apotek.kasir']);

    $this->actingAs($apoteker)
        ->get(route('apotek-kasir.index'))
        ->assertOk()
        ->assertSee('Buka Shift');

    $this->actingAs($apoteker)
        ->from(route('apotek-kasir.index'))
        ->post(route('apotek-kasir.buka-shift'))
        ->assertRedirect(route('apotek-kasir.index'))
        ->assertSessionHasNoErrors();

    expect(Shift::where('pengguna_id', $apoteker->id)->where('status', 'terbuka')->exists())->toBeTrue();

    $this->actingAs($apoteker)
        ->from(route('apotek-kasir.index'))
        ->post(route('apotek-kasir.tutup-shift'))
        ->assertRedirect(route('apotek-kasir.index'));

    expect(Shift::where('pengguna_id', $apoteker->id)->where('status', 'terbuka')->exists())->toBeFalse();
});

test('ringkasan setoran dokter tampil di halaman kasir', function () {
    $apoteker = penggunaDenganIzin(['dasbor', 'apotek.kasir']);
    $shift = buatShiftKasirApotek($apoteker);
    [$tagihan] = buatTagihanKasirApotek('farmasi', '50000');
    $tunai = buatMetodeKasirApotek('Tunai');

    Pembayaran::create([
        'tagihan_id' => $tagihan->id,
        'metode_bayar_id' => $tunai->id,
        'shift_id' => $shift->id,
        'kasir_id' => $apoteker->id,
        'jumlah_bayar' => '50000',
        'kembalian' => '0',
        'dibayar_pada' => now(),
    ]);
    $tagihan->update(['status' => 'lunas']);

    $this->actingAs($apoteker)
        ->get(route('apotek-kasir.index'))
        ->assertOk()
        ->assertSee('dr. Andi')
        ->assertSee(number_format(50000, 0, ',', '.'));
});

test('kwitansi lab tidak dapat dibuka dari kasir apotek', function () {
    $apoteker = penggunaDenganIzin(['dasbor', 'apotek.kasir']);
    [$tagihanLab] = buatTagihanKasirApotek('lab', '25000');
    $tunai = buatMetodeKasirApotek('Tunai');

    $pembayaran = Pembayaran::create([
        'tagihan_id' => $tagihanLab->id,
        'metode_bayar_id' => $tunai->id,
        'shift_id' => null,
        'kasir_id' => $apoteker->id,
        'jumlah_bayar' => '25000',
        'kembalian' => '0',
        'dibayar_pada' => now(),
    ]);

    $this->actingAs($apoteker)
        ->get(route('apotek-kasir.kwitansi', $pembayaran))
        ->assertNotFound();
});

test('kasir apotek dapat membatalkan tagihan belum bayar', function () {
    $admin = penggunaDenganIzin(['dasbor', 'apotek.kasir']);
    [$tagihan, $kunjungan] = buatTagihanKasirApotek();

    $this->actingAs($admin)
        ->get(route('apotek-kasir.batalkan.form', $tagihan))
        ->assertOk()
        ->assertSee($tagihan->no_tagihan);

    $this->actingAs($admin)
        ->post(route('apotek-kasir.batalkan', $tagihan), ['alasan' => 'Pasien tidak kembali'])
        ->assertRedirect(route('apotek-kasir.index'));

    expect($tagihan->fresh()->status)->toBe('batal')
        ->and($kunjungan->fresh()->status)->toBe('selesai');
});

test('pembatalan tanpa izin hapus ditolak', function () {
    $hanyaLihat = penggunaHanyaLihat('apotek.kasir');
    [$tagihan] = buatTagihanKasirApotek();

    $this->actingAs($hanyaLihat)
        ->get(route('apotek-kasir.batalkan.form', $tagihan))
        ->assertForbidden();

    $this->actingAs($hanyaLihat)
        ->post(route('apotek-kasir.batalkan', $tagihan), ['alasan' => 'Tidak dibayar'])
        ->assertForbidden();

    expect($tagihan->fresh()->status)->toBe('belum_bayar');
});

test('pembatalan tagihan lunas ditolak', function () {
    $admin = penggunaDenganIzin(['dasbor', 'apotek.kasir']);
    [$tagihan] = buatTagihanKasirApotek();
    $tagihan->update(['status' => 'lunas']);

    $this->actingAs($admin)
        ->post(route('apotek-kasir.batalkan', $tagihan), ['alasan' => 'Tidak dibayar'])
        ->assertForbidden();

    expect($tagihan->fresh()->status)->toBe('lunas');
});

test('pembatalan dengan pembayaran sebagian ditolak', function () {
    $admin = penggunaDenganIzin(['dasbor', 'apotek.kasir']);
    [$tagihan] = buatTagihanKasirApotek();
    $tunai = buatMetodeKasirApotek('Tunai');

    Pembayaran::create([
        'tagihan_id' => $tagihan->id,
        'metode_bayar_id' => $tunai->id,
        'kasir_id' => $admin->id,
        'jumlah_bayar' => '10000',
        'kembalian' => '0',
        'dibayar_pada' => now(),
    ]);

    $this->actingAs($admin)
        ->from(route('apotek-kasir.index'))
        ->post(route('apotek-kasir.batalkan', $tagihan), ['alasan' => 'Tidak dibayar'])
        ->assertRedirect(route('apotek-kasir.index'))
        ->assertSessionHasErrors('batalkan');

    expect($tagihan->fresh()->status)->toBe('belum_bayar');
});

test('form pembatalan tagihan berpembayaran dialihkan', function () {
    $admin = penggunaDenganIzin(['dasbor', 'apotek.kasir']);
    [$tagihan] = buatTagihanKasirApotek();
    $tunai = buatMetodeKasirApotek('Tunai');

    Pembayaran::create([
        'tagihan_id' => $tagihan->id,
        'metode_bayar_id' => $tunai->id,
        'kasir_id' => $admin->id,
        'jumlah_bayar' => '10000',
        'kembalian' => '0',
        'dibayar_pada' => now(),
    ]);

    $this->actingAs($admin)
        ->get(route('apotek-kasir.batalkan.form', $tagihan))
        ->assertRedirect(route('apotek-kasir.index'))
        ->assertSessionHasErrors('batalkan');
});

test('tagihan batal hilang dari daftar kasir dan tidak dapat dibayar', function () {
    $admin = penggunaDenganIzin(['dasbor', 'apotek.kasir']);
    [$tagihan] = buatTagihanKasirApotek();
    $tunai = buatMetodeKasirApotek('Tunai');

    $this->actingAs($admin)
        ->post(route('apotek-kasir.batalkan', $tagihan), ['alasan' => 'Pasien tidak kembali']);

    $this->actingAs($admin)
        ->get(route('apotek-kasir.index'))
        ->assertOk()
        ->assertDontSee($tagihan->no_tagihan);

    $this->actingAs($admin)
        ->post(route('apotek-kasir.bayar', $tagihan), [
            'metode_bayar_id' => $tunai->id,
            'jumlah' => '50000',
        ])
        ->assertForbidden();
});

test('pembatalan dan sinkron kunjungan gagal bersama', function () {
    $admin = penggunaDenganIzin(['dasbor', 'apotek.kasir']);
    [$tagihan] = buatTagihanKasirApotek();

    $this->partialMock(StatusKunjunganService::class, function (MockInterface $mock) {
        $mock->shouldReceive('sinkron')->andThrow(new RuntimeException('sinkron gagal'));
    });

    $this->actingAs($admin)
        ->post(route('apotek-kasir.batalkan', $tagihan), ['alasan' => 'Pasien tidak kembali'])
        ->assertServerError();

    expect($tagihan->fresh()->status)->toBe('belum_bayar');
});
