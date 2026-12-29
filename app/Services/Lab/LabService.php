<?php

namespace App\Services\Lab;

use App\Events\LabDikunci;
use App\Models\Lab\Hasil;
use App\Models\Lab\Permintaan;
use App\Models\Lab\PermintaanDetail;
use App\Models\Master\Dokter;
use App\Models\Master\ParameterLab;
use App\Models\Registrasi\Antrean;
use App\Models\Registrasi\Kunjungan;
use App\Models\Sys\LogAktivitas;
use App\Models\User;
use App\Services\Billing\TagihanService;
use App\Services\Erm\Exceptions\DataTerkunciException;
use App\Services\Registrasi\StatusKunjunganService;
use App\Services\SatuSehat\SinkronisasiService;
use Illuminate\Support\Facades\DB;

class LabService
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
                if ($antrean !== null && $antrean->status === 'menunggu') {
                    $antrean->update(['status' => 'dipanggil', 'waktu_panggil' => now()]);
                    $antrean->refresh();
                }
                if ($antrean !== null && in_array($antrean->status, ['menunggu', 'dipanggil'], true)) {
                    $antrean->update(['status' => 'dilayani']);
                }
            }

            if ($oleh !== null) {
                LogAktivitas::catat($oleh, 'mulai_proses_lab', 'lab_permintaan', $terkunci->id);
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
                LogAktivitas::catat($oleh, 'ubah_dokter_lab', 'lab_permintaan', $terkunci->id, ['dokter_id' => $dokter->id]);
            }

            return $terkunci->fresh();
        });
    }

    public function simpanHasil($sumber, $data = [], ?User $oleh = null): mixed
    {
        if ($data instanceof User) {
            $oleh = $data;
            $data = [];
        }
        if (! is_array($data)) {
            $data = [];
        }

        $detail = $this->resolveDetail($sumber, $data);

        return DB::transaction(function () use ($detail, $data, $oleh) {
            $terkunciDetail = PermintaanDetail::whereKey($detail->id)->lockForUpdate()->firstOrFail();
            $permintaan = Permintaan::whereKey($terkunciDetail->permintaan_id)->lockForUpdate()->firstOrFail();

            if ($permintaan->dikunci) {
                throw new DataTerkunciException;
            }

            // D22: hasil hanya boleh disimpan setelah spesimen diterima;
            // detail tanpa spesimen tertaut sama sekali juga ditolak.
            $spesimen = $terkunciDetail->spesimen()->first();
            if ($spesimen === null || $spesimen->status !== 'diterima') {
                throw new \InvalidArgumentException('Hasil lab hanya dapat disimpan setelah spesimen diterima.');
            }

            $baris = $this->ekstrakHasil($terkunciDetail, $data);

            $hasilTersimpan = [];
            foreach ($baris as $row) {
                $parameterLabId = (int) ($row['parameter_lab_id'] ?? 0);
                $parameter = ParameterLab::findOrFail($parameterLabId);
                $terdaftar = $terkunciDetail->pemeriksaanLab
                    ->parameterLab()
                    ->whereKey($parameter->id)
                    ->exists();
                if (! $terdaftar) {
                    throw new \InvalidArgumentException('Parameter lab tidak sesuai dengan pemeriksaan.');
                }

                $nilai = (string) ($row['nilai'] ?? '');
                $satuan = array_key_exists('satuan', $row) && $row['satuan'] !== null
                    ? (string) $row['satuan']
                    : $parameter->satuan;
                $jenisKelamin = $permintaan->kunjungan?->pasien?->jenis_kelamin;
                [$minRujukan, $maxRujukan] = self::rentangUntuk($parameter, $jenisKelamin);
                $nilaiRujukan = array_key_exists('nilai_rujukan', $row) && $row['nilai_rujukan'] !== null
                    ? (string) $row['nilai_rujukan']
                    : $this->formatNilaiRujukan($parameter, $jenisKelamin);
                $penanda = self::tentukanPenanda($nilai, $minRujukan, $maxRujukan);

                $hasil = Hasil::updateOrCreate(
                    [
                        'permintaan_detail_id' => $terkunciDetail->id,
                        'parameter_lab_id' => $parameter->id,
                    ],
                    [
                        'nilai' => $nilai,
                        'satuan' => $satuan,
                        'nilai_rujukan' => $nilaiRujukan,
                        'penanda' => $penanda,
                        'diinput_oleh' => $oleh?->id,
                    ],
                );

                $hasilTersimpan[] = $hasil->fresh();
            }

            if ($oleh !== null) {
                LogAktivitas::catat($oleh, 'simpan_hasil_lab', 'lab_hasil', $hasilTersimpan[0]->id ?? null);
            }

            return count($hasilTersimpan) === 1 ? $hasilTersimpan[0] : $hasilTersimpan;
        });
    }

    /**
     * Simpan hasil beberapa detail sekaligus dalam satu transaksi.
     *
     * Setiap detail wajib milik permintaan ini; bila satu nilai gagal
     * divalidasi, seluruh penyimpanan dibatalkan (tidak ada simpan parsial).
     *
     * @param  array<int|string, mixed>  $hasil  detail_id => [parameter_lab_id => nilai]
     */
    public function simpanHasilPermintaan(Permintaan $permintaan, array $hasil, ?User $oleh = null): void
    {
        DB::transaction(function () use ($permintaan, $hasil, $oleh) {
            $terkunci = Permintaan::whereKey($permintaan->id)->lockForUpdate()->firstOrFail();

            if ($terkunci->dikunci) {
                throw new DataTerkunciException;
            }

            foreach ($hasil as $detailId => $params) {
                $detail = $terkunci->permintaanDetail()->whereKey((int) $detailId)->first();

                if ($detail === null) {
                    throw new \InvalidArgumentException('Detail lab tidak termasuk permintaan ini.');
                }

                if (! is_array($params)) {
                    throw new \InvalidArgumentException('Hasil lab tidak valid.');
                }

                foreach ($params as $parameterId => $nilai) {
                    if ($nilai !== null && ! is_scalar($nilai)) {
                        throw new \InvalidArgumentException('Hasil lab tidak valid.');
                    }

                    if (trim((string) $nilai) === '') {
                        continue;
                    }

                    $this->simpanHasil($detail, [
                        'parameter_lab_id' => (int) $parameterId,
                        'nilai' => $nilai,
                    ], $oleh);
                }
            }
        });
    }

    public function kunci($sumber, $arg1 = null, $arg2 = null, $arg3 = null): Permintaan
    {
        $oleh = null;
        $dokter = null;
        foreach ([$arg1, $arg2, $arg3] as $arg) {
            if ($arg instanceof User) {
                $oleh = $arg;
            } elseif ($arg instanceof Dokter) {
                $dokter = $arg;
            }
        }

        $permintaan = $sumber instanceof Permintaan
            ? $sumber
            : ($sumber instanceof PermintaanDetail ? $sumber->permintaan : Permintaan::findOrFail((int) $sumber));

        return DB::transaction(function () use ($permintaan, $oleh, $dokter) {
            $terkunci = Permintaan::whereKey($permintaan->id)->lockForUpdate()->firstOrFail();

            if ($terkunci->dikunci) {
                throw new DataTerkunciException;
            }

            if ($terkunci->status !== 'diproses') {
                throw new \InvalidArgumentException('Hasil lab hanya dapat dikunci dari status diproses.');
            }

            if ($dokter !== null) {
                $terkunci->dokter_id = $dokter->id;
            }

            if ($terkunci->dokter_id === null) {
                throw new \InvalidArgumentException('Dokter lab wajib diisi sebelum hasil dikunci.');
            }

            // semua parameter pada panel setiap detail wajib punya hasil
            $details = $terkunci->permintaanDetail()->with(['hasil', 'pemeriksaanLab.parameterLab'])->get();
            foreach ($details as $detail) {
                $parameterIds = $detail->pemeriksaanLab?->parameterLab->pluck('id') ?? collect();
                $terisi = $detail->hasil->pluck('parameter_lab_id');

                if ($parameterIds->isEmpty() || $parameterIds->diff($terisi)->isNotEmpty()) {
                    throw new \InvalidArgumentException('Semua parameter setiap pemeriksaan harus memiliki hasil sebelum dikunci.');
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

            if ($oleh !== null && $kunjungan !== null) {
                $this->tagihan->susunLab($kunjungan);
                $this->statusKunjungan->sinkron($kunjungan, $oleh);
            }

            if ($oleh !== null) {
                LogAktivitas::catat($oleh, 'kunci_hasil_lab', 'lab_permintaan', $terkunci->id);
            }

            app(SinkronisasiService::class)
                ->jadwalkanPembaruanServiceRequest($terkunci);

            LabDikunci::dispatch($terkunci);

            return $terkunci->fresh();
        });
    }

    public static function tentukanPenanda($nilai, $min = null, $max = null): ?string
    {
        if (! is_numeric($nilai)) {
            return null;
        }
        if ($min !== null && ! is_numeric($min)) {
            return null;
        }
        if ($max !== null && ! is_numeric($max)) {
            return null;
        }

        $v = (float) $nilai;

        if ($min !== null && $v < (float) $min) {
            return 'rendah';
        }
        if ($max !== null && $v > (float) $max) {
            return 'tinggi';
        }

        return 'normal';
    }

    /**
     * Rentang rujukan sesuai jenis kelamin pasien ('P' memakai kolom perempuan,
     * sisi yang kosong kembali ke rentang laki-laki).
     *
     * @return array{0: mixed, 1: mixed}
     */
    public static function rentangUntuk(ParameterLab $parameter, ?string $jenisKelamin): array
    {
        if ($jenisKelamin === 'P') {
            return [
                $parameter->nilai_rujukan_min_perempuan ?? $parameter->nilai_rujukan_min,
                $parameter->nilai_rujukan_max_perempuan ?? $parameter->nilai_rujukan_max,
            ];
        }

        return [$parameter->nilai_rujukan_min, $parameter->nilai_rujukan_max];
    }

    private function resolveDetail($sumber, array $data): PermintaanDetail
    {
        if ($sumber instanceof PermintaanDetail) {
            return $sumber;
        }
        if ($sumber instanceof Permintaan) {
            if (isset($data['permintaan_detail_id'])) {
                return PermintaanDetail::findOrFail((int) $data['permintaan_detail_id']);
            }
            if (isset($data['detail_id'])) {
                return PermintaanDetail::findOrFail((int) $data['detail_id']);
            }
            $details = $sumber->permintaanDetail()->get();
            if ($details->count() === 1) {
                return $details->first();
            }
            throw new \InvalidArgumentException('Permintaan memiliki lebih dari satu detail; sebutkan detail_id.');
        }
        if (is_int($sumber) || (is_string($sumber) && ctype_digit($sumber))) {
            return PermintaanDetail::findOrFail((int) $sumber);
        }
        throw new \InvalidArgumentException('Sumber simpan hasil tidak valid.');
    }

    private function ekstrakHasil(PermintaanDetail $detail, array $data): array
    {
        if (isset($data['hasil']) && is_array($data['hasil'])) {
            $baris = [];
            foreach ($data['hasil'] as $item) {
                if (is_array($item)) {
                    $baris = array_merge($baris, $this->ekstrakHasil($detail, $item));
                } else {
                    $baris[] = [
                        'parameter_lab_id' => null,
                        'nilai' => $item,
                    ];
                }
            }
            // resolve parameter id jika kosong lewat detail
            foreach ($baris as $i => $row) {
                if (empty($row['parameter_lab_id'])) {
                    $params = $detail->pemeriksaanLab->parameterLab;
                    if (isset($params[$i])) {
                        $baris[$i]['parameter_lab_id'] = $params[$i]->id;
                    }
                }
            }

            return $baris;
        }

        if (isset($data['parameter_lab_id'])) {
            return [[
                'parameter_lab_id' => $data['parameter_lab_id'],
                'nilai' => $data['nilai'] ?? null,
                'satuan' => $data['satuan'] ?? null,
                'nilai_rujukan' => $data['nilai_rujukan'] ?? null,
            ]];
        }

        // kunci numerik -> id parameter
        $numerik = [];
        foreach ($data as $k => $v) {
            if ((is_int($k) || (is_string($k) && ctype_digit($k))) && ! in_array($k, ['nilai', 'satuan'], true)) {
                $numerik[$k] = $v;
            }
        }
        if ($numerik !== [] && ! isset($data['nilai'])) {
            $baris = [];
            foreach ($numerik as $paramId => $nilai) {
                $baris[] = ['parameter_lab_id' => $paramId, 'nilai' => $nilai];
            }

            return $baris;
        }

        if (isset($data['nilai'])) {
            $params = $detail->pemeriksaanLab->parameterLab;
            if ($params->count() === 1) {
                return [[
                    'parameter_lab_id' => $params->first()->id,
                    'nilai' => $data['nilai'],
                    'satuan' => $data['satuan'] ?? null,
                    'nilai_rujukan' => $data['nilai_rujukan'] ?? null,
                ]];
            }
        }

        throw new \InvalidArgumentException('Data hasil lab tidak valid.');
    }

    private function formatNilaiRujukan(ParameterLab $parameter, ?string $jenisKelamin = null): ?string
    {
        [$min, $max] = self::rentangUntuk($parameter, $jenisKelamin);
        if ($min === null && $max === null) {
            return $parameter->keterangan_rujukan;
        }

        return trim(($min !== null ? $min : '').' - '.($max !== null ? $max : ''));
    }
}
