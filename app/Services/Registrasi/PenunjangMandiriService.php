<?php

namespace App\Services\Registrasi;

use App\Models\Master\Dokter;
use App\Models\Registrasi\Kunjungan;
use App\Models\User;
use App\Services\Lab\LabMandiriService;
use App\Services\Rad\RadiologiMandiriService;
use Illuminate\Support\Facades\DB;

class PenunjangMandiriService
{
    public function __construct(
        private KunjunganService $kunjungan,
        private StatusKunjunganService $status,
        private PendaftaranService $pendaftaran,
        private LabMandiriService $labMandiri,
        private RadiologiMandiriService $radiologiMandiri,
    ) {}

    /**
     * Satu kunjungan penunjang mandiri dengan permintaan lab dan/atau radiologi.
     *
     * @param  array<string, mixed>  $data  pasien_id | nik+nama_lengkap…, dokter_lab_id,
     *                                      dokter_radiologi_id, pemeriksaan_lab_ids, radiologi_ids
     */
    public function daftarkan(User $oleh, array $data): Kunjungan
    {
        $labIds = $data['pemeriksaan_lab_ids'] ?? ($data['pemeriksaan_lab_id'] ?? []);
        if (! is_array($labIds)) {
            $labIds = [$labIds];
        }
        $labIds = array_values(array_filter($labIds));

        $radiologiIds = $data['radiologi_ids'] ?? ($data['radiologi_id'] ?? []);
        if (! is_array($radiologiIds)) {
            $radiologiIds = [$radiologiIds];
        }
        $radiologiIds = array_values(array_filter($radiologiIds));

        if ($labIds === [] && $radiologiIds === []) {
            throw new \InvalidArgumentException('Minimal satu pemeriksaan lab atau radiologi wajib dipilih.');
        }

        $dokterLabId = (int) ($data['dokter_lab_id'] ?? 0);
        if ($labIds !== [] && $dokterLabId <= 0) {
            throw new \InvalidArgumentException('Dokter lab wajib dipilih.');
        }

        $dokterRadiologiId = (int) ($data['dokter_radiologi_id'] ?? 0);
        if ($radiologiIds !== [] && $dokterRadiologiId <= 0) {
            throw new \InvalidArgumentException('Dokter radiologi wajib dipilih.');
        }

        if ($labIds !== []) {
            Dokter::findOrFail($dokterLabId);
        }
        if ($radiologiIds !== []) {
            Dokter::findOrFail($dokterRadiologiId);
        }

        return DB::transaction(function () use ($oleh, $data, $labIds, $radiologiIds, $dokterLabId, $dokterRadiologiId) {
            $pasien = $this->pendaftaran->resolvePasien($data, $oleh);

            $kunjungan = $this->kunjungan->buatKunjunganPenunjangMandiri($pasien, $oleh);

            $this->status->pindahkan($kunjungan, $radiologiIds !== [] ? 'radiologi' : 'lab', $oleh);

            if ($labIds !== []) {
                $this->labMandiri->buatPermintaanPadaKunjungan($kunjungan, $dokterLabId, $labIds, $oleh);
            }
            if ($radiologiIds !== []) {
                $this->radiologiMandiri->buatPermintaanPadaKunjungan($kunjungan, $dokterRadiologiId, $radiologiIds, $oleh);
            }

            return $kunjungan->fresh();
        });
    }
}
