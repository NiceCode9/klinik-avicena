<?php

namespace App\Services\SatuSehat\Payload;

use App\Models\Erm\Pemeriksaan;
use App\Models\Master\Dokter;
use App\Models\Master\Lokasi;
use App\Models\Master\Nakes;
use App\Models\Master\Poli;
use App\Models\Registrasi\Kunjungan;
use App\Models\SatuSehat\Sinkronisasi;
use App\Services\SatuSehat\PayloadBuilder;
use App\Services\SatuSehat\PrasyaratBelumLengkapException;
use Carbon\CarbonInterface;

class EncounterPayloadBuilder implements PayloadBuilder
{
    private const KELAS = [
        'system' => 'http://terminology.hl7.org/CodeSystem/v3-ActCode',
        'code' => 'AMB',
        'display' => 'ambulatory',
    ];

    private const TIPE_PARTISIPAN = [
        'coding' => [[
            'system' => 'http://terminology.hl7.org/CodeSystem/v3-ParticipationType',
            'code' => 'ATND',
            'display' => 'attender',
        ]],
    ];

    private const PERAN_DIAGNOSIS = [
        'coding' => [[
            'system' => 'http://terminology.hl7.org/CodeSystem/diagnosis-role',
            'code' => 'DD',
            'display' => 'Discharge diagnosis',
        ]],
    ];

    public function bangun(Sinkronisasi $baris): array
    {
        if ($baris->referensi_tabel !== 'reg_kunjungan') {
            throw new PrasyaratBelumLengkapException('Referensi Encounter harus kunjungan.');
        }

        $tahap = $baris->sub_kunci;
        $aksi = $tahap === 'arrived' ? 'POST' : 'PUT';

        if (! in_array($tahap, ['arrived', 'in-progress', 'finished'], true)) {
            throw new PrasyaratBelumLengkapException("Tahap Encounter tidak dikenal: {$tahap}.");
        }

        if ($baris->aksi !== $aksi) {
            throw new PrasyaratBelumLengkapException("Aksi {$baris->aksi} tidak cocok untuk tahap {$tahap}.");
        }

        $kunjungan = Kunjungan::with(['pasien', 'riwayatStatus', 'pemeriksaan.poli', 'pemeriksaan.dokter', 'permintaan.dokter', 'penjualanUmum.petugas.nakes'])
            ->find($baris->referensi_id);

        if (! $kunjungan) {
            throw new PrasyaratBelumLengkapException('Kunjungan Encounter tidak ditemukan.');
        }

        $konteks = $this->konteks($kunjungan);
        $waktuDatang = $kunjungan->waktu_datang
            ?: $kunjungan->riwayatStatus->firstWhere('status', 'terdaftar')?->waktu
            ?: $kunjungan->created_at;
        $waktuMulai = $kunjungan->waktu_mulai
            ?: $kunjungan->riwayatStatus->firstWhere('status', 'diperiksa')?->waktu;
        $waktuSelesai = $kunjungan->waktu_selesai
            ?: $kunjungan->riwayatStatus->firstWhere('status', 'selesai')?->waktu;

        if (! $waktuDatang) {
            throw new PrasyaratBelumLengkapException('Waktu datang kunjungan belum diisi.');
        }

        if ($tahap !== 'arrived' && ! $waktuMulai) {
            throw new PrasyaratBelumLengkapException('Waktu mulai pemeriksaan belum diisi.');
        }

        if ($tahap === 'finished' && ! $waktuSelesai) {
            throw new PrasyaratBelumLengkapException('Waktu selesai kunjungan belum diisi.');
        }

        if ($tahap !== 'arrived' && blank($baris->ihs_id)) {
            throw new PrasyaratBelumLengkapException('IHS Encounter belum tersedia untuk PUT.');
        }

        $organizationId = trim((string) config('satusehat.organization_id'));

        if ($organizationId === '') {
            throw new PrasyaratBelumLengkapException('Organization ID SATUSEHAT belum diisi.');
        }

        $pasien = $kunjungan->pasien;

        if (! $pasien || blank($pasien->ihs_number)) {
            throw new PrasyaratBelumLengkapException('IHS Number pasien belum diisi.');
        }

        if (blank($kunjungan->no_kunjungan)) {
            throw new PrasyaratBelumLengkapException('Nomor kunjungan belum diisi.');
        }

        if (blank($konteks['practitioner_id'])) {
            throw new PrasyaratBelumLengkapException("IHS Practitioner {$konteks['practitioner_label']} belum diisi.");
        }

        $payload = [
            'resourceType' => 'Encounter',
            'identifier' => [[
                'system' => 'http://sys-ids.kemkes.go.id/encounter/'.$organizationId,
                'value' => $kunjungan->no_kunjungan,
            ]],
            'status' => $tahap,
            'class' => self::KELAS,
            'classHistory' => $this->classHistory($tahap, $waktuDatang, $tahap === 'finished' ? $waktuSelesai : null),
            'serviceType' => $this->serviceType($konteks),
            'subject' => [
                'reference' => 'Patient/'.$pasien->ihs_number,
                'display' => $pasien->nama_lengkap,
            ],
            'participant' => [[
                'type' => [self::TIPE_PARTISIPAN],
                'individual' => [
                    'reference' => 'Practitioner/'.$konteks['practitioner_id'],
                    'display' => $konteks['practitioner_name'],
                ],
            ]],
            'period' => ['start' => $this->waktu($waktuDatang)],
            'location' => $this->location($konteks, $waktuDatang, $tahap === 'finished' ? $waktuSelesai : null),
            'statusHistory' => $this->statusHistory($tahap, $waktuDatang, $waktuMulai, $waktuSelesai),
            'serviceProvider' => ['reference' => 'Organization/'.$organizationId],
        ];

        if ($tahap !== 'arrived') {
            $payload['id'] = $baris->ihs_id;
        }

        if ($tahap === 'finished') {
            $payload['period']['end'] = $this->waktu($waktuSelesai);
            $payload['length'] = [
                'value' => max(0, (int) $waktuDatang->diffInMinutes($waktuSelesai)),
                'unit' => 'min',
                'system' => 'http://unitsofmeasure.org',
                'code' => 'min',
            ];
            $payload['hospitalization'] = $this->hospitalization($kunjungan);
            $payload['diagnosis'] = $this->diagnosis($kunjungan);
        }

        return $payload;
    }

