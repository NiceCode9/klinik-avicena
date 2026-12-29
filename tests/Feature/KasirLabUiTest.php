<?php

use App\Models\Billing\Pembayaran;
use App\Models\Billing\Shift;
use App\Models\Billing\Tagihan;
use App\Models\Billing\TagihanDetail;
use App\Models\Master\MetodeBayar;
use App\Models\Master\Pasien;
use App\Models\Registrasi\Kunjungan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    buatMenu('dasbor', 'dashboard', 'Dasbor');
    buatMenu('lab.kasir', 'lab-kasir.index', 'Kasir Lab');
});

/**
 * @return array{0: Tagihan, 1: Kunjungan}
 */
function buatTagihanKasirLab(string $jenis = 'lab', string $total = '25000'): array
{
    $pasien = Pasien::factory()->create(['nama_lengkap' => 'Siti Aminah']);
    $kunjungan = Kunjungan::factory()->create([
        'pasien_id' => $pasien->id,
        'jenis_kunjungan' => $jenis === 'lab' ? 'lab_mandiri' : 'poli',
        'status' => match ($jenis) {
            'lab' => 'lab',
            'radiologi' => 'radiologi',
            default => 'farmasi',
        },
    ]);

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
        'komponen' => match ($jenis) {
            'lab' => 'lab',
            'radiologi' => 'radiologi',
            default => 'konsultasi',
        },
        'referensi_tipe' => match ($jenis) {
            'lab' => 'lab_permintaan_detail',
            'radiologi' => 'rad_permintaan_detail',
            default => 'erm_pemeriksaan',
        },
        'referensi_id' => null,
        'deskripsi' => match ($jenis) {
            'lab' => 'Pemeriksaan Lab',
            'radiologi' => 'Pemeriksaan Radiologi',
            default => 'Biaya periksa',
        },
        'jumlah' => '1',
        'harga_satuan' => $total,
        'subtotal' => $total,
    ]);

    return [$tagihan, $kunjungan];
}

function buatShiftKasirLab(User $kasir): Shift
{
    return Shift::create([
        'pengguna_id' => $kasir->id,
        'status' => 'terbuka',
        'dibuka_pada' => now(),
    ]);
}

function buatMetodeKasirLab(string $nama): MetodeBayar
{
    return MetodeBayar::firstOrCreate(['nama' => $nama], ['aktif' => true]);
}

test('petugas lab dapat membuka kasir lab dan hanya melihat tagihan lab', function () {
    $petugas = penggunaDenganIzin(['dasbor', 'lab.kasir']);
    [$tagihanLab] = buatTagihanKasirLab('lab');
    [$tagihanFarmasi] = buatTagihanKasirLab('farmasi');

    $this->actingAs($petugas)
        ->get(route('lab-kasir.index'))
        ->assertOk()
        ->assertSee($tagihanLab->no_tagihan)
        ->assertDontSee($tagihanFarmasi->no_tagihan);
});

test('pembayaran lab tanpa shift ditolak', function () {
    $petugas = penggunaDenganIzin(['dasbor', 'lab.kasir']);
    [$tagihan] = buatTagihanKasirLab('lab');
    $metode = buatMetodeKasirLab('Tunai');

    $this->actingAs($petugas)
        ->from(route('lab-kasir.bayar.form', $tagihan))
        ->post(route('lab-kasir.bayar', $tagihan), [
            'metode_bayar_id' => $metode->id,
            'jumlah' => '25000',
        ])
        ->assertRedirect(route('lab-kasir.bayar.form', $tagihan))
        ->assertSessionHasErrors('bayar');

    expect(Pembayaran::count())->toBe(0);
});

test('pembayaran transfer lab menyimpan bank dan pengirim', function () {
    $petugas = penggunaDenganIzin(['dasbor', 'lab.kasir']);
    buatShiftKasirLab($petugas);
    [$tagihan] = buatTagihanKasirLab('lab');
    $transfer = buatMetodeKasirLab('Transfer Bank');

    $this->actingAs($petugas)
        ->post(route('lab-kasir.bayar', $tagihan), [
            'metode_bayar_id' => $transfer->id,
            'jumlah' => '25000',
            'nama_bank' => 'Mandiri',
            'nama_pengirim' => 'Siti',
            'no_referensi' => 'TRX-LAB-1',
        ])
        ->assertRedirect();

    $pembayaran = Pembayaran::sole();

    expect($pembayaran->nama_bank)->toBe('Mandiri')
        ->and($pembayaran->nama_pengirim)->toBe('Siti')
        ->and($pembayaran->no_referensi)->toBe('TRX-LAB-1')
        ->and($tagihan->fresh()->status)->toBe('lunas');
});

