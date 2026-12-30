<?php

namespace App\Services\Lab;

use App\Events\LabDiminta;
use App\Models\Lab\Permintaan;
use App\Models\Lab\PermintaanDetail;
use App\Models\Master\Dokter;
use App\Models\Master\PemeriksaanLab;
use App\Models\Master\Poli;
use App\Models\Registrasi\Kunjungan;
use App\Models\Sys\LogAktivitas;
use App\Models\User;
use App\Services\Registrasi\AntreanService;
use App\Services\Registrasi\KunjunganService;
use App\Services\Registrasi\PendaftaranService;
use App\Services\Registrasi\StatusKunjunganService;
use Illuminate\Support\Facades\DB;

class LabMandiriService
{
    public function __construct(
        private KunjunganService $kunjungan,
        private AntreanService $antrean,
        private StatusKunjunganService $status,
        private PendaftaranService $pendaftaran,
        private NomorLabService $nomorLab,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function daftarkan(User $oleh, array $data): Permintaan
    {
        $dokterId = (int) ($data['dokter_id'] ?? 0);
        if ($dokterId <= 0) {
            throw new \InvalidArgumentException('Dokter lab wajib dipilih.');
        }

        $labIds = $data['pemeriksaan_lab_ids'] ?? ($data['pemeriksaan_lab_id'] ?? []);
        if (! is_array($labIds)) {
            $labIds = [$labIds];
        }
        $labIds = array_values(array_filter($labIds));
        if ($labIds === []) {
            throw new \InvalidArgumentException('Minimal satu pemeriksaan lab wajib dipilih.');
        }

        Dokter::findOrFail($dokterId);

        return DB::transaction(function () use ($oleh, $data, $dokterId, $labIds) {
            $pasien = $this->pendaftaran->resolvePasien($data, $oleh);

            $kunjungan = $this->kunjungan->buatKunjunganLabMandiri($pasien, $oleh);

            $this->status->pindahkan($kunjungan, 'lab', $oleh);

            return $this->buatPermintaanPadaKunjungan($kunjungan, $dokterId, $labIds, $oleh);
        });
    }

    /**
     * Buat permintaan lab mandiri pada kunjungan yang sudah ada.
     * Wajib dipanggil dari dalam transaksi pemanggil.
     *
     * @param  array<int, int|string>  $pemeriksaanLabIds
     */
    public function buatPermintaanPadaKunjungan(Kunjungan $kunjungan, int $dokterId, array $pemeriksaanLabIds, User $oleh): Permintaan
    {
        $poliLab = Poli::where('kode', 'LAB')->firstOrFail();
        $antrean = $this->antrean->ambilNomor($poliLab, $kunjungan);

        // kunjungan tidak menyimpan antrean_id; antrean_id disimpan di permintaan.

        $masters = [];
        foreach ($pemeriksaanLabIds as $id) {
            $masters[] = PemeriksaanLab::findOrFail((int) $id);
        }

        $noPermintaan = $this->nomorLab->berikut();

        $permintaan = Permintaan::create([
            'no_permintaan' => $noPermintaan,
            'kunjungan_id' => $kunjungan->id,
            'sumber' => 'mandiri',
            'rujukan_lab_id' => null,
            'dokter_id' => $dokterId,
            'petugas_id' => $oleh->id,
            'status' => 'menunggu',
            'dikunci' => false,
            'antrean_id' => $antrean->id,
        ]);

        foreach ($masters as $master) {
            PermintaanDetail::create([
                'permintaan_id' => $permintaan->id,
                'pemeriksaan_lab_id' => $master->id,
                'tarif' => $master->tarif,
            ]);
        }

        LogAktivitas::catat($oleh, 'pendaftaran_lab_mandiri', 'lab_permintaan', $permintaan->id, [
            'no_permintaan' => $permintaan->no_permintaan,
        ]);

        LabDiminta::dispatch($permintaan);

        return $permintaan->fresh();
    }
}