    /**
     * @return array{service_code: string, service_name: string, service_system: string, location_id: string, location_name: string, practitioner_id: ?string, practitioner_name: ?string, practitioner_label: string, service_label: string}
     */
    private function konteks(Kunjungan $kunjungan): array
    {
        return match ($kunjungan->jenis_kunjungan) {
            'poli' => $this->konteksPoli($kunjungan),
            'lab_mandiri' => $this->konteksLab($kunjungan),
            'apotek_umum' => $this->konteksApotek($kunjungan),
            default => throw new PrasyaratBelumLengkapException("Jenis kunjungan {$kunjungan->jenis_kunjungan} belum didukung."),
        };
    }

    private function konteksPoli(Kunjungan $kunjungan): array
    {
        /** @var Pemeriksaan|null $pemeriksaan */
        $pemeriksaan = $kunjungan->pemeriksaan->first();
        $poli = $pemeriksaan?->poli;
        $dokter = $pemeriksaan?->dokter;

        if (! $poli) {
            throw new PrasyaratBelumLengkapException('Poli pemeriksaan belum tersedia.');
        }

        return $this->konteksDariPoli($poli, $dokter);
    }

    private function konteksLab(Kunjungan $kunjungan): array
    {
        $poli = Poli::where('kode', 'LAB')->first();

        if (! $poli) {
            throw new PrasyaratBelumLengkapException('Poli LAB belum tersedia.');
        }

        $dokter = $kunjungan->permintaan->first()?->dokter;

        return $this->konteksDariPoli($poli, $dokter);
    }

    private function konteksApotek(Kunjungan $kunjungan): array
    {
        $lokasi = Lokasi::where('kode', 'APT')->first();

        if (! $lokasi) {
            throw new PrasyaratBelumLengkapException('Lokasi APT belum tersedia.');
        }

        $penjualan = $kunjungan->penjualanUmum->first();
        /** @var Nakes|null $nakes */
        $nakes = $penjualan?->petugas?->nakes;

        return [
            'service_code' => trim((string) config('satusehat.service_type_apotek')),
            'service_name' => trim((string) config('satusehat.nama_service_type_apotek')),
            'service_system' => trim((string) config('satusehat.service_type_apotek_system')),
            'location_id' => (string) $lokasi->ihs_location_id,
            'location_name' => $lokasi->nama,
            'practitioner_id' => $nakes?->ihs_practitioner_id,
            'practitioner_name' => $nakes?->nama ?? $penjualan?->petugas?->nama,
            'practitioner_label' => 'apoteker',
            'service_label' => 'apotek',
        ];
    }

    private function konteksDariPoli(Poli $poli, ?Dokter $dokter): array
    {
        return [
            'service_code' => trim((string) $poli->kode_tipe_pelayanan),
            'service_name' => trim((string) $poli->nama_tipe_pelayanan),
            'service_system' => trim((string) config('satusehat.service_type_system')),
            'location_id' => (string) $poli->ihs_location_id,
            'location_name' => $poli->nama,
            'practitioner_id' => $dokter?->ihs_practitioner_id,
            'practitioner_name' => $dokter?->nama,
            'practitioner_label' => 'dokter',
            'service_label' => 'poli',
        ];
    }

    /**
     * @param  array{service_code: string, service_name: string, service_system: string, location_id: string, location_name: string, practitioner_id: ?string, practitioner_name: ?string, practitioner_label: string, service_label: string}  $konteks
     * @return array{coding: array<int, array{system: string, code: string, display: string}>}
     */
    private function serviceType(array $konteks): array
    {
        $system = trim((string) $konteks['service_system']);

        if ($system === '') {
            throw new PrasyaratBelumLengkapException('System serviceType SATUSEHAT belum diisi.');
        }

        if ($konteks['service_code'] === '') {
            throw new PrasyaratBelumLengkapException("Kode serviceType {$konteks['service_label']} belum diisi.");
        }

        $display = $konteks['service_name'] !== ''
            ? $konteks['service_name']
            : $konteks['service_code'];

        return ['coding' => [[
            'system' => $system,
            'code' => $konteks['service_code'],
            'display' => $display,
        ]]];
    }

