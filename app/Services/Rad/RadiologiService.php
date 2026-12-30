<?php

namespace App\Services\Rad;

use App\Models\Master\Dokter;
use App\Models\Rad\Hasil;
use App\Models\Rad\Lampiran;
use App\Models\Rad\Permintaan;
use App\Models\Rad\PermintaanDetail;
use App\Models\Registrasi\Antrean;
use App\Models\Registrasi\Kunjungan;
use App\Models\Sys\LogAktivitas;
use App\Models\User;
use App\Services\Billing\TagihanService;
use App\Services\Erm\Exceptions\DataTerkunciException;
use App\Services\Registrasi\StatusKunjunganService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class RadiologiService
{
    public function __construct(
        private StatusKunjunganService $statusKunjungan,
        private TagihanService $tagihan,
    ) {}

    public function mulaiProses(Permintaan $permintaan, ?User $oleh = null): Permintaan
    {
        return DB::transaction(function () use ($permintaan, $oleh) {
            $terkunci = Permintaan::whereKey($permintaan->id)->lockForUpdate()->firstOrFail();

            if ($terkunci->dikunci) {
                throw new DataTerkunciException;
            }

            if (! in_array($terkunci->status, ['menunggu', 'diproses'], true)) {
                throw new \InvalidArgumentException("Permintaan berstatus {$terkunci->status} tidak dapat diproses.");
            }

            $perubahan = ['status' => 'diproses'];
            if ($oleh !== null) {
                $perubahan['petugas_id'] = $oleh->id;
            }
            $terkunci->update($perubahan);

            if ($terkunci->antrean_id !== null) {
                $antrean = Antrean::whereKey($terkunci->antrean_id)->lockForUpdate()->first();
                if ($antrean !== null && in_array($antrean->status, ['menunggu', 'dipanggil'], true)) {
                    $perubahanAntrean = ['status' => 'dilayani'];
                    if ($antrean->status === 'menunggu') {
                        $perubahanAntrean['waktu_panggil'] = now();
                    }
                    $antrean->update($perubahanAntrean);
                }
            }

            if ($oleh !== null) {
                LogAktivitas::catat($oleh, 'mulai_proses_radiologi', 'rad_permintaan', $terkunci->id);
            }

            return $terkunci->fresh();
        });
    }

    public function ubahDokter(Permintaan $permintaan, Dokter $dokter, ?User $oleh = null): Permintaan
    {
        return DB::transaction(function () use ($permintaan, $dokter, $oleh) {
            $terkunci = Permintaan::whereKey($permintaan->id)->lockForUpdate()->firstOrFail();

            if ($terkunci->dikunci) {
                throw new DataTerkunciException;
            }

            $terkunci->update(['dokter_id' => $dokter->id]);

            if ($oleh !== null) {
                LogAktivitas::catat($oleh, 'ubah_dokter_radiologi', 'rad_permintaan', $terkunci->id, ['dokter_id' => $dokter->id]);
            }

            return $terkunci->fresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data  temuan, kesimpulan
     */
    public function simpanHasil(PermintaanDetail $detail, array $data, ?User $oleh = null): Hasil
    {
        return DB::transaction(function () use ($detail, $data, $oleh) {
            $terkunciDetail = PermintaanDetail::whereKey($detail->id)->lockForUpdate()->firstOrFail();
            $permintaan = Permintaan::whereKey($terkunciDetail->permintaan_id)->lockForUpdate()->firstOrFail();

            if ($permintaan->dikunci) {
                throw new DataTerkunciException;
            }

            $hasil = Hasil::updateOrCreate(
                ['permintaan_detail_id' => $terkunciDetail->id],
                [
                    'temuan' => array_key_exists('temuan', $data) ? (string) $data['temuan'] : null,
                    'kesimpulan' => array_key_exists('kesimpulan', $data) ? (string) $data['kesimpulan'] : null,
                    'diinput_oleh' => $oleh?->id,
                ],
            );

            if ($oleh !== null) {
                LogAktivitas::catat($oleh, 'simpan_hasil_radiologi', 'rad_hasil', $hasil->id);
            }

            return $hasil->fresh();
        });
    }

    /**
     * Simpan hasil beberapa detail sekaligus dalam satu transaksi.
     * Setiap detail wajib milik permintaan ini; gagal satu = batal semua.
     *
     * @param  array<int|string, mixed>  $hasil  detail_id => [temuan => .., kesimpulan => ..]
     */
    public function simpanHasilPermintaan(Permintaan $permintaan, array $hasil, ?User $oleh = null): void
    {
        DB::transaction(function () use ($permintaan, $hasil, $oleh) {
            $terkunci = Permintaan::whereKey($permintaan->id)->lockForUpdate()->firstOrFail();

            if ($terkunci->dikunci) {
                throw new DataTerkunciException;
            }

            foreach ($hasil as $detailId => $baris) {
                $detail = $terkunci->permintaanDetail()->whereKey((int) $detailId)->first();

                if ($detail === null) {
                    throw new \InvalidArgumentException('Detail radiologi tidak termasuk permintaan ini.');
                }

                if (! is_array($baris)) {
                    throw new \InvalidArgumentException('Hasil radiologi tidak valid.');
                }

                $temuan = $baris['temuan'] ?? null;
                $kesimpulan = $baris['kesimpulan'] ?? null;
                if (($temuan !== null && ! is_scalar($temuan)) || ($kesimpulan !== null && ! is_scalar($kesimpulan))) {
                    throw new \InvalidArgumentException('Hasil radiologi tidak valid.');
                }

                if (trim((string) $temuan) === '' && trim((string) $kesimpulan) === '') {
                    continue;
                }

                $this->simpanHasil($detail, [
                    'temuan' => $temuan !== null ? (string) $temuan : null,
                    'kesimpulan' => $kesimpulan !== null ? (string) $kesimpulan : null,
                ], $oleh);
            }
        });
    }

    public function tambahLampiran(PermintaanDetail $detail, UploadedFile $berkas, User $oleh): Lampiran
    {
        $ekstensi = $berkas->extension()
            ?: strtolower(pathinfo($berkas->getClientOriginalName(), PATHINFO_EXTENSION));
        $namaBerkas = Str::uuid().'.'.$ekstensi;
        $path = $detail->id.'/'.$namaBerkas;

        try {
            return DB::transaction(function () use ($detail, $berkas, $oleh, $namaBerkas) {
                $terkunciDetail = PermintaanDetail::whereKey($detail->id)->lockForUpdate()->firstOrFail();
                $permintaan = Permintaan::whereKey($terkunciDetail->permintaan_id)->lockForUpdate()->firstOrFail();

                if ($permintaan->dikunci) {
                    throw new DataTerkunciException('Lampiran tidak dapat ditambah karena hasil radiologi sudah dikunci.');
                }

                $tersimpan = $berkas->storeAs(
                    (string) $terkunciDetail->id,
                    $namaBerkas,
                    'radiologi',
                );

                $lampiran = Lampiran::create([
                    'permintaan_detail_id' => $terkunciDetail->id,
                    'path' => $tersimpan,
                    'nama_asli' => $berkas->getClientOriginalName(),
                    'mime' => $berkas->getMimeType() ?? $berkas->getClientMimeType(),
                    'ukuran' => $berkas->getSize(),
                    'diunggah_oleh' => $oleh->id,
                ]);

                LogAktivitas::catat($oleh, 'tambah_lampiran_radiologi', 'rad_lampiran', $lampiran->id);

                return $lampiran->fresh();
            });
        } catch (\Throwable $e) {
            Storage::disk('radiologi')->delete($path);

            throw $e;
        }
    }

    public function hapusLampiran(Lampiran $lampiran, User $oleh): void
    {
        DB::transaction(function () use ($lampiran, $oleh) {
            $terkunci = Lampiran::whereKey($lampiran->id)->lockForUpdate()->firstOrFail();
            $detail = PermintaanDetail::whereKey($terkunci->permintaan_detail_id)->lockForUpdate()->firstOrFail();
            $permintaan = Permintaan::whereKey($detail->permintaan_id)->lockForUpdate()->firstOrFail();

            if ($permintaan->dikunci) {
                throw new DataTerkunciException('Lampiran tidak dapat dihapus karena hasil radiologi sudah dikunci.');
            }

            $path = $terkunci->path;
            $terkunci->delete();

            LogAktivitas::catat($oleh, 'hapus_lampiran_radiologi', 'rad_lampiran', $terkunci->id);

            DB::afterCommit(fn () => Storage::disk('radiologi')->delete($path));
        });
    }

    public function kunci(Permintaan $permintaan, User $oleh, ?Dokter $dokter = null): Permintaan
    {
        return DB::transaction(function () use ($permintaan, $oleh, $dokter) {
            $terkunci = Permintaan::whereKey($permintaan->id)->lockForUpdate()->firstOrFail();

            if ($terkunci->dikunci) {
                throw new DataTerkunciException;
            }

            if ($terkunci->status !== 'diproses') {
                throw new \InvalidArgumentException('Hasil radiologi hanya dapat dikunci dari status diproses.');
            }

            if ($dokter !== null) {
                $terkunci->dokter_id = $dokter->id;
            }

            if ($terkunci->dokter_id === null) {
                throw new \InvalidArgumentException('Dokter radiologi wajib diisi sebelum hasil dikunci.');
            }

            // semua detail wajib punya temuan dan kesimpulan
            $details = $terkunci->permintaanDetail()->with('hasil')->get();
            if ($details->isEmpty()) {
                throw new \InvalidArgumentException('Semua pemeriksaan harus memiliki temuan dan kesimpulan sebelum dikunci.');
            }
            foreach ($details as $detail) {
                $hasil = $detail->hasil;
                if ($hasil === null
                    || trim((string) $hasil->temuan) === ''
                    || trim((string) $hasil->kesimpulan) === '') {
                    throw new \InvalidArgumentException('Semua pemeriksaan harus memiliki temuan dan kesimpulan sebelum dikunci.');
                }
            }

            $kunjungan = Kunjungan::whereKey($terkunci->kunjungan_id)->lockForUpdate()->first();

            $terkunci->update([
                'dokter_id' => $terkunci->dokter_id,
                'dikunci' => true,
                'dikunci_pada' => now(),
                'status' => 'selesai',
            ]);

            if ($terkunci->antrean_id !== null) {
                Antrean::whereKey($terkunci->antrean_id)->update([
                    'status' => 'selesai',
                    'waktu_selesai' => now(),
                ]);
            }

            if ($kunjungan !== null) {
                $this->tagihan->susunRadiologi($kunjungan);
                $this->statusKunjungan->sinkron($kunjungan, $oleh);
            }

            LogAktivitas::catat($oleh, 'kunci_hasil_radiologi', 'rad_permintaan', $terkunci->id);

            return $terkunci->fresh();
        });
    }
}
