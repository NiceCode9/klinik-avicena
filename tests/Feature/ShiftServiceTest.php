<?php

use App\Models\Billing\Shift;
use App\Models\Sys\LogAktivitas;
use App\Models\Sys\Peran;
use App\Models\User;
use App\Services\Billing\ShiftService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function buatKasirShift(): User
{
    return User::factory()->create();
}

function buatAdminShift(): User
{
    $peran = Peran::create(['nama' => 'admin']);

    return User::factory()->create(['peran_id' => $peran->id]);
}

test('buka membuat shift terbuka dan menolak shift kedua', function () {
    $kasir = buatKasirShift();

    $shift = app(ShiftService::class)->buka($kasir);

    expect($shift->pengguna_id)->toBe($kasir->id)
        ->and($shift->status)->toBe('terbuka')
        ->and($shift->dibuka_pada)->not->toBeNull();

    expect(fn () => app(ShiftService::class)->buka($kasir))
        ->toThrow(InvalidArgumentException::class);

    expect(Shift::where('pengguna_id', $kasir->id)->count())->toBe(1);
});

test('shift pengguna lain tidak memblokir', function () {
    $kasirA = buatKasirShift();
    $kasirB = buatKasirShift();

    $shiftA = app(ShiftService::class)->buka($kasirA);
    $shiftB = app(ShiftService::class)->buka($kasirB);

    expect($shiftA->status)->toBe('terbuka')
        ->and($shiftB->status)->toBe('terbuka')
        ->and($shiftA->id)->not->toBe($shiftB->id)
        ->and(Shift::where('status', 'terbuka')->count())->toBe(2);
});

test('tutup hanya pemilik atau admin', function () {
    $pemilik = buatKasirShift();
    $lain = buatKasirShift();
    $shift = app(ShiftService::class)->buka($pemilik);

    expect(fn () => app(ShiftService::class)->tutup($shift, $lain))
        ->toThrow(InvalidArgumentException::class);

    $tertutup = app(ShiftService::class)->tutup($shift, $pemilik);

    expect($tertutup->status)->toBe('tertutup')
        ->and($tertutup->ditutup_pada)->not->toBeNull()
        ->and($tertutup->ditutup_oleh)->toBe($pemilik->id);

    $admin = buatAdminShift();
    $shiftLain = app(ShiftService::class)->buka($pemilik);
    $tertutupAdmin = app(ShiftService::class)->tutup($shiftLain, $admin);

    expect($tertutupAdmin->status)->toBe('tertutup')
        ->and($tertutupAdmin->ditutup_oleh)->toBe($admin->id);
});

test('paksa tutup hanya admin dan wajib alasan', function () {
    $pemilik = buatKasirShift();
    $shift = app(ShiftService::class)->buka($pemilik);

    expect(fn () => app(ShiftService::class)->paksaTutup($shift, $pemilik, 'alasan'))
        ->toThrow(InvalidArgumentException::class);

    $admin = buatAdminShift();

    expect(fn () => app(ShiftService::class)->paksaTutup($shift, $admin, '   '))
        ->toThrow(InvalidArgumentException::class);

    $tertutup = app(ShiftService::class)->paksaTutup($shift, $admin, 'Tutup paksa');

    expect($tertutup->status)->toBe('tertutup')
        ->and($tertutup->alasan_penutupan)->toBe('Tutup paksa')
        ->and($tertutup->ditutup_oleh)->toBe($admin->id);
});

test('tutup dan paksa tutup mencatat log', function () {
    $pemilik = buatKasirShift();
    $shift = app(ShiftService::class)->buka($pemilik);
    app(ShiftService::class)->tutup($shift, $pemilik);

    expect(LogAktivitas::where('aksi', 'buka_shift')->where('data_id', $shift->id)->exists())->toBeTrue()
        ->and(LogAktivitas::where('aksi', 'tutup_shift')->where('data_id', $shift->id)->exists())->toBeTrue();

    $admin = buatAdminShift();
    $shiftLain = app(ShiftService::class)->buka($pemilik);
    app(ShiftService::class)->paksaTutup($shiftLain, $admin, 'Tutup paksa');

    expect(LogAktivitas::where('aksi', 'paksa_tutup_shift')->where('data_id', $shiftLain->id)->exists())->toBeTrue();
});
