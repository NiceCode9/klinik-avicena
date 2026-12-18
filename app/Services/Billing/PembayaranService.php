<?php

namespace App\Services\Billing;

use App\Models\Billing\Pembayaran;
use App\Models\Billing\Shift;
use App\Models\Billing\Tagihan;
use App\Models\Erm\Pemeriksaan;
use App\Models\Erm\Resep;
use App\Models\Master\MetodeBayar;
use App\Models\Sys\LogAktivitas;
use App\Models\User;
use App\Services\Erm\Exceptions\DataTerkunciException;
use App\Services\Registrasi\StatusKunjunganService;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class PembayaranService
{
    public function __construct(
        private TagihanService $tagihan,
        private StatusKunjunganService $statusKunjungan,
    ) {}

    public function bayar(
        Tagihan $tagihan,
        MetodeBayar $metode,
        string $jumlah,
        User $kasir,
        ?string $namaBank = null,
        ?string $namaPengirim = null,
        ?string $noReferensi = null,
    ): Pembayaran {
        return DB::transaction(function () use ($tagihan, $metode, $jumlah, $kasir, $namaBank, $namaPengirim, $noReferensi) {
            $shift = Shift::where('pengguna_id', $kasir->id)
                ->where('status', 'terbuka')
                ->lockForUpdate()
                ->first();

            if ($shift === null) {
                throw new InvalidArgumentException('Kasir belum membuka shift.');
            }

            $terkunci = Tagihan::whereKey($tagihan->id)->lockForUpdate()->firstOrFail();

            if ($terkunci->status === 'lunas') {
                throw new DataTerkunciException('Tagihan sudah lunas.');
            }

            if ($terkunci->status === 'batal') {
                throw new InvalidArgumentException('Tagihan yang dibatalkan tidak dapat dibayar.');
            }

            if ($terkunci->jenis === 'farmasi' && $terkunci->kunjungan_id !== null) {
                // Kunci baris pemeriksaan kunjungan lebih dulu agar penjaga di bawah
                // terserialisasi terhadap pembuatan resep (ResepService::buatResep
                // mengunci baris yang sama sebelum memeriksa pembayaran).
                Pemeriksaan::where('kunjungan_id', $terkunci->kunjungan_id)
                    ->lockForUpdate()
                    ->get(['id']);

                $resepAktif = Resep::whereHas('pemeriksaan',
                    fn ($q) => $q->where('kunjungan_id', $terkunci->kunjungan_id))
                    ->whereNotIn('status', ['diserahkan', 'batal'])
                    ->exists();

                if ($resepAktif) {
                    throw new InvalidArgumentException(
                        'Masih ada resep yang belum diserahkan atau dibatalkan. Selesaikan proses farmasi sebelum pembayaran.'
                    );
                }
            }

            if (! $metode->aktif) {
                throw new InvalidArgumentException('Metode pembayaran tidak aktif.');
            }

            if (! is_numeric($jumlah)) {
                throw new InvalidArgumentException('Jumlah bayar tidak valid.');
            }

            $jumlah = bcadd($jumlah, '0', 2);

            if (bccomp($jumlah, '0', 2) <= 0) {
                throw new InvalidArgumentException('Jumlah bayar harus lebih dari nol.');
            }

            $transfer = str_contains(strtolower($metode->nama), 'transfer');
            $namaBank = $transfer ? trim((string) $namaBank) : null;
            $namaPengirim = $transfer ? trim((string) $namaPengirim) : null;

            if ($transfer && ($namaBank === '' || $namaPengirim === '')) {
                throw new InvalidArgumentException('Transfer wajib mengisi nama bank dan nama pengirim.');
            }

            $noReferensi = trim((string) $noReferensi);

            $dibayar = bcadd((string) ($terkunci->pembayaran()->sum('jumlah_bayar') ?: '0'), '0', 2);
            $sisa = bcsub((string) $terkunci->total, $dibayar, 2);

            if (bccomp($sisa, '0', 2) <= 0) {
                throw new DataTerkunciException('Tagihan sudah lunas.');
            }

            $kembalian = bccomp($jumlah, $sisa, 2) > 0 ? bcsub($jumlah, $sisa, 2) : '0.00';

            $pembayaran = Pembayaran::create([
                'tagihan_id' => $terkunci->id,
                'metode_bayar_id' => $metode->id,
                'shift_id' => $shift->id,
                'kasir_id' => $kasir->id,
                'jumlah_bayar' => $jumlah,
                'kembalian' => $kembalian,
                'no_referensi' => $noReferensi === '' ? null : $noReferensi,
                'nama_bank' => $namaBank === '' ? null : $namaBank,
                'nama_pengirim' => $namaPengirim === '' ? null : $namaPengirim,
                'dibayar_pada' => now(),
            ]);

            if ($this->tagihan->lunas($terkunci->refresh())) {
                $terkunci->update(['status' => 'lunas']);

                if ($terkunci->jenis === 'farmasi' && $terkunci->kunjungan_id !== null) {
                    Pemeriksaan::where('kunjungan_id', $terkunci->kunjungan_id)
                        ->where('dikunci', false)
                        ->lockForUpdate()
                        ->get()
                        ->each(fn (Pemeriksaan $pemeriksaan) => $pemeriksaan->update([
                            'dikunci' => true,
                            'dikunci_pada' => now(),
                        ]));
                }

                if ($terkunci->kunjungan_id !== null) {
                    $this->statusKunjungan->sinkron($terkunci->kunjungan, $kasir);
                }
            }

            LogAktivitas::catat($kasir, 'bayar_tagihan', 'bil_pembayaran', $pembayaran->id, [
                'tagihan_id' => $terkunci->id,
                'jumlah_bayar' => $jumlah,
                'kembalian' => $kembalian,
                'shift_id' => $shift->id,
            ]);

            return $pembayaran->refresh();
        }, 3);
    }
}
