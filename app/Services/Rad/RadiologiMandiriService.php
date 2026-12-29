<?php

namespace App\Services\Rad;

use App\Models\Master\Dokter;
use App\Models\Master\Pasien;
use App\Models\Master\Poli;
use App\Models\Master\Radiologi;
use App\Models\Rad\Permintaan;
use App\Models\Rad\PermintaanDetail;
use App\Models\Sys\LogAktivitas;
use App\Models\User;
use App\Services\Registrasi\AntreanService;
use App\Services\Registrasi\KunjunganService;
use App\Services\Registrasi\PendaftaranService;
use App\Services\Registrasi\StatusKunjunganService;
use Illuminate\Support\Facades\DB;

class RadiologiMandiriService
{
    public function __construct(
        private KunjunganService $kunjungan,
        private AntreanService $antrean,
        private StatusKunjunganService $status,
        private PendaftaranService $pendaftaran,
        private NomorRadiologiService $nomorRad,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function daftarkan(User $oleh, array $data): Permintaan
    {
        $dokterId = (int) ($data['dokter_id'] ?? 0);
        if ($dokterId <= 0) {
            throw new \InvalidArgumentException('Dokter radiologi wajib dipilih.');
        }

        $radiologiIds = $data['radiologi_ids'] ?? ($data['radiologi_id'] ?? []);
        if (! is_array($radiologiIds)) {
            $radiologiIds = [$radiologiIds];
        }
        $radiologiIds = array_values(array_filter($radiologiIds));
        if ($radiologiIds === []) {
            throw new \InvalidArgumentException('Minimal satu pemeriksaan radiologi wajib dipilih.');
        }

        Dokter::findOrFail($dokterId);

        return DB::transaction(function () use ($oleh, $data, $dokterId, $radiologiIds) {
            $pasien = $this->resolvePasien($data, $oleh);

            $kunjungan = $this->kunjungan->buatKunjunganRadiologiMandiri($pasien, $oleh);

            $poliRad = Poli::where('kode', 'RAD')->firstOrFail();
            $antrean = $this->antrean->ambilNomor($poliRad, $kunjungan);

            $this->status->pindahkan($kunjungan, 'radiologi', $oleh);

            $masters = [];
            foreach ($radiologiIds as $id) {
                $master = Radiologi::whereKey((int) $id)->where('aktif', true)->first();
                if ($master === null) {
                    throw new \InvalidArgumentException('Pemeriksaan radiologi tidak aktif atau tidak ditemukan.');
                }
                $masters[] = $master;
            }

            $noPermintaan = $this->nomorRad->berikut();

            $permintaan = Permintaan::create([
                'no_permintaan' => $noPermintaan,
                'kunjungan_id' => $kunjungan->id,
                'sumber' => 'mandiri',
                'rujukan_radiologi_id' => null,
                'dokter_id' => $dokterId,
                'petugas_id' => $oleh->id,
                'status' => 'menunggu',
                'dikunci' => false,
                'antrean_id' => $antrean->id,
            ]);

            foreach ($masters as $master) {
                PermintaanDetail::create([
                    'permintaan_id' => $permintaan->id,
                    'radiologi_id' => $master->id,
                    'tarif' => $master->harga_umum,
                ]);
            }

            LogAktivitas::catat($oleh, 'pendaftaran_radiologi_mandiri', 'rad_permintaan', $permintaan->id, [
                'no_permintaan' => $permintaan->no_permintaan,
            ]);

            return $permintaan->fresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function resolvePasien(array $data, User $oleh): Pasien
    {
        if (isset($data['pasien']) && $data['pasien'] instanceof Pasien) {
            return $data['pasien'];
        }
        if (isset($data['pasien_id'])) {
            return Pasien::findOrFail((int) $data['pasien_id']);
        }

        $nik = trim((string) ($data['nik'] ?? ''));
        if ($nik !== '') {
            $found = $this->pendaftaran->cariByNik($nik);
            if ($found !== null) {
                return $found;
            }
        }

        if (isset($data['nama_lengkap'])) {
            return $this->pendaftaran->daftarkanPasienBaru($data, $oleh);
        }

        throw new \InvalidArgumentException('Data pasien tidak lengkap.');
    }
}