test('kwitansi lab memuat data pasien dan total', function () {
    $petugas = penggunaDenganIzin(['dasbor', 'lab.kasir']);
    buatShiftKasirLab($petugas);
    [$tagihan] = buatTagihanKasirLab('lab', '25000');
    $tunai = buatMetodeKasirLab('Tunai');

    $this->actingAs($petugas)->post(route('lab-kasir.bayar', $tagihan), [
        'metode_bayar_id' => $tunai->id,
        'jumlah' => '25000',
    ]);

    $pembayaran = Pembayaran::sole();

    $this->actingAs($petugas)
        ->get(route('lab-kasir.kwitansi', $pembayaran))
        ->assertOk()
        ->assertSee($tagihan->no_tagihan)
        ->assertSee('Siti Aminah')
        ->assertSee('Tunai')
        ->assertSee(number_format(25000, 0, ',', '.'));
});

test('kasir lab hanya lihat tidak dapat membayar', function () {
    $hanyaLihat = penggunaHanyaLihat('lab.kasir');
    [$tagihan] = buatTagihanKasirLab('lab');
    $metode = buatMetodeKasirLab('Tunai');

    $this->actingAs($hanyaLihat)->get(route('lab-kasir.index'))->assertOk();
    $this->actingAs($hanyaLihat)->get(route('lab-kasir.bayar.form', $tagihan))->assertForbidden();
    $this->actingAs($hanyaLihat)->post(route('lab-kasir.bayar', $tagihan), [
        'metode_bayar_id' => $metode->id,
        'jumlah' => '25000',
    ])->assertForbidden();
});

test('kwitansi farmasi tidak dapat dibuka dari kasir lab', function () {
    $petugas = penggunaDenganIzin(['dasbor', 'lab.kasir']);
    [$tagihanFarmasi] = buatTagihanKasirLab('farmasi', '50000');
    $tunai = buatMetodeKasirLab('Tunai');

    $pembayaran = Pembayaran::create([
        'tagihan_id' => $tagihanFarmasi->id,
        'metode_bayar_id' => $tunai->id,
        'shift_id' => null,
        'kasir_id' => $petugas->id,
        'jumlah_bayar' => '50000',
        'kembalian' => '0',
        'dibayar_pada' => now(),
    ]);

    $this->actingAs($petugas)
        ->get(route('lab-kasir.kwitansi', $pembayaran))
        ->assertNotFound();
});

test('buka dan tutup shift kasir lab mengubah status', function () {
    $petugas = penggunaDenganIzin(['dasbor', 'lab.kasir']);

    $this->actingAs($petugas)
        ->from(route('lab-kasir.index'))
        ->post(route('lab-kasir.buka-shift'))
        ->assertRedirect(route('lab-kasir.index'));

    expect(Shift::where('pengguna_id', $petugas->id)->where('status', 'terbuka')->exists())->toBeTrue();

    $this->actingAs($petugas)
        ->from(route('lab-kasir.index'))
        ->post(route('lab-kasir.tutup-shift'))
        ->assertRedirect(route('lab-kasir.index'));

    expect(Shift::where('pengguna_id', $petugas->id)->where('status', 'terbuka')->exists())->toBeFalse();
});

test('kasir lab menampilkan dan membayar tagihan radiologi', function () {
    $petugas = penggunaDenganIzin(['dasbor', 'lab.kasir']);
    buatShiftKasirLab($petugas);
    [$tagihanRad] = buatTagihanKasirLab('radiologi', '85000');
    [$tagihanFarmasi] = buatTagihanKasirLab('farmasi', '50000');
    $tunai = buatMetodeKasirLab('Tunai');

    $this->actingAs($petugas)
        ->get(route('lab-kasir.index'))
        ->assertOk()
        ->assertSee($tagihanRad->no_tagihan)
        ->assertDontSee($tagihanFarmasi->no_tagihan);

    $this->actingAs($petugas)
        ->post(route('lab-kasir.bayar', $tagihanRad), [
            'metode_bayar_id' => $tunai->id,
            'jumlah' => '85000',
        ])
        ->assertRedirect();

    expect($tagihanRad->fresh()->status)->toBe('lunas');

    $pembayaran = Pembayaran::sole();

    $this->actingAs($petugas)
        ->get(route('lab-kasir.kwitansi', $pembayaran))
        ->assertOk()
        ->assertSee($tagihanRad->no_tagihan)
        ->assertSee('Siti Aminah');
});

test('form bayar farmasi dari kasir lab ditolak 404', function () {
    $petugas = penggunaDenganIzin(['dasbor', 'lab.kasir']);
    [$tagihanFarmasi] = buatTagihanKasirLab('farmasi', '50000');

    $this->actingAs($petugas)
        ->get(route('lab-kasir.bayar.form', $tagihanFarmasi))
        ->assertNotFound();
});

test('petugas lab dapat membatalkan tagihan lab', function () {
    $petugas = penggunaDenganIzin(['dasbor', 'lab.kasir']);
    [$tagihan, $kunjungan] = buatTagihanKasirLab('lab');

    $this->actingAs($petugas)
        ->post(route('lab-kasir.batalkan', $tagihan), ['alasan' => 'Pasien tidak kembali'])
        ->assertRedirect(route('lab-kasir.index'));

    expect($tagihan->fresh()->status)->toBe('batal')
        ->and($kunjungan->fresh()->status)->toBe('selesai');
});
