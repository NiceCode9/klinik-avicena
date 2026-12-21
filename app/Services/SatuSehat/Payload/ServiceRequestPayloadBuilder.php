<?php

namespace App\Services\SatuSehat\Payload;

use App\Models\Lab\PermintaanDetail;
use App\Models\Master\PemeriksaanLab;
use App\Models\Registrasi\Kunjungan;
use App\Models\SatuSehat\Sinkronisasi;
use App\Services\SatuSehat\PayloadBuilder;
use App\Services\SatuSehat\PrasyaratBelumLengkapException;
use Carbon\CarbonInterface;

class ServiceRequestPayloadBuilder implements PayloadBuilder
{
    public function bangun(Sinkronisasi $baris): array
    {
        if ($baris->referensi_tabel !== 'lab_permintaan_detail') {
            throw new PrasyaratBelumLengkapException('Referensi ServiceRequest harus detail permintaan lab.');
        }

        /** @var PermintaanDetail|null $detail */
        $detail = PermintaanDetail::with([
            'permintaan.kunjungan.pasien',
            'permintaan.dokter',
            'permintaan.rujukanLab.dokter',
            'permintaan.petugas.nakes',
            'pemeriksaanLab',
        ])->find($baris->referensi_id);

        if (! $detail || ! $detail->permintaan || ! $detail->pemeriksaanLab) {
            throw new PrasyaratBelumLengkapException('Detail pemeriksaan lab tidak ditemukan.');
        }

        $permintaan = $detail->permintaan;
        $kunjungan = $permintaan->kunjungan;

        if (! $kunjungan || ! $kunjungan->pasien) {
            throw new PrasyaratBelumLengkapException('Kunjungan/pasien permintaan lab tidak ditemukan.');
        }

        $pasien = $kunjungan->pasien;

        if (blank($pasien->ihs_number)) {
            throw new PrasyaratBelumLengkapException('IHS Number pasien belum diisi.');
        }

        $encounterId = $this->encounterId($kunjungan);

        if (blank($encounterId)) {
            throw new PrasyaratBelumLengkapException('IHS Encounter belum tersedia untuk ServiceRequest.');
        }

        $organizationId = trim((string) config('satusehat.organization_id'));

        if ($organizationId === '') {
            throw new PrasyaratBelumLengkapException('Organization ID SATUSEHAT belum diisi.');
        }

        /** @var PemeriksaanLab $pemeriksaan */
        $pemeriksaan = $detail->pemeriksaanLab;
        $kodeLoinc = trim((string) $pemeriksaan->kode_loinc);
        $namaLoinc = trim((string) ($pemeriksaan->nama_loinc ?: $pemeriksaan->nama));

        if ($kodeLoinc === '' || $namaLoinc === '') {
            throw new PrasyaratBelumLengkapException('Kode/nama LOINC pemeriksaan lab belum diisi.');
        }

        $performer = $permintaan->dokter;
        if (! $performer || blank($performer->ihs_practitioner_id)) {
            throw new PrasyaratBelumLengkapException('performer/requester (dokter lab) belum ditetapkan atau belum ber-IHS.');
        }

        $dokter = $permintaan->sumber === 'rujukan'
            ? $permintaan->rujukanLab?->dokter
            : $permintaan->dokter;

        if (! $dokter || blank($dokter->ihs_practitioner_id)) {
            throw new PrasyaratBelumLengkapException('IHS Practitioner requester lab belum diisi.');
        }

        $waktu = $detail->created_at ?? now();

        return [
            'resourceType' => 'ServiceRequest',
            'identifier' => [[
                'system' => 'http://sys-ids.kemkes.go.id/servicerequest/'.$organizationId,
                'value' => (string) $detail->id,
            ]],
            'status' => 'active',
            'intent' => 'original-order',
            'priority' => 'routine',
            'category' => [[
                'coding' => [[
                    'system' => 'http://snomed.info/sct',
                    'code' => '108252007',
                    'display' => 'Laboratory procedure',
                ]],
            ]],
            'code' => [
                'coding' => [[
                    'system' => 'http://loinc.org',
                    'code' => $kodeLoinc,
                    'display' => $namaLoinc,
                ]],
                'text' => $pemeriksaan->nama,
            ],
            'subject' => [
                'reference' => 'Patient/'.$pasien->ihs_number,
                'display' => $pasien->nama_lengkap,
            ],
            'encounter' => ['reference' => 'Encounter/'.$encounterId],
            'occurrenceDateTime' => $this->waktu($waktu),
            'authoredOn' => $this->waktu($waktu),
            'requester' => [
                'reference' => 'Practitioner/'.$dokter->ihs_practitioner_id,
                'display' => $dokter->nama,
            ],
            'performer' => [[
                'reference' => 'Practitioner/'.$performer->ihs_practitioner_id,
                'display' => $performer->nama,
            ]],
            'reasonCode' => [['text' => $pemeriksaan->nama]],
        ];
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
