<?php

namespace App\Services\SatuSehat\Payload;

use App\Models\Registrasi\Kunjungan;
use App\Models\Registrasi\Ttv;
use App\Models\SatuSehat\Sinkronisasi;
use App\Services\SatuSehat\PayloadBuilder;
use App\Services\SatuSehat\PrasyaratBelumLengkapException;
use Carbon\CarbonInterface;

class ObservationTtvPayloadBuilder implements PayloadBuilder
{
    public function bangun(Sinkronisasi $baris): array
    {
        if ($baris->referensi_tabel !== 'reg_ttv') {
            throw new PrasyaratBelumLengkapException('Referensi Observation TTV harus data TTV.');
        }

        /** @var Ttv|null $ttv */
        $ttv = Ttv::with(['kunjungan.pasien', 'perawat.nakes'])->find($baris->referensi_id);
        $kunjungan = $ttv?->kunjungan;

        if (! $ttv || ! $kunjungan || ! $kunjungan->pasien) {
            throw new PrasyaratBelumLengkapException('Data TTV/kunjungan/pasien tidak ditemukan.');
        }

        $konfigurasi = config('satusehat.ttv.'.$baris->sub_kunci);

        if (! is_array($konfigurasi)) {
            throw new PrasyaratBelumLengkapException("Konfigurasi TTV {$baris->sub_kunci} belum tersedia.");
        }

        $pasien = $kunjungan->pasien;

        if (blank($pasien->ihs_number)) {
            throw new PrasyaratBelumLengkapException('IHS Number pasien belum diisi.');
        }

        $encounterId = $this->encounterId($kunjungan);

        if (blank($encounterId)) {
            throw new PrasyaratBelumLengkapException('IHS Encounter belum tersedia untuk Observation TTV.');
        }

        $organizationId = trim((string) config('satusehat.organization_id'));

        if ($organizationId === '') {
            throw new PrasyaratBelumLengkapException('Organization ID SATUSEHAT belum diisi.');
        }

        $waktu = $ttv->created_at ?? now();
        $payload = [
            'resourceType' => 'Observation',
            'identifier' => [[
                'system' => 'http://sys-ids.kemkes.go.id/observation/'.$organizationId,
                'value' => $ttv->id.'-'.$baris->sub_kunci,
            ]],
            'status' => 'final',
            'category' => [[
                'coding' => [[
                    'system' => 'http://terminology.hl7.org/CodeSystem/observation-category',
                    'code' => 'vital-signs',
                    'display' => 'Vital Signs',
                ]],
            ]],
            'code' => ['coding' => [[
                'system' => 'http://loinc.org',
                'code' => $konfigurasi['code'],
                'display' => $konfigurasi['display'],
            ]]],
            'subject' => [
                'reference' => 'Patient/'.$pasien->ihs_number,
                'display' => $pasien->nama_lengkap,
            ],
            'encounter' => ['reference' => 'Encounter/'.$encounterId],
            'effectiveDateTime' => $this->waktu($waktu),
            'issued' => $this->waktu($waktu),
        ];

        $perawat = $ttv->perawat?->nakes;

        if (filled($perawat?->ihs_practitioner_id)) {
            $payload['performer'] = [[
                'reference' => 'Practitioner/'.$perawat->ihs_practitioner_id,
                'display' => $perawat->nama,
            ]];
        }

        if ($baris->sub_kunci === 'tekanan_darah') {
            $komponen = [];

            foreach ($konfigurasi['components'] as $komponenKonfigurasi) {
                $nilai = $ttv->{$komponenKonfigurasi['field']};

                if (blank($nilai)) {
                    throw new PrasyaratBelumLengkapException('Nilai tekanan darah sistolik/diastolik belum lengkap.');
                }

                $komponen[] = [
                    'code' => ['coding' => [[
                        'system' => 'http://loinc.org',
                        'code' => $komponenKonfigurasi['code'],
                        'display' => $komponenKonfigurasi['display'],
                    ]]],
                    'valueQuantity' => $this->kuantitas($nilai, $komponenKonfigurasi),
                ];
            }

            $payload['component'] = $komponen;

            return $payload;
        }

        $nilai = $ttv->{$konfigurasi['field']};

        if (blank($nilai)) {
            throw new PrasyaratBelumLengkapException("Nilai TTV {$baris->sub_kunci} belum diisi.");
        }

        $payload['valueQuantity'] = $this->kuantitas($nilai, $konfigurasi);

        return $payload;
    }

    private function kuantitas(mixed $nilai, array $konfigurasi): array
    {
        return [
            'value' => (float) $nilai,
            'unit' => $konfigurasi['unit'],
            'system' => 'http://unitsofmeasure.org',
            'code' => $konfigurasi['ucum'],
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
