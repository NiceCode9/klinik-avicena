<?php

namespace App\Services\Billing;

use App\Models\Billing\Shift;
use App\Models\Sys\LogAktivitas;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ShiftService
{
    public function buka(User $pengguna): Shift
    {
        return DB::transaction(function () use ($pengguna) {
            $terkunci = User::whereKey($pengguna->id)->lockForUpdate()->firstOrFail();

            if (Shift::where('pengguna_id', $terkunci->id)->where('status', 'terbuka')->exists()) {
                throw new InvalidArgumentException('Akun ini masih memiliki shift terbuka.');
            }

            $shift = Shift::create([
                'pengguna_id' => $terkunci->id,
                'status' => 'terbuka',
                'dibuka_pada' => now(),
            ]);

            LogAktivitas::catat($terkunci, 'buka_shift', 'bil_shift', $shift->id);

            return $shift;
        });
    }

    public function tutup(Shift $shift, User $oleh): Shift
    {
        return DB::transaction(function () use ($shift, $oleh) {
            $terkunci = Shift::whereKey($shift->id)->lockForUpdate()->firstOrFail();

            if ($terkunci->status !== 'terbuka') {
                throw new InvalidArgumentException('Shift sudah tertutup.');
            }

            if ($terkunci->pengguna_id !== $oleh->id && $oleh->peran?->nama !== 'admin') {
                throw new InvalidArgumentException('Hanya pemilik shift atau admin yang dapat menutup shift.');
            }

            $terkunci->update([
                'status' => 'tertutup',
                'ditutup_pada' => now(),
                'ditutup_oleh' => $oleh->id,
            ]);

            LogAktivitas::catat($oleh, 'tutup_shift', 'bil_shift', $terkunci->id);

            return $terkunci->refresh();
        });
    }

    public function paksaTutup(Shift $shift, User $admin, string $alasan): Shift
    {
        return DB::transaction(function () use ($shift, $admin, $alasan) {
            if ($admin->peran?->nama !== 'admin') {
                throw new InvalidArgumentException('Hanya admin yang dapat menutup paksa shift.');
            }

            $alasan = trim($alasan);

            if ($alasan === '') {
                throw new InvalidArgumentException('Alasan penutupan shift wajib diisi.');
            }

            $terkunci = Shift::whereKey($shift->id)->lockForUpdate()->firstOrFail();

            if ($terkunci->status !== 'terbuka') {
                throw new InvalidArgumentException('Shift sudah tertutup.');
            }

            $terkunci->update([
                'status' => 'tertutup',
                'ditutup_pada' => now(),
                'ditutup_oleh' => $admin->id,
                'alasan_penutupan' => $alasan,
            ]);

            LogAktivitas::catat($admin, 'paksa_tutup_shift', 'bil_shift', $terkunci->id, [
                'alasan' => $alasan,
            ]);

            return $terkunci->refresh();
        });
    }
}
