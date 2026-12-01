<?php

namespace App\Services\Billing;

use App\Models\Billing\Pembayaran;
use App\Models\Billing\SetoranDokter;
use App\Models\Billing\Shift;
use App\Models\Billing\Tagihan;
use App\Models\Erm\Pemeriksaan;
use App\Models\Master\Dokter;
use App\Models\Sys\LogAktivitas;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class SetoranDokterService
{
    /**
     * @return Collection<int, array{dokter_id: int, nama: string, jumlah: string, tunai: string, transfer: string}>
     */
    public function rekap(Shift $shift): Collection
    {
        $tagihan = Tagihan::query()
            ->where('jenis', 'farmasi')
            ->where('status', 'lunas')
            ->whereHas('pembayaran', fn ($query) => $query->where('shift_id', $shift->id))
            ->with([
                'tagihanDetail' => fn ($query) => $query->where('komponen', 'konsultasi'),
                'pembayaran' => fn ($query) => $query->with('metodeBayar')->orderBy('dibayar_pada')->orderBy('id'),
            ])
            ->get();

        $idPemeriksaan = $tagihan
            ->flatMap(fn (Tagihan $baris) => $baris->tagihanDetail->pluck('referensi_id'))
            ->filter()
            ->unique();

        $pemeriksaan = Pemeriksaan::with('dokter')
            ->whereIn('id', $idPemeriksaan)
            ->get()
            ->keyBy('id');

        $hasil = [];

        foreach ($tagihan as $baris) {
            $pelunasan = $this->pembayaranPelunasan($baris);

            if ($pelunasan === null || $pelunasan->shift_id !== $shift->id) {
                continue;
            }

            $dokter = $pemeriksaan->get($baris->tagihanDetail->first()?->referensi_id)?->dokter;

            if ($dokter === null) {
                continue;
            }

            $jumlah = bcadd((string) $baris->tagihanDetail->sum('subtotal'), '0', 2);

            // shortcut: pelunasan dengan beberapa metode memakai metode pembayaran terakhir, bukan porsi proporsional; rincian proporsional untuk laporan 6.6.
            $transfer = str_contains(strtolower($pelunasan->metodeBayar?->nama ?? ''), 'transfer');

            $hasil[$dokter->id] ??= [
                'dokter_id' => $dokter->id,
                'nama' => $dokter->nama,
                'jumlah' => '0.00',
                'tunai' => '0.00',
                'transfer' => '0.00',
            ];

            $hasil[$dokter->id]['jumlah'] = bcadd($hasil[$dokter->id]['jumlah'], $jumlah, 2);
            $kolom = $transfer ? 'transfer' : 'tunai';
            $hasil[$dokter->id][$kolom] = bcadd($hasil[$dokter->id][$kolom], $jumlah, 2);
        }

        return collect($hasil)->sortBy('nama')->values();
    }

    public function catat(
        Shift $shift,
        Dokter $dokter,
        User $oleh,
        string $metode,
        ?string $noReferensi = null,
    ): SetoranDokter {
        return DB::transaction(function () use ($shift, $dokter, $oleh, $metode, $noReferensi) {
            $terkunci = Shift::whereKey($shift->id)->lockForUpdate()->firstOrFail();

            if (SetoranDokter::where('shift_id', $terkunci->id)->where('dokter_id', $dokter->id)->exists()) {
                throw new InvalidArgumentException('Setoran dokter untuk shift ini sudah dicatat.');
            }

            $rekap = $this->rekap($terkunci)->firstWhere('dokter_id', $dokter->id);

            if ($rekap === null || bccomp($rekap['jumlah'], '0', 2) <= 0) {
                throw new InvalidArgumentException('Tidak ada konsultasi dokter pada shift ini.');
            }

            if (! in_array($metode, ['tunai', 'transfer'], true)) {
                throw new InvalidArgumentException('Metode setoran tidak valid.');
            }

            $noReferensi = trim((string) $noReferensi);

            if ($metode === 'transfer' && $noReferensi === '') {
                throw new InvalidArgumentException('Referensi setoran transfer wajib diisi.');
            }

            $setoran = SetoranDokter::create([
                'shift_id' => $terkunci->id,
                'dokter_id' => $dokter->id,
                'metode' => $metode,
                'no_referensi' => $noReferensi === '' ? null : $noReferensi,
                'jumlah' => $rekap['jumlah'],
                'jumlah_tunai' => $rekap['tunai'],
                'jumlah_transfer' => $rekap['transfer'],
                'diserahkan_oleh' => $oleh->id,
            ]);

            LogAktivitas::catat($oleh, 'catat_setoran_dokter', 'bil_setoran_dokter', $setoran->id, [
                'shift_id' => $terkunci->id,
                'dokter_id' => $dokter->id,
                'jumlah' => $rekap['jumlah'],
            ]);

            return $setoran->refresh();
        }, 3);
    }

    private function pembayaranPelunasan(Tagihan $tagihan): ?Pembayaran
    {
        $kumulatif = '0.00';

        foreach ($tagihan->pembayaran as $pembayaran) {
            $kumulatif = bcadd($kumulatif, (string) $pembayaran->jumlah_bayar, 2);

            if (bccomp($kumulatif, (string) $tagihan->total, 2) >= 0) {
                return $pembayaran;
            }
        }

        return null;
    }
}
