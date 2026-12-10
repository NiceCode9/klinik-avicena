<?php

namespace App\Services\SatuSehat\Payload;

use App\Models\Erm\Diagnosis;
use App\Models\SatuSehat\Sinkronisasi;
use App\Services\SatuSehat\PayloadBuilder;
use App\Services\SatuSehat\PrasyaratBelumLengkapException;

class ConditionPayloadBuilder implements PayloadBuilder
{
    public function bangun(Sinkronisasi $baris): array
    {
        if ($baris->referensi_tabel !== 'erm_diagnosis') {
            throw new PrasyaratBelumLengkapException('Referensi Condition harus diagnosis.');
        }

        $diagnosis = Diagnosis::with(['pemeriksaan.kunjungan.pasien', 'icd10'])
            ->find($baris->referensi_id);

        if (! $diagnosis) {
            throw new PrasyaratBelumLengkapException('Diagnosis Condition tidak ditemukan.');
        }

        $kunjungan = $diagnosis->pemeriksaan?->kunjungan;

        if (! $kunjungan) {
            throw new PrasyaratBelumLengkapException('Kunjungan untuk diagnosis belum tersedia.');
        }

        $pasien = $kunjungan->pasien;

        if (! $pasien || blank($pasien->ihs_number)) {
            throw new PrasyaratBelumLengkapException('IHS Number pasien belum diisi.');
        }

        $encounterId = $kunjungan->ihs_encounter_id ?: $this->encounterBerhasil($kunjungan->id);

        if (blank($encounterId)) {
            throw new PrasyaratBelumLengkapException('IHS Encounter belum tersedia untuk Condition.');
        }

        $organizationId = trim((string) config('satusehat.organization_id'));

        if ($organizationId === '') {
            throw new PrasyaratBelumLengkapException('Organization ID SATUSEHAT belum diisi.');
        }

        $icd10 = $diagnosis->icd10;

        if (! $icd10) {
            throw new PrasyaratBelumLengkapException('Kode/nama ICD-10 diagnosis belum diisi.');
        }

        $kodeIcd10 = trim((string) $icd10->kode);
        $namaIcd10 = trim((string) $icd10->nama_diagnosis);

        if ($kodeIcd10 === '' || $namaIcd10 === '') {
            throw new PrasyaratBelumLengkapException('Kode/nama ICD-10 diagnosis belum diisi.');
        }

        return [
            'resourceType' => 'Condition',
            'identifier' => [[
                'system' => 'http://sys-ids.kemkes.go.id/condition/'.$organizationId,
                'value' => (string) $diagnosis->id,
            ]],
            'clinicalStatus' => [
                'coding' => [[
                    'system' => 'http://terminology.hl7.org/CodeSystem/condition-clinical',
                    'code' => 'active',
                    'display' => 'Active',
                ]],
            ],
            'category' => [[
                'coding' => [[
                    'system' => 'http://terminology.hl7.org/CodeSystem/condition-category',
                    'code' => 'encounter-diagnosis',
                    'display' => 'Encounter Diagnosis',
                ]],
            ]],
            'code' => [
                'coding' => [[
                    'system' => 'http://hl7.org/fhir/sid/icd-10',
                    'code' => $kodeIcd10,
                    'display' => $namaIcd10,
                ]],
                'text' => $namaIcd10,
            ],
            'subject' => [
                'reference' => 'Patient/'.$pasien->ihs_number,
                'display' => $pasien->nama_lengkap,
            ],
            'encounter' => [
                'reference' => 'Encounter/'.$encounterId,
            ],
        ];
    }

    private function encounterBerhasil(int $kunjunganId): ?string
    {
        $encounter = Sinkronisasi::where('jenis_resource', 'Encounter')
            ->where('aksi', 'POST')
            ->where('referensi_tabel', 'reg_kunjungan')
            ->where('referensi_id', $kunjunganId)
            ->where('sub_kunci', 'arrived')
            ->where('status', 'berhasil')
            ->whereNotNull('ihs_id')
            ->latest('id')
            ->first();

        return $encounter?->ihs_id;
    }
}
