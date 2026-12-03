<?php

use App\Models\Billing\Pembayaran;
use App\Models\Billing\SetoranDokter;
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
use App\Services\Billing\SetoranDokterService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function buatShiftSetoran(User $kasir): Shift
{
    return Shift::create([
        'pengguna_id' => $kasir->id,
        'status' => 'terbuka',
        'dibuka_pada' => now(),
    ]);
}

/**
 * @return array{0: Tagihan, 1: Pemeriksaan, 2: Dokter}
 */
function buatTagihanSetoran(User $kasir, Shift $shift, string $total = '50000', string $konsultasi = '50000'): array
{
    $poli = Poli::factory()->create();
    $pasien = Pasien::factory()->create();
    $dokter = Dokter::factory()->create(['poli_id' => $poli->id]);
    $kunjungan = Kunjungan::factory()->create([
        'pasien_id' => $pasien->id,
        'jenis_kunjungan' => 'poli',
        'status' => 'farmasi',
    ]);
    $pemeriksaan = Pemeriksaan::factory()->create([
        'kunjungan_id' => $kunjungan->id,
        'poli_id' => $poli->id,
        'dokter_id' => $dokter->id,
        'tarif_konsultasi' => $konsultasi,
    ]);
    $tagihan = Tagihan::create([
        'no_tagihan' => 'TG-'.fake()->unique()->numerify('######'),
        'kunjungan_id' => $kunjungan->id,
        'jenis' => 'farmasi',
        'subtotal' => $total,
        'diskon' => '0',
        'total' => $total,
        'status' => 'lunas',
    ]);
    TagihanDetail::create([
        'tagihan_id' => $tagihan->id,
        'komponen' => 'konsultasi',
        'referensi_tipe' => 'erm_pemeriksaan',
        'referensi_id' => $pemeriksaan->id,
        'deskripsi' => 'Biaya periksa',
        'jumlah' => '1',
        'harga_satuan' => $konsultasi,
        'subtotal' => $konsultasi,
    ]);

    $sisa = bcsub($total, $konsultasi, 2);

    if (bccomp($sisa, '0', 2) > 0) {
        TagihanDetail::create([
            'tagihan_id' => $tagihan->id,
            'komponen' => 'obat',
            'referensi_tipe' => null,
            'referensi_id' => null,
            'deskripsi' => 'Obat',
            'jumlah' => '1',
            'harga_satuan' => $sisa,
            'subtotal' => $sisa,
        ]);
    }

    return [$tagihan, $pemeriksaan, $dokter];
}

function buatPembayaranSetoran(
    Tagihan $tagihan,
    Shift $shift,
    User $kasir,
    string $jumlah,
    string $metode = 'Tunai',
    ?string $waktu = null,
): Pembayaran {
    $metodeBayar = MetodeBayar::firstOrCreate(['nama' => $metode], ['aktif' => true]);

    return Pembayaran::create([
        'tagihan_id' => $tagihan->id,
        'metode_bayar_id' => $metodeBayar->id,
        'shift_id' => $shift->id,
        'kasir_id' => $kasir->id,
        'jumlah_bayar' => $jumlah,
        'kembalian' => '0',
        'dibayar_pada' => $waktu ?? now(),
    ]);
}

test('rekap menjumlahkan konsultasi tagihan farmasi lunas pada shift', function () {
    $kasir = User::factory()->create();
    $shift = buatShiftSetoran($kasir);
    [$tagihan, , $dokter] = buatTagihanSetoran($kasir, $shift);
    buatPembayaranSetoran($tagihan, $shift, $kasir, '50000', 'Tunai');

    $baris = app(SetoranDokterService::class)->rekap($shift)->firstWhere('dokter_id', $dokter->id);

    expect($baris)->not->toBeNull()
        ->and($baris['jumlah'])->toBe('50000.00')
        ->and($baris['tunai'])->toBe('50000.00')
        ->and($baris['transfer'])->toBe('0.00');
});

test('rekap memakai pembayaran yang melunasi', function () {
    $kasirA = User::factory()->create();
    $kasirB = User::factory()->create();
    $shiftA = buatShiftSetoran($kasirA);
    $shiftB = buatShiftSetoran($kasirB);
    [$tagihan, , $dokter] = buatTagihanSetoran($kasirA, $shiftA, '100000', '50000');

    buatPembayaranSetoran($tagihan, $shiftA, $kasirA, '40000', 'Tunai', now()->subMinute()->toDateTimeString());
    buatPembayaranSetoran($tagihan, $shiftB, $kasirB, '60000', 'Transfer Bank', now()->toDateTimeString());

    expect(app(SetoranDokterService::class)->rekap($shiftA)->firstWhere('dokter_id', $dokter->id))->toBeNull();

    $baris = app(SetoranDokterService::class)->rekap($shiftB)->firstWhere('dokter_id', $dokter->id);

    expect($baris)->not->toBeNull()
        ->and($baris['jumlah'])->toBe('50000.00')
        ->and($baris['tunai'])->toBe('0.00')
        ->and($baris['transfer'])->toBe('50000.00');
});

