<?php

use App\Models\Billing\Pembayaran;
use App\Models\Billing\Shift;
use App\Models\Billing\Tagihan;
use App\Models\Master\MetodeBayar;
use App\Models\User;
use App\Services\Billing\LaporanService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function buatShiftLaporan(User $kasir, ?string $dibuka = null): Shift
{
    return Shift::create([
        'pengguna_id' => $kasir->id,
        'status' => 'terbuka',
        'dibuka_pada' => $dibuka ?? now(),
    ]);
}

function buatTagihanLaporan(string $total = '50000'): Tagihan
{
    return Tagihan::create([
        'no_tagihan' => 'TG-'.fake()->unique()->numerify('######'),
        'jenis' => 'farmasi',
        'subtotal' => $total,
        'diskon' => '0',
        'total' => $total,
        'status' => 'belum_bayar',
    ]);
}

function buatPembayaranLaporan(
    Tagihan $tagihan,
    Shift $shift,
    User $kasir,
    string $jumlah,
    string $metode = 'Tunai',
    string $kembalian = '0',
    ?string $waktu = null,
): Pembayaran {
    $metodeBayar = MetodeBayar::firstOrCreate(['nama' => $metode], ['aktif' => true]);

    return Pembayaran::create([
        'tagihan_id' => $tagihan->id,
        'metode_bayar_id' => $metodeBayar->id,
        'shift_id' => $shift->id,
        'kasir_id' => $kasir->id,
        'jumlah_bayar' => $jumlah,
        'kembalian' => $kembalian,
        'dibayar_pada' => $waktu ?? now(),
    ]);
}

test('rekap shift menjumlahkan pembayaran bersih per metode', function () {
    $kasir = User::factory()->create(['nama' => 'Kasir A']);
    $shift = buatShiftLaporan($kasir);
    $tagihan = buatTagihanLaporan();

    buatPembayaranLaporan($tagihan, $shift, $kasir, '60000', 'Tunai', '5000');
    buatPembayaranLaporan($tagihan, $shift, $kasir, '40000', 'Transfer Bank');

    $shiftLain = buatShiftLaporan($kasir);
    buatPembayaranLaporan($tagihan, $shiftLain, $kasir, '10000', 'Tunai', '0', now()->subMonth()->toDateTimeString());

    $hasil = app(LaporanService::class)->rekapShift(today(), today());

    $tunai = $hasil->firstWhere('metode', 'Tunai');
    $transfer = $hasil->firstWhere('metode', 'Transfer Bank');

    expect($hasil)->toHaveCount(2)
        ->and($tunai['jumlah'])->toBe('55000.00')
        ->and($tunai['kasir'])->toBe('Kasir A')
        ->and($transfer['jumlah'])->toBe('40000.00');
});
