<?php

namespace App\Services\Apotek;

use App\Models\Apotek\PembayaranSupplier;
use App\Models\Apotek\Penerimaan;
use App\Models\Master\MetodeBayar;
use App\Models\Sys\LogAktivitas;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class PembayaranSupplierService
{
    /**
     * @param  array{tanggal_bayar: string, jumlah_bayar: string, metode_bayar_id: int, no_referensi?: ?string, catatan?: ?string}  $data
     */
    public function bayar(Penerimaan $penerimaan, array $data, User $oleh): PembayaranSupplier
    {
        return DB::transaction(function () use ($penerimaan, $data, $oleh) {
            $terkunci = Penerimaan::whereKey($penerimaan->id)->lockForUpdate()->firstOrFail();

            if ($terkunci->status !== 'aktif') {
                throw new InvalidArgumentException('Faktur berstatus batal tidak dapat dibayar.');
            }

            $jumlah = bcadd((string) $data['jumlah_bayar'], '0', 2);

            if (bccomp($jumlah, '0', 2) <= 0) {
                throw new InvalidArgumentException('Jumlah bayar harus lebih dari nol.');
            }

            $metode = MetodeBayar::findOrFail((int) $data['metode_bayar_id']);

            if (! $metode->aktif) {
                throw new InvalidArgumentException('Metode pembayaran tidak aktif.');
            }

            $tanggalBayar = Carbon::parse((string) $data['tanggal_bayar']);

            if ($tanggalBayar->gt(today())) {
                throw new InvalidArgumentException('Tanggal bayar tidak boleh di masa depan.');
            }

            if ($tanggalBayar->lt(Carbon::parse($terkunci->tanggal_faktur))) {
                throw new InvalidArgumentException('Tanggal bayar tidak boleh mendahului tanggal faktur.');
            }

            if (bccomp($jumlah, $terkunci->sisaBayar(), 2) > 0) {
                throw new InvalidArgumentException('Jumlah bayar melebihi sisa tagihan faktur.');
            }

            $noReferensi = trim((string) ($data['no_referensi'] ?? ''));

            $pembayaran = PembayaranSupplier::create([
                'penerimaan_id' => $terkunci->id,
                'tanggal_bayar' => $tanggalBayar->toDateString(),
                'jumlah_bayar' => $jumlah,
                'metode_bayar_id' => $metode->id,
                'no_referensi' => $noReferensi === '' ? null : $noReferensi,
                'catatan' => $data['catatan'] ?? null,
                'dibayar_oleh' => $oleh->id,
            ]);

            LogAktivitas::catat($oleh, 'bayar_penerimaan', 'apt_pembayaran_supplier', $pembayaran->id, [
                'no_faktur' => $terkunci->no_faktur,
                'jumlah_bayar' => $jumlah,
            ]);

            return $pembayaran->refresh();
        }, 3);
    }

    public function batalkan(PembayaranSupplier $pembayaran, User $oleh, string $alasan): PembayaranSupplier
    {
        $alasan = trim($alasan);

        if ($alasan === '') {
            throw new InvalidArgumentException('Alasan pembatalan wajib diisi.');
        }

        return DB::transaction(function () use ($pembayaran, $oleh, $alasan) {
            $terkunci = PembayaranSupplier::whereKey($pembayaran->id)->lockForUpdate()->firstOrFail();

            if ($terkunci->status !== 'aktif') {
                throw new InvalidArgumentException("Pembayaran berstatus {$terkunci->status} tidak dapat dibatalkan.");
            }

            $terkunci->update([
                'status' => 'batal',
                'alasan_batal' => $alasan,
            ]);

            LogAktivitas::catat($oleh, 'batal_bayar_penerimaan', 'apt_pembayaran_supplier', $terkunci->id, [
                'alasan' => $alasan,
            ]);

            return $terkunci->refresh();
        }, 3);
    }
}