test('rekap tidak terpengaruh metode bayar pasien', function () {
    $kasir = User::factory()->create();
    $shift = buatShiftSetoran($kasir);

    [$tagihanTunai, , $dokterTunai] = buatTagihanSetoran($kasir, $shift);
    buatPembayaranSetoran($tagihanTunai, $shift, $kasir, '50000', 'Tunai');

    [$tagihanTransfer, , $dokterTransfer] = buatTagihanSetoran($kasir, $shift);
    buatPembayaranSetoran($tagihanTransfer, $shift, $kasir, '50000', 'Transfer Bank');

    $rekap = app(SetoranDokterService::class)->rekap($shift);
    $barisTunai = $rekap->firstWhere('dokter_id', $dokterTunai->id);
    $barisTransfer = $rekap->firstWhere('dokter_id', $dokterTransfer->id);

    expect($barisTunai['jumlah'])->toBe('50000.00')
        ->and($barisTunai['tunai'])->toBe('50000.00')
        ->and($barisTunai['transfer'])->toBe('0.00')
        ->and($barisTransfer['jumlah'])->toBe('50000.00')
        ->and($barisTransfer['tunai'])->toBe('0.00')
        ->and($barisTransfer['transfer'])->toBe('50000.00');
});

test('setoran ganda ditolak', function () {
    $kasir = User::factory()->create();
    $shift = buatShiftSetoran($kasir);
    [$tagihan, , $dokter] = buatTagihanSetoran($kasir, $shift);
    buatPembayaranSetoran($tagihan, $shift, $kasir, '50000', 'Tunai');

    app(SetoranDokterService::class)->catat($shift, $dokter, $kasir, 'tunai');

    expect(fn () => app(SetoranDokterService::class)->catat($shift, $dokter, $kasir, 'tunai'))
        ->toThrow(InvalidArgumentException::class)
        ->and(SetoranDokter::count())->toBe(1);
});

test('transfer wajib referensi', function () {
    $kasir = User::factory()->create();
    $shift = buatShiftSetoran($kasir);
    [$tagihan, , $dokter] = buatTagihanSetoran($kasir, $shift);
    buatPembayaranSetoran($tagihan, $shift, $kasir, '50000', 'Tunai');

    expect(fn () => app(SetoranDokterService::class)->catat($shift, $dokter, $kasir, 'transfer'))
        ->toThrow(InvalidArgumentException::class);

    $setoran = app(SetoranDokterService::class)->catat($shift, $dokter, $kasir, 'transfer', 'REF-1');

    expect($setoran->metode)->toBe('transfer')
        ->and($setoran->no_referensi)->toBe('REF-1');
});

test('catat setoran menyimpan jumlah dan mencatat log', function () {
    $kasir = User::factory()->create();
    $shift = buatShiftSetoran($kasir);
    [$tagihan, , $dokter] = buatTagihanSetoran($kasir, $shift);
    buatPembayaranSetoran($tagihan, $shift, $kasir, '50000', 'Tunai');

    $setoran = app(SetoranDokterService::class)->catat($shift, $dokter, $kasir, 'tunai');

    expect($setoran->shift_id)->toBe($shift->id)
        ->and($setoran->dokter_id)->toBe($dokter->id)
        ->and((string) $setoran->jumlah)->toBe('50000.00')
        ->and((string) $setoran->jumlah_tunai)->toBe('50000.00')
        ->and((string) $setoran->jumlah_transfer)->toBe('0.00')
        ->and($setoran->diserahkan_oleh)->toBe($kasir->id);

    $this->assertDatabaseHas('sys_log_aktivitas', [
        'pengguna_id' => $kasir->id,
        'aksi' => 'catat_setoran_dokter',
        'nama_tabel' => 'bil_setoran_dokter',
        'data_id' => $setoran->id,
    ]);
});

test('rekap memecah tunai dan transfer proporsional', function () {
    $kasir = User::factory()->create();
    $shift = buatShiftSetoran($kasir);
    [$tagihan, , $dokter] = buatTagihanSetoran($kasir, $shift, '100000', '30000');

    buatPembayaranSetoran($tagihan, $shift, $kasir, '60000', 'Tunai');
    buatPembayaranSetoran($tagihan, $shift, $kasir, '40000', 'Transfer Bank');

    $baris = app(SetoranDokterService::class)->rekap($shift)->firstWhere('dokter_id', $dokter->id);

    expect($baris['jumlah'])->toBe('30000.00')
        ->and($baris['tunai'])->toBe('18000.00')
        ->and($baris['transfer'])->toBe('12000.00');
});
