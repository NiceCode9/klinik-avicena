<?php

namespace App\Services\SatuSehat\Payload;

use App\Models\Lab\Hasil;
use App\Models\Registrasi\Kunjungan;
use App\Models\SatuSehat\Sinkronisasi;
use App\Services\SatuSehat\PayloadBuilder;
use App\Services\SatuSehat\PrasyaratBelumLengkapException;
use Carbon\CarbonInterface;

class ObservationLabPayloadBuilder implements PayloadBuilder
{
    private const INTERPRETASI = [
        'normal' => ['code' => 'N', 'display' => 'Normal'],
        'rendah' => ['code' => 'L', 'display' => 'Low'],
        'tinggi' => ['code' => 'H', 'display' => 'High'],
        'kritis' => ['code' => 'AA', 'display' => 'Critical abnormal'],
    ];

    public function bangun(Sinkronisasi $baris): array
    {
        if ($baris->referensi_tabel !== 'lab_hasil') {
            throw new PrasyaratBelumLengkapException('Referensi Observation lab harus hasil lab.');
        }

        /** @var Hasil|null $hasil */
        $hasil = Hasil::with([
            'permintaanDetail.permintaan.kunjungan.pasien',
            'permintaanDetail.permintaan.dokter',
            'permintaanDetail.pemeriksaanLab',
            'parameterLab',
        ])->find($baris->referensi_id);

        $detail = $hasil?->permintaanDetail;
        $permintaan = $detail?->permintaan;
        $kunjungan = $permintaan?->kunjungan;

        if (! $hasil || ! $detail || ! $permintaan || ! $kunjungan || ! $kunjungan->pasien) {
            throw new PrasyaratBelumLengkapException('Hasil/detail/kunjungan lab tidak ditemukan.');
        }

        $pasien = $kunjungan->pasien;

        if (blank($pasien->ihs_number)) {
            throw new PrasyaratBelumLengkapException('IHS Number pasien belum diisi.');
        }

        $encounterId = $this->encounterId($kunjungan);

        if (blank($encounterId)) {
            throw new PrasyaratBelumLengkapException('IHS Encounter belum tersedia untuk Observation.');
        }

        $organizationId = trim((string) config('satusehat.organization_id'));

        if ($organizationId === '') {
            throw new PrasyaratBelumLengkapException('Organization ID SATUSEHAT belum diisi.');
        }

        $parameter = $hasil->parameterLab;

        if (! $parameter) {
            throw new PrasyaratBelumLengkapException('Parameter hasil lab tidak ditemukan.');
        }

        $kodeLoinc = trim((string) $parameter->kode_loinc);
        $namaLoinc = trim((string) ($parameter->nama_loinc ?: $parameter->nama_parameter));

        if ($kodeLoinc === '' || $namaLoinc === '') {
            throw new PrasyaratBelumLengkapException('Kode/nama LOINC parameter lab belum diisi.');
        }

        $serviceRequest = Sinkronisasi::where('jenis_resource', 'ServiceRequest')
            ->where('referensi_tabel', 'lab_permintaan_detail')
            ->where('referensi_id', $detail->id)
            ->where('status', 'berhasil')
            ->whereNotNull('ihs_id')
            ->latest('id')
            ->first();

        if (! $serviceRequest) {
            throw new PrasyaratBelumLengkapException('ServiceRequest hasil lab belum berhasil.');
        }

        $specimen = null;

        if ($detail->spesimen_id !== null) {
            $specimen = Sinkronisasi::where('jenis_resource', 'Specimen')
                ->where('referensi_tabel', 'lab_spesimen')
                ->where('referensi_id', $detail->spesimen_id)
                ->where('status', 'berhasil')
                ->whereNotNull('ihs_id')
                ->latest('id')
                ->first();

            if (! $specimen) {
                throw new PrasyaratBelumLengkapException('Specimen hasil lab belum berhasil.');
            }
        }

        $nilai = trim((string) $hasil->nilai);

        if ($nilai === '') {
            throw new PrasyaratBelumLengkapException('Nilai hasil lab belum diisi.');
        }

        $waktu = $permintaan->dikunci_pada ?? $hasil->created_at ?? now();

        $payload = [
            'resourceType' => 'Observation',
            'identifier' => [[
                'system' => 'http://sys-ids.kemkes.go.id/observation/'.$organizationId,
                'value' => (string) $hasil->id,
            ]],
            'status' => 'final',
            'category' => [[
                'coding' => [[
                    'system' => 'http://terminology.hl7.org/CodeSystem/observation-category',
                    'code' => 'laboratory',
                    'display' => 'Laboratory',
                ]],
            ]],
            'code' => ['coding' => [[
                'system' => 'http://loinc.org',
                'code' => $kodeLoinc,
                'display' => $namaLoinc,
            ]]],
            'subject' => [
                'reference' => 'Patient/'.$pasien->ihs_number,
                'display' => $pasien->nama_lengkap,
            ],
            'encounter' => ['reference' => 'Encounter/'.$encounterId],
            'effectiveDateTime' => $this->waktu($waktu),
            'issued' => $this->waktu($waktu),
            'basedOn' => [['reference' => 'ServiceRequest/'.$serviceRequest->ihs_id]],
        ];

        $performer = $permintaan->dokter?->ihs_practitioner_id;

        if (filled($performer)) {
            $payload['performer'] = [[
                'reference' => 'Practitioner/'.$performer,
                'display' => $permintaan->dokter->nama,
            ]];
        }

        if ($specimen) {
            $payload['specimen'] = ['reference' => 'Specimen/'.$specimen->ihs_id];
        }

        if ($parameter->jenis_nilai === 'kualitatif') {
            $payload['valueString'] = $nilai;
        } else {
            if (! is_numeric($nilai)) {
                throw new PrasyaratBelumLengkapException('Nilai hasil lab numerik tidak valid.');
            }

            $ucum = trim((string) $parameter->satuan_ucum);

            if ($ucum === '') {
                throw new PrasyaratBelumLengkapException('Satuan UCUM parameter lab belum diisi.');
            }

            $payload['valueQuantity'] = [
                'value' => (float) $nilai,
                'unit' => trim((string) ($hasil->satuan ?: $parameter->satuan)) ?: $ucum,
                'system' => 'http://unitsofmeasure.org',
                'code' => $ucum,
            ];
        }

        $interpretasi = self::INTERPRETASI[$hasil->penanda] ?? null;

        if ($interpretasi) {
            $payload['interpretation'] = [[
                'coding' => [[
                    'system' => 'http://terminology.hl7.org/CodeSystem/v3-ObservationInterpretation',
                    'code' => $interpretasi['code'],
                    'display' => $interpretasi['display'],
                ]],
            ]];
        }

        if (filled($hasil->nilai_rujukan)) {
            $payload['referenceRange'] = [['text' => $hasil->nilai_rujukan]];
        }

        return $payload;
    }

    private function encounterId(Kunjungan $kunjungan): ?string
    {
        if (filled($kunjungan->ihs_encounter_id)) {
            return $kunjungan->ihs_encounter_id;
        }

        return Sinkronisasi::where('jenis_resource', 'Encounter')
            ->where('aksi', 'POST')
            ->where('referensi_tabel', 'reg_kunjungan')
            ->where('referensi_id', $kunjungan->id)
            ->where('sub_kunci', 'arrived')
            ->where('status', 'berhasil')
            ->whereNotNull('ihs_id')
            ->latest('id')
            ->value('ihs_id');
    }

    private function waktu(CarbonInterface $waktu): string
    {
        return $waktu->copy()->utc()->format('Y-m-d\TH:i:s+00:00');
    }
}
