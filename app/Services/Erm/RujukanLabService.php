<?php

namespace App\Services\Erm;

use App\Events\LabDiminta;
use App\Models\Erm\Pemeriksaan;
use App\Models\Erm\RujukanLab;
use App\Models\Erm\RujukanLabDetail;
use App\Models\Lab\Permintaan;
use App\Models\Lab\PermintaanDetail;
use App\Models\Master\PemeriksaanLab;
use App\Models\Master\Poli;
use App\Models\Registrasi\Antrean;
use App\Models\Sys\LogAktivitas;
use App\Models\Sys\Pengaturan;
use App\Models\User;
use App\Services\Registrasi\AntreanService;
use App\Services\Registrasi\StatusKunjunganService;
use Illuminate\Support\Facades\DB;

class RujukanLabService
{
    public function __construct(
        private StatusKunjunganService $statusKunjungan,
        private AntreanService $antrean,
    ) {}

    public function buat(Pemeriksaan $pemeriksaan, array $pemeriksaanLabIds, ?string $catatan, User $oleh): RujukanLab
    {
        return DB::transaction(function () use ($pemeriksaan, $pemeriksaanLabIds, $catatan, $oleh) {
            $pemeriksaanTerkunci = Pemeriksaan::whereKey($pemeriksaan->id)->lockForUpdate()->firstOrFail();

            if ($pemeriksaanTerkunci->dikunci) {
                throw new \InvalidArgumentException('Pemeriksaan sudah dikunci karena tagihan lunas. Rujukan tidak dapat dibuat.');
            }

            $kunjungan = $pemeriksaanTerkunci->kunjungan;

            $rujukan = RujukanLab::create([
                'pemeriksaan_id' => $pemeriksaan->id,
                'dokter_id' => $pemeriksaan->dokter_id,
                'catatan_klinis' => $catatan,
            ]);

            foreach ($pemeriksaanLabIds as $id) {
                RujukanLabDetail::create([
                    'rujukan_lab_id' => $rujukan->id,
                    'pemeriksaan_lab_id' => $id,
                ]);
            }

            // no_permintaan
            $tanggal = now()->format('Ymd');
            $penghitung = Pengaturan::firstOrCreate(
                ['kunci' => 'no_permintaan_lab_terakhir'],
                ['nilai' => '0', 'keterangan' => 'Nomor permintaan lab terakhir', 'created_at' => now(), 'updated_at' => now()],
            );
            $penghitung = Pengaturan::where('kunci', 'no_permintaan_lab_terakhir')->lockForUpdate()->first();
            [$tanggalTerakhir, $nomorTerakhir] = array_pad(explode(':', (string) $penghitung->nilai, 2), 2, '0');
            $nomor = $tanggalTerakhir === $tanggal ? ((int) $nomorTerakhir) + 1 : 1;
            $penghitung->update(['nilai' => "{$tanggal}:{$nomor}"]);
            $noPermintaan = sprintf('LP-%s-%04d', $tanggal, $nomor);

            $permintaan = Permintaan::create([
                'no_permintaan' => $noPermintaan,
                'kunjungan_id' => $kunjungan->id,
                'sumber' => 'rujukan',
                'rujukan_lab_id' => $rujukan->id,
                'dokter_id' => null,
                'petugas_id' => null,
                'status' => 'menunggu',
                'dikunci' => false,
            ]);

            foreach ($pemeriksaanLabIds as $id) {
                $master = PemeriksaanLab::findOrFail($id);
                PermintaanDetail::create([
                    'permintaan_id' => $permintaan->id,
                    'pemeriksaan_lab_id' => $id,
                    'tarif' => $master->tarif,
                ]);
            }

            // antrean LAB
            $poliLab = Poli::where('kode', 'LAB')->firstOrFail();
            $antrean = $this->antrean->ambilNomor($poliLab, $kunjungan);
            $permintaan->update(['antrean_id' => $antrean->id]);

            // status kunjungan mengikuti permintaan lab yang belum terkunci
            $this->statusKunjungan->sinkron($kunjungan, $oleh);

            LogAktivitas::catat($oleh, 'rujukan_lab', 'erm_rujukan_lab', $rujukan->id);

            LabDiminta::dispatch($rujukan);

            return $rujukan->fresh();
        });
    }

    public function batalkan(RujukanLab $rujukan, string $alasan, User $oleh): RujukanLab
    {
        $alasan = trim($alasan);
        if ($alasan === '') {
            throw new \InvalidArgumentException('Alasan pembatalan wajib diisi.');
        }

        return DB::transaction(function () use ($rujukan, $alasan, $oleh) {
            $terkunci = RujukanLab::whereKey($rujukan->id)->lockForUpdate()->firstOrFail();
            $permintaanTerkunci = $terkunci->permintaan()->latest('id')->lockForUpdate()->first();

            if ($permintaanTerkunci === null) {
                throw new \InvalidArgumentException('Rujukan ini tidak memiliki permintaan lab.');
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
            if ($permintaanTerkunci->spesimen()->exists()
                || $permintaanTerkunci->permintaanDetail()->whereNotNull('spesimen_id')->exists()) {
                throw new \InvalidArgumentException('Permintaan sudah memiliki spesimen sehingga tidak dapat dibatalkan.');
            }

            $permintaanTerkunci->update(['status' => 'batal']);

            if ($permintaanTerkunci->antrean_id !== null) {
                Antrean::whereKey($permintaanTerkunci->antrean_id)->update([
                    'status' => 'selesai',
                    'waktu_selesai' => now(),
                ]);
            }

            LogAktivitas::catat($oleh, 'batal_rujukan_lab', 'erm_rujukan_lab', $terkunci->id, ['alasan' => $alasan]);

            $kunjungan = $terkunci->pemeriksaan->kunjungan;
            if ($kunjungan !== null) {
                $this->statusKunjungan->sinkron($kunjungan, $oleh);
            }

            return $terkunci->fresh();
        });
    }
}
