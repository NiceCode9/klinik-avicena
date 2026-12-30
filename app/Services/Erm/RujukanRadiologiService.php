<?php

namespace App\Services\Erm;

use App\Models\Erm\Pemeriksaan;
use App\Models\Erm\RujukanRadiologi;
use App\Models\Erm\RujukanRadiologiDetail;
use App\Models\Master\Poli;
use App\Models\Master\Radiologi;
use App\Models\Rad\Permintaan;
use App\Models\Rad\PermintaanDetail;
use App\Models\Registrasi\Antrean;
use App\Models\Sys\LogAktivitas;
use App\Models\User;
use App\Services\Rad\NomorRadiologiService;
use App\Services\Registrasi\AntreanService;
use App\Services\Registrasi\StatusKunjunganService;
use Illuminate\Support\Facades\DB;

class RujukanRadiologiService
{
    public function __construct(
        private StatusKunjunganService $statusKunjungan,
        private AntreanService $antrean,
        private NomorRadiologiService $nomorRad,
    ) {}

    /**
     * @param  array<int, int|string>  $radiologiIds
     */
    public function buat(Pemeriksaan $pemeriksaan, array $radiologiIds, ?string $catatan, User $oleh): RujukanRadiologi
    {
        return DB::transaction(function () use ($pemeriksaan, $radiologiIds, $catatan, $oleh) {
            $pemeriksaanTerkunci = Pemeriksaan::whereKey($pemeriksaan->id)->lockForUpdate()->firstOrFail();

            if ($pemeriksaanTerkunci->dikunci) {
                throw new \InvalidArgumentException('Pemeriksaan sudah dikunci karena tagihan lunas. Rujukan tidak dapat dibuat.');
            }

            $kunjungan = $pemeriksaanTerkunci->kunjungan;

            $rujukan = RujukanRadiologi::create([
                'pemeriksaan_id' => $pemeriksaan->id,
                'dokter_id' => $pemeriksaan->dokter_id,
                'catatan_klinis' => $catatan,
            ]);

            foreach ($radiologiIds as $id) {
                RujukanRadiologiDetail::create([
                    'rujukan_radiologi_id' => $rujukan->id,
                    'radiologi_id' => $id,
                ]);
            }

            $noPermintaan = $this->nomorRad->berikut();

            $permintaan = Permintaan::create([
                'no_permintaan' => $noPermintaan,
                'kunjungan_id' => $kunjungan->id,
                'sumber' => 'rujukan',
                'rujukan_radiologi_id' => $rujukan->id,
                'dokter_id' => null,
                'petugas_id' => null,
                'status' => 'menunggu',
                'dikunci' => false,
            ]);

            foreach ($radiologiIds as $id) {
                $master = Radiologi::whereKey((int) $id)->where('aktif', true)->first();
                if ($master === null) {
                    throw new \InvalidArgumentException('Pemeriksaan radiologi tidak aktif atau tidak ditemukan.');
                }
                PermintaanDetail::create([
                    'permintaan_id' => $permintaan->id,
                    'radiologi_id' => $id,
                    'tarif' => $master->harga_umum,
                ]);
            }

            // antrean RAD
            $poliRad = Poli::where('kode', 'RAD')->firstOrFail();
            $antrean = $this->antrean->ambilNomor($poliRad, $kunjungan);
            $permintaan->update(['antrean_id' => $antrean->id]);

            $this->statusKunjungan->sinkron($kunjungan, $oleh);

            LogAktivitas::catat($oleh, 'rujukan_radiologi', 'erm_rujukan_radiologi', $rujukan->id);

            return $rujukan->fresh();
        });
    }

    public function batalkan(RujukanRadiologi $rujukan, string $alasan, User $oleh): RujukanRadiologi
    {
        $alasan = trim($alasan);
        if ($alasan === '') {
            throw new \InvalidArgumentException('Alasan pembatalan wajib diisi.');
        }

        return DB::transaction(function () use ($rujukan, $alasan, $oleh) {
            $terkunci = RujukanRadiologi::whereKey($rujukan->id)->lockForUpdate()->firstOrFail();
            $permintaanTerkunci = $terkunci->permintaan()->latest('id')->lockForUpdate()->first();

            if ($permintaanTerkunci === null) {
                throw new \InvalidArgumentException('Rujukan ini tidak memiliki permintaan radiologi.');
            }

            $pemeriksaanTerkunci = Pemeriksaan::whereKey($terkunci->pemeriksaan_id)->lockForUpdate()->firstOrFail();
            if ($pemeriksaanTerkunci->dikunci) {
                throw new \InvalidArgumentException('Pemeriksaan sudah dikunci karena tagihan lunas. Rujukan tidak dapat dibatalkan.');
            }

            if ($permintaanTerkunci->status === 'batal') {
                throw new \InvalidArgumentException('Rujukan ini sudah dibatalkan.');
            }
            if ($permintaanTerkunci->dikunci) {
                throw new \InvalidArgumentException('Hasil pemeriksaan sudah dikunci sehingga rujukan tidak dapat dibatalkan.');
            }
            if ($permintaanTerkunci->status !== 'menunggu') {
                throw new \InvalidArgumentException("Permintaan berstatus {$permintaanTerkunci->status} tidak dapat dibatalkan.");
            }
            if ($permintaanTerkunci->permintaanDetail()->whereHas('hasil')->exists()) {
                throw new \InvalidArgumentException('Permintaan sudah memiliki hasil sehingga tidak dapat dibatalkan.');
            }
            if ($permintaanTerkunci->lampiran()->exists()) {
                throw new \InvalidArgumentException('Permintaan sudah memiliki lampiran sehingga tidak dapat dibatalkan.');
            }

            $permintaanTerkunci->update(['status' => 'batal']);

            if ($permintaanTerkunci->antrean_id !== null) {
                Antrean::whereKey($permintaanTerkunci->antrean_id)->update([
                    'status' => 'selesai',
                    'waktu_selesai' => now(),
                ]);
            }

            LogAktivitas::catat($oleh, 'batal_rujukan_radiologi', 'erm_rujukan_radiologi', $terkunci->id, ['alasan' => $alasan]);

            $kunjungan = $terkunci->pemeriksaan->kunjungan;
            if ($kunjungan !== null) {
                $this->statusKunjungan->sinkron($kunjungan, $oleh);
            }

            return $terkunci->fresh();
        });
    }
}
