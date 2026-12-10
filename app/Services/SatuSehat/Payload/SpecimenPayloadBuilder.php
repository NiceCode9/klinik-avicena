<?php

namespace App\Services\SatuSehat\Payload;

use App\Models\Lab\Spesimen;
use App\Models\Master\Terminologi;
use App\Models\Registrasi\Kunjungan;
use App\Models\SatuSehat\Sinkronisasi;
use App\Services\SatuSehat\PayloadBuilder;
use App\Services\SatuSehat\PrasyaratBelumLengkapException;
use Carbon\CarbonInterface;

class SpecimenPayloadBuilder implements PayloadBuilder
{
    public function bangun(Sinkronisasi $baris): array
    {
        if ($baris->referensi_tabel !== 'lab_spesimen') {
            throw new PrasyaratBelumLengkapException('Referensi Specimen harus data spesimen lab.');
        }

        /** @var Spesimen|null $spesimen */
        $spesimen = Spesimen::with([
            'permintaan.kunjungan.pasien',
            'permintaanDetail',
            'pengambil.nakes',
        ])->find($baris->referensi_id);

        if (! $spesimen || ! $spesimen->permintaan) {
            throw new PrasyaratBelumLengkapException('Spesimen lab tidak ditemukan.');
        }

        $kunjungan = $spesimen->permintaan->kunjungan;

        if (! $kunjungan || ! $kunjungan->pasien) {
            throw new PrasyaratBelumLengkapException('Kunjungan/pasien spesimen tidak ditemukan.');
        }

        $pasien = $kunjungan->pasien;

        if (blank($pasien->ihs_number)) {
            throw new PrasyaratBelumLengkapException('IHS Number pasien belum diisi.');
        }

        $encounterId = $this->encounterId($kunjungan);

        if (blank($encounterId)) {
            throw new PrasyaratBelumLengkapException('IHS Encounter belum tersedia untuk Specimen.');
        }

        $organizationId = trim((string) config('satusehat.organization_id'));

        if ($organizationId === '') {
            throw new PrasyaratBelumLengkapException('Organization ID SATUSEHAT belum diisi.');
        }

        if (! in_array($spesimen->status, ['diambil', 'diterima'], true)) {
            throw new PrasyaratBelumLengkapException('Spesimen belum diambil/diterima.');
        }

        $kode = trim((string) $spesimen->kode_spesimen);
        $nama = trim((string) $spesimen->nama_spesimen);

        if ($kode === '' || strtoupper($kode) === 'UNSPECIFIED') {
            throw new PrasyaratBelumLengkapException('Kode spesimen SNOMED belum diisi (UNSPECIFIED).');
        }

        $snomed = Terminologi::where('sistem', 'snomed')
            ->where('kode', $kode)
            ->where('aktif', true)
            ->exists();

        if (! $snomed) {
            throw new PrasyaratBelumLengkapException("Kode spesimen {$kode} bukan SNOMED aktif.");
        }

        $waktu = $spesimen->waktu_pengambilan;

        if (! $waktu) {
            throw new PrasyaratBelumLengkapException('Waktu pengambilan spesimen belum diisi.');
        }

        $detailIds = $spesimen->permintaanDetail->pluck('id');

        if ($detailIds->isEmpty()) {
            throw new PrasyaratBelumLengkapException('Spesimen belum tertaut ke detail pemeriksaan.');
        }

        $serviceRequests = Sinkronisasi::where('jenis_resource', 'ServiceRequest')
            ->where('referensi_tabel', 'lab_permintaan_detail')
            ->whereIn('referensi_id', $detailIds)
            ->where('status', 'berhasil')
            ->whereNotNull('ihs_id')
            ->get();

        if ($serviceRequests->pluck('referensi_id')->unique()->count() < $detailIds->unique()->count()) {
            throw new PrasyaratBelumLengkapException('ServiceRequest untuk spesimen belum berhasil.');
        }

        $payload = [
            'resourceType' => 'Specimen',
            'identifier' => [[
                'system' => 'http://sys-ids.kemkes.go.id/specimen/'.$organizationId,
                'value' => (string) $spesimen->id,
                'assigner' => ['reference' => 'Organization/'.$organizationId],
            ]],
            'status' => 'available',
            'type' => ['coding' => [[
                'system' => 'http://snomed.info/sct',
                'code' => $kode,
                'display' => $nama,
            ]]],
            'subject' => [
                'reference' => 'Patient/'.$pasien->ihs_number,
                'display' => $pasien->nama_lengkap,
            ],
            'request' => $serviceRequests
                ->unique('referensi_id')
                ->map(fn (Sinkronisasi $baris) => ['reference' => 'ServiceRequest/'.$baris->ihs_id])
                ->values()
                ->all(),
            'collection' => [
                'collectedDateTime' => $this->waktu($waktu),
            ],
        ];

        $collector = $spesimen->pengambil?->nakes?->ihs_practitioner_id;

        if (filled($collector)) {
            $payload['collection']['collector'] = [
                'reference' => 'Practitioner/'.$collector,
                'display' => $spesimen->pengambil->nakes->nama,
            ];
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
