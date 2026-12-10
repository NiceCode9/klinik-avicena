<?php

namespace App\Services\SatuSehat\Payload;

use App\Models\Erm\Diagnosis;
use App\Models\Erm\Pemeriksaan;
use App\Models\Lab\Hasil;
use App\Models\Lab\PermintaanDetail;
use App\Models\Lab\Spesimen;
use App\Models\Registrasi\Kunjungan;
use App\Models\Registrasi\Ttv;
use App\Models\SatuSehat\Sinkronisasi;
use App\Services\SatuSehat\PayloadBuilder;
use App\Services\SatuSehat\PrasyaratBelumLengkapException;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class CompositionPayloadBuilder implements PayloadBuilder
{
    public function bangun(Sinkronisasi $baris): array
    {
        if ($baris->referensi_tabel !== 'reg_kunjungan') {
            throw new PrasyaratBelumLengkapException('Referensi Composition harus kunjungan.');
        }

        $kunjungan = Kunjungan::with('pasien')->find($baris->referensi_id);
        $pasien = $kunjungan?->pasien;

        if (! $kunjungan || ! $pasien) {
            throw new PrasyaratBelumLengkapException('Kunjungan/pasien Composition tidak ditemukan.');
        }

        if (blank($pasien->ihs_number)) {
            throw new PrasyaratBelumLengkapException('IHS Number pasien belum diisi.');
        }

        /** @var Pemeriksaan|null $pemeriksaan */
        $pemeriksaan = $kunjungan->pemeriksaan()
            ->with(['dokter', 'diagnosis.icd10', 'resep.resepItem.obat.satuan'])
            ->latest('id')
            ->first();

        if (! $pemeriksaan) {
            throw new PrasyaratBelumLengkapException('Pemeriksaan dokter untuk resume medis tidak ditemukan.');
        }

        $dokter = $pemeriksaan->dokter;

        if (! $dokter || blank($dokter->ihs_practitioner_id)) {
            throw new PrasyaratBelumLengkapException('IHS dokter penulis resume medis belum diisi.');
        }

        $encounterId = $this->encounterId($kunjungan);

        if (blank($encounterId)) {
            throw new PrasyaratBelumLengkapException('IHS Encounter belum tersedia untuk Composition.');
        }

        $organizationId = trim((string) config('satusehat.organization_id'));

        if ($organizationId === '') {
            throw new PrasyaratBelumLengkapException('Organization ID SATUSEHAT belum diisi.');
        }

        $terkait = $this->barisTerkait($kunjungan);
        $sections = $this->sections($pemeriksaan, $terkait);

        if ($sections === []) {
            throw new PrasyaratBelumLengkapException('Resume medis belum memiliki isi untuk dikirim.');
        }

        $waktu = $kunjungan->waktu_selesai ?? now();

        return [
            'resourceType' => 'Composition',
            'identifier' => [
                'system' => 'http://sys-ids.kemkes.go.id/composition/'.$organizationId,
                'value' => (string) $kunjungan->id,
            ],
            'status' => 'final',
            'category' => [[
                'coding' => [[
                    'system' => 'http://loinc.org',
                    'code' => 'LP173421-1',
                    'display' => 'Report',
                ]],
            ]],
            'type' => [
                'coding' => [[
                    'system' => 'http://loinc.org',
                    'code' => '88645-7',
                    'display' => 'Outpatient hospital Discharge summary',
                ]],
            ],
            'subject' => [
                'reference' => 'Patient/'.$pasien->ihs_number,
                'display' => $pasien->nama_lengkap,
            ],
            'date' => $this->waktu($waktu),
            'title' => 'Resume Medis Pasien Rawat Jalan '.$pasien->nama_lengkap.' pada tanggal '.$waktu->copy()->locale('id')->translatedFormat('j F Y'),
            'author' => [[
                'reference' => 'Practitioner/'.$dokter->ihs_practitioner_id,
                'display' => $dokter->nama,
            ]],
            'attester' => [[
                'mode' => 'legal',
                'time' => $this->waktu($waktu),
                'party' => [
                    'reference' => 'Practitioner/'.$dokter->ihs_practitioner_id,
                    'display' => $dokter->nama,
                ],
            ]],
            'custodian' => ['reference' => 'Organization/'.$organizationId],
            'encounter' => ['reference' => 'Encounter/'.$encounterId],
            'section' => $sections,
        ];
    }

    /**
     * Seluruh baris sinkronisasi yang menjadi induk dan isi Composition.
     *
     * @return Collection<int, Sinkronisasi>
     */
    public function barisTerkait(Kunjungan $kunjungan): Collection
    {
        $kunjunganId = $kunjungan->getKey();
        $hasil = collect();

        $condition = Diagnosis::whereHas('pemeriksaan', fn ($q) => $q->where('kunjungan_id', $kunjunganId))->pluck('id');
        $ttv = Ttv::where('kunjungan_id', $kunjunganId)->pluck('id');
        $detail = PermintaanDetail::whereHas('permintaan', fn ($q) => $q->where('kunjungan_id', $kunjunganId))->pluck('id');
        $spesimen = Spesimen::whereHas('permintaan', fn ($q) => $q->where('kunjungan_id', $kunjunganId))->pluck('id');
        $labHasil = Hasil::whereHas('permintaanDetail.permintaan', fn ($q) => $q->where('kunjungan_id', $kunjunganId))->pluck('id');

        $hasil = $this->gabung($hasil, 'Condition', 'erm_diagnosis', $condition);
        $hasil = $this->gabung($hasil, 'Observation', 'reg_ttv', $ttv);
        $hasil = $this->gabung($hasil, 'ServiceRequest', 'lab_permintaan_detail', $detail);
        $hasil = $this->gabung($hasil, 'Specimen', 'lab_spesimen', $spesimen);
        $hasil = $this->gabung($hasil, 'Observation', 'lab_hasil', $labHasil);

        return $hasil;
    }

    private function sections(Pemeriksaan $pemeriksaan, Collection $terkait): array
    {
        $sections = [];
        $berhasil = fn (string $resource, string $tabel) => $terkait
            ->filter(fn (Sinkronisasi $baris) => $baris->jenis_resource === $resource
                && $baris->referensi_tabel === $tabel
                && $baris->status === 'berhasil'
                && filled($baris->ihs_id))
            ->map(fn (Sinkronisasi $baris) => ['reference' => $resource.'/'.$baris->ihs_id])
            ->values()
            ->all();

        if (filled($pemeriksaan->subjektif)) {
            $sections[] = [
                'title' => 'Anamnesis',
                'code' => ['coding' => [[
                    'system' => 'http://terminology.kemkes.go.id',
                    'code' => 'TK000003',
                    'display' => 'Anamnesis',
                ]]],
                'text' => $this->narasi($pemeriksaan->subjektif),
            ];
        }

        $fisik = [];

        if (($tandaVital = $berhasil('Observation', 'reg_ttv')) !== []) {
            $fisik[] = [
                'title' => 'Tanda Vital',
                'code' => ['coding' => [[
                    'system' => 'http://loinc.org',
                    'code' => '8716-3',
                    'display' => 'Vital signs',
                ]]],
                'entry' => $tandaVital,
            ];
        }

        if (filled($pemeriksaan->objektif)) {
            $fisik[] = [
                'title' => 'Pemeriksaan Fisik Head to Toe',
                'code' => ['coding' => [[
                    'system' => 'http://loinc.org',
                    'code' => '10187-3',
                    'display' => 'Review of systems Narrative - Reported',
                ]]],
                'text' => $this->narasi($pemeriksaan->objektif),
            ];
        }

        if ($fisik !== []) {
            $sections[] = [
                'title' => 'Pemeriksaan Fisik',
                'code' => ['coding' => [[
                    'system' => 'http://terminology.kemkes.go.id',
                    'code' => 'TK000007',
                    'display' => 'Pemeriksaan Fisik',
                ]]],
                'section' => $fisik,
            ];
        }

        $lab = array_merge(
            $berhasil('ServiceRequest', 'lab_permintaan_detail'),
            $berhasil('Specimen', 'lab_spesimen'),
            $berhasil('Observation', 'lab_hasil'),
        );

        if ($lab !== []) {
            $sections[] = [
                'title' => 'Pemeriksaan Penunjang',
                'code' => ['coding' => [[
                    'system' => 'http://terminology.kemkes.go.id',
                    'code' => 'TK000009',
                    'display' => 'Hasil Pemeriksaan Penunjang',
                ]]],
                'section' => [[
                    'title' => 'Hasil Pemeriksaan Laboratorium',
                    'code' => ['coding' => [[
                        'system' => 'http://loinc.org',
                        'code' => '11502-2',
                        'display' => 'Laboratory report',
                    ]]],
                    'entry' => $lab,
                ]],
            ];
        }

        $diagnosis = $pemeriksaan->diagnosis;
        $daftarDiagnosis = $diagnosis
            ->map(fn (Diagnosis $item) => trim($item->icd10?->kode.' '.$item->icd10?->nama_diagnosis))
            ->filter()
            ->values();

        if ($daftarDiagnosis->isNotEmpty() || filled($pemeriksaan->asesmen)) {
            $teks = collect([$pemeriksaan->asesmen])
                ->merge($daftarDiagnosis->isNotEmpty() ? ['Diagnosis: '.$daftarDiagnosis->implode('; ')] : [])
                ->filter()
                ->implode("\n");

            $section = [
                'title' => 'Diagnosis Akhir',
                'code' => ['coding' => [[
                    'system' => 'http://loinc.org',
                    'code' => '78375-3',
                    'display' => 'Discharge diagnosis Narrative',
                ]]],
                'text' => $this->narasi($teks),
            ];

            $kondisi = $berhasil('Condition', 'erm_diagnosis');

            if ($kondisi !== []) {
                $section['entry'] = $kondisi;
            }

            $sections[] = [
                'title' => 'Diagnosis',
                'code' => ['coding' => [[
                    'system' => 'http://terminology.kemkes.go.id',
                    'code' => 'TK000004',
                    'display' => 'Diagnosis',
                ]]],
                'section' => [$section],
            ];
        }

        $obat = $pemeriksaan->resep
            ->where('status', '!=', 'batal')
            ->flatMap(fn ($resep) => $resep->resepItem)
            ->map(function ($item) {
                $nama = $item->obat?->nama ?: ($item->nama_racikan ?: 'Racikan');
                $jumlah = rtrim(rtrim((string) $item->jumlah, '0'), '.');
                $satuan = $item->obat?->satuan?->nama;
                $baris = trim($nama.' '.$jumlah.' '.$satuan);

                return filled($item->aturan_pakai) ? $baris.' — '.$item->aturan_pakai : $baris;
            })
            ->filter()
            ->values();

        if ($obat->isNotEmpty()) {
            $sections[] = [
                'title' => 'Farmasi',
                'code' => ['coding' => [[
                    'system' => 'http://terminology.kemkes.go.id',
                    'code' => 'TK000013',
                    'display' => 'Obat',
                ]]],
                'section' => [[
                    'title' => 'Obat Pulang',
                    'code' => ['coding' => [[
                        'system' => 'http://loinc.org',
                        'code' => '75311-1',
                        'display' => 'Discharge medications Narrative',
                    ]]],
                    'text' => $this->narasi($obat->implode("\n")),
                ]],
            ];
        }

        if (filled($pemeriksaan->rencana)) {
            $sections[] = [
                'title' => 'Rencana Tindak Lanjut',
                'code' => ['coding' => [[
                    'system' => 'http://loinc.org',
                    'code' => '8653-8',
                    'display' => 'Hospital Discharge instructions',
                ]]],
                'text' => $this->narasi($pemeriksaan->rencana),
            ];
        }

        return $sections;
    }

    /**
     * @param  Collection<int, int>  $ids
     * @return Collection<int, Sinkronisasi>
     */
    private function gabung(Collection $hasil, string $resource, string $tabel, Collection $ids): Collection
    {
        if ($ids->isEmpty()) {
            return $hasil;
        }

        return $hasil->merge(
            Sinkronisasi::where('jenis_resource', $resource)
                ->where('referensi_tabel', $tabel)
                ->whereIn('referensi_id', $ids)
                ->get(),
        );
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

    private function narasi(string $teks): array
    {
        return [
            'status' => 'generated',
            'div' => '<div xmlns="http://www.w3.org/1999/xhtml">'.nl2br(e(trim($teks)), false).'</div>',
        ];
    }

    private function waktu(CarbonInterface $waktu): string
    {
        return $waktu->copy()->utc()->format('Y-m-d\TH:i:s+00:00');
    }
}