    /**
     * @param  array{service_code: string, service_name: string, service_system: string, location_id: string, location_name: string, practitioner_id: ?string, practitioner_name: ?string, practitioner_label: string, service_label: string}  $konteks
     * @return array<int, array<string, mixed>>
     */
    private function location(array $konteks, CarbonInterface $mulai, ?CarbonInterface $selesai): array
    {
        if ($konteks['location_id'] === '') {
            throw new PrasyaratBelumLengkapException("IHS Location {$konteks['service_label']} belum diisi.");
        }

        $item = [
            'location' => [
                'reference' => 'Location/'.$konteks['location_id'],
                'display' => $konteks['location_name'],
            ],
            'period' => ['start' => $this->waktu($mulai)],
        ];

        if ($selesai) {
            $item['period']['end'] = $this->waktu($selesai);
        }

        return [$item];
    }

    private function classHistory(string $tahap, CarbonInterface $mulai, ?CarbonInterface $selesai): array
    {
        $item = [
            'class' => self::KELAS,
            'period' => ['start' => $this->waktu($mulai)],
        ];

        if ($tahap === 'finished' && $selesai) {
            $item['period']['end'] = $this->waktu($selesai);
        }

        return [$item];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function statusHistory(string $tahap, CarbonInterface $datang, ?CarbonInterface $mulai, ?CarbonInterface $selesai): array
    {
        $hasil = [[
            'status' => 'arrived',
            'period' => ['start' => $this->waktu($datang)],
        ]];

        if ($tahap !== 'arrived' && $mulai) {
            $hasil[0]['period']['end'] = $this->waktu($mulai);
            $hasil[] = [
                'status' => 'in-progress',
                'period' => ['start' => $this->waktu($mulai)],
            ];
        }

        if ($tahap === 'finished' && $selesai) {
            $hasil[count($hasil) - 1]['period']['end'] = $this->waktu($selesai);
            $hasil[] = [
                'status' => 'finished',
                'period' => [
                    'start' => $this->waktu($selesai),
                    'end' => $this->waktu($selesai),
                ],
            ];
        }

        return $hasil;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function diagnosis(Kunjungan $kunjungan): array
    {
        $pemeriksaan = $kunjungan->pemeriksaan->first();

        if (! $pemeriksaan) {
            throw new PrasyaratBelumLengkapException('Pemeriksaan untuk diagnosis Encounter belum tersedia.');
        }

        $diagnosis = $pemeriksaan->diagnosis()
            ->with('icd10')
            ->orderByRaw("CASE WHEN jenis = 'primer' THEN 0 ELSE 1 END")
            ->orderBy('id')
            ->get();

        if (! $diagnosis || $diagnosis->isEmpty()) {
            throw new PrasyaratBelumLengkapException('Diagnosis Encounter finished belum tersedia.');
        }

        $hasil = [];

        foreach ($diagnosis as $index => $item) {
            $condition = Sinkronisasi::where('jenis_resource', 'Condition')
                ->where('referensi_tabel', 'erm_diagnosis')
                ->where('aksi', 'POST')
                ->where('referensi_id', $item->id)
                ->where('status', 'berhasil')
                ->whereNotNull('ihs_id')
                ->latest('id')
                ->first();

            if (! $condition) {
                $kode = $item->icd10?->kode ?? $item->id;
                throw new PrasyaratBelumLengkapException("Condition diagnosis {$kode} belum berhasil.");
            }

            $hasil[] = [
                'condition' => [
                    'reference' => 'Condition/'.$condition->ihs_id,
                    'display' => $item->icd10?->nama_diagnosis,
                ],
                'use' => self::PERAN_DIAGNOSIS,
                'rank' => $index + 1,
            ];
        }

        return $hasil;
    }

    /**
     * @return array<string, mixed>
     */
    private function hospitalization(Kunjungan $kunjungan): array
    {
        $peta = config('satusehat.cara_keluar.'.(string) $kunjungan->kode_cara_keluar);

        if (! is_array($peta) || blank($peta['system'] ?? null) || blank($peta['code'] ?? null) || blank($peta['display'] ?? null)) {
            throw new PrasyaratBelumLengkapException('Cara keluar kunjungan belum dipetakan.');
        }

        $disposisi = ['coding' => [[
            'system' => $peta['system'],
            'code' => $peta['code'],
            'display' => $peta['display'],
        ]]];

        if (! empty($peta['text'])) {
            $disposisi['text'] = $peta['text'];
        }

        return ['dischargeDisposition' => $disposisi];
    }

    private function waktu(CarbonInterface $waktu): string
    {
        return $waktu->copy()->utc()->format('Y-m-d\TH:i:s+00:00');
    }
}
