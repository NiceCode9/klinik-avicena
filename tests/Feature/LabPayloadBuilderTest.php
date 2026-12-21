<?php

use App\Models\Erm\Pemeriksaan;
use App\Models\Erm\RujukanLab;
use App\Models\Lab\Permintaan;
use App\Models\Lab\PermintaanDetail;
use App\Models\Lab\Spesimen;
use App\Models\Master\Dokter;
use App\Models\Master\Pasien;
use App\Models\Master\PemeriksaanLab;
use App\Models\Master\Snomed;
use App\Models\Registrasi\Kunjungan;
use App\Models\SatuSehat\Sinkronisasi;
use App\Services\SatuSehat\Payload\ServiceRequestPayloadBuilder;
use App\Services\SatuSehat\Payload\SpecimenPayloadBuilder;
use App\Services\SatuSehat\PrasyaratBelumLengkapException;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    config([
        'satusehat.organization_id' => 'org-1',
        'satusehat.service_type_system' => 'http://snomed.info/sct',
    ]);
});

/**
 * @return array{permintaan: Permintaan, detail: PermintaanDetail, kunjungan: Kunjungan, pasien: Pasien, dokter: Dokter}
 */
function siapkanPermintaanLab(): array
{
    $pasien = Pasien::factory()->create([
        'nik' => '3273010101010001',
        'nama_lengkap' => 'Budi Santoso',
        'ihs_number' => 'P123',
    ]);
    $dokter = Dokter::factory()->create([
        'nama' => 'dr. Lab',
        'ihs_practitioner_id' => 'N100',
        'nik' => null,
        'tarif_konsultasi' => 0,
    ]);
    $kunjungan = Kunjungan::factory()->create([
        'pasien_id' => $pasien->id,
        'no_kunjungan' => 'KJ-001',
        'ihs_encounter_id' => 'enc-1',
    ]);
    $pemeriksaan = PemeriksaanLab::create([
        'kode' => 'LAB-1',
        'nama' => 'Golongan Darah',
        'kode_loinc' => '57743-7',
        'nama_loinc' => 'ABO group [Type] in Blood by Confirmatory method',
        'kode_spesimen' => '119297000',
        'nama_spesimen' => 'Blood specimen',
        'tarif' => 0,
    ]);
    $permintaan = Permintaan::create([
        'no_permintaan' => 'LP-1',
        'kunjungan_id' => $kunjungan->id,
        'sumber' => 'mandiri',
        'rujukan_lab_id' => null,
        'dokter_id' => $dokter->id,
        'petugas_id' => null,
        'status' => 'menunggu',
        'dikunci' => false,
    ]);
    $detail = PermintaanDetail::create([
        'permintaan_id' => $permintaan->id,
        'pemeriksaan_lab_id' => $pemeriksaan->id,
        'tarif' => 0,
    ]);

    return compact('permintaan', 'detail', 'kunjungan', 'pasien', 'dokter');
}

function barisLab(string $jenis, string $tabel, int $id, string $subKunci = ''): Sinkronisasi
{
    return Sinkronisasi::create([
        'jenis_resource' => $jenis,
        'aksi' => 'POST',
        'referensi_tabel' => $tabel,
        'referensi_id' => $id,
        'sub_kunci' => $subKunci,
    ]);
}

test('payload ServiceRequest memuat LOINC, pasien, Encounter, dan requester', function () {
    $data = siapkanPermintaanLab();

    $payload = app(ServiceRequestPayloadBuilder::class)->bangun(
        barisLab('ServiceRequest', 'lab_permintaan_detail', $data['detail']->id, 'lab-1'),
    );

    expect($payload['resourceType'])->toBe('ServiceRequest')
        ->and($payload['identifier'][0]['system'])->toBe('http://sys-ids.kemkes.go.id/servicerequest/org-1')
        ->and($payload['status'])->toBe('active')
        ->and($payload['intent'])->toBe('original-order')
        ->and($payload['category'][0]['coding'][0]['code'])->toBe('108252007')
        ->and($payload['code']['coding'][0])->toBe([
            'system' => 'http://loinc.org',
            'code' => '57743-7',
            'display' => 'ABO group [Type] in Blood by Confirmatory method',
        ])
        ->and($payload['subject']['reference'])->toBe('Patient/P123')
        ->and($payload['encounter']['reference'])->toBe('Encounter/enc-1')
        ->and($payload['requester']['reference'])->toBe('Practitioner/N100');
});

test('ServiceRequest gagal bila LOINC, requester, atau Encounter kosong', function () {
    $data = siapkanPermintaanLab();
    $baris = barisLab('ServiceRequest', 'lab_permintaan_detail', $data['detail']->id, 'lab-1');
    $builder = app(ServiceRequestPayloadBuilder::class);

    $data['detail']->pemeriksaanLab->update(['kode_loinc' => null]);
    expect(fn () => $builder->bangun($baris))->toThrow(PrasyaratBelumLengkapException::class, 'LOINC');

    $data['detail']->pemeriksaanLab->update(['kode_loinc' => '57743-7']);
    $data['dokter']->update(['ihs_practitioner_id' => null]);
    expect(fn () => $builder->bangun($baris))->toThrow(PrasyaratBelumLengkapException::class, 'requester');

    $data['dokter']->update(['ihs_practitioner_id' => 'N100']);
    $data['kunjungan']->update(['ihs_encounter_id' => null]);
    expect(fn () => $builder->bangun($baris))->toThrow(PrasyaratBelumLengkapException::class, 'IHS Encounter');
});

test('ServiceRequest memakai dokter perujuk untuk permintaan rujukan', function () {
    $data = siapkanPermintaanLab();
    $pemeriksaan = Pemeriksaan::factory()->create([
        'kunjungan_id' => $data['kunjungan']->id,
        'dokter_id' => $data['dokter']->id,
    ]);
    $perujuk = Dokter::factory()->create([
        'nama' => 'dr. Perujuk',
        'ihs_practitioner_id' => 'N200',
        'nik' => null,
        'tarif_konsultasi' => 0,
    ]);
    $rujukan = RujukanLab::create([
        'pemeriksaan_id' => $pemeriksaan->id,
        'dokter_id' => $perujuk->id,
        'catatan_klinis' => null,
    ]);
    $data['permintaan']->update([
        'sumber' => 'rujukan',
        'rujukan_lab_id' => $rujukan->id,
        'dokter_id' => $data['dokter']->id,
    ]);

    $payload = app(ServiceRequestPayloadBuilder::class)->bangun(
        barisLab('ServiceRequest', 'lab_permintaan_detail', $data['detail']->id, 'lab-1'),
    );

    expect($payload['requester']['reference'])->toBe('Practitioner/N200');
});

test('payload ServiceRequest memuat performer dokter lab', function () {
    $data = siapkanPermintaanLab();

    $payload = app(ServiceRequestPayloadBuilder::class)->bangun(
        barisLab('ServiceRequest', 'lab_permintaan_detail', $data['detail']->id, 'lab-1'),
    );

    expect($payload['performer'][0]['reference'] ?? null)->toBe('Practitioner/N100')
        ->and($payload['performer'][0]['display'] ?? null)->toBe('dr. Lab');
});

test('ServiceRequest gagal prasyarat bila dokter lab belum dipilih', function () {
    $data = siapkanPermintaanLab();
    $data['permintaan']->update(['dokter_id' => null]);

    expect(fn () => app(ServiceRequestPayloadBuilder::class)->bangun(
        barisLab('ServiceRequest', 'lab_permintaan_detail', $data['detail']->id, 'lab-1'),
    ))->toThrow(PrasyaratBelumLengkapException::class, 'performer');
});

test('payload Specimen memuat SNOMED, request ServiceRequest, dan waktu pengambilan', function () {
    $data = siapkanPermintaanLab();
    Snomed::create([
        'concept_id' => '119297000',
        'term' => 'Blood specimen',
    ]);
    $spesimen = Spesimen::create([
        'permintaan_id' => $data['permintaan']->id,
        'kode_spesimen' => '119297000',
        'nama_spesimen' => 'Blood specimen',
        'status' => 'diambil',
        'waktu_pengambilan' => now(),
        'diambil_oleh' => null,
    ]);
    $data['detail']->update(['spesimen_id' => $spesimen->id]);
    Sinkronisasi::create([
        'jenis_resource' => 'ServiceRequest',
        'aksi' => 'POST',
        'referensi_tabel' => 'lab_permintaan_detail',
        'referensi_id' => $data['detail']->id,
        'sub_kunci' => 'lab-1',
        'status' => 'berhasil',
        'ihs_id' => 'sr-1',
    ]);

    $payload = app(SpecimenPayloadBuilder::class)->bangun(
        barisLab('Specimen', 'lab_spesimen', $spesimen->id),
    );

    expect($payload['resourceType'])->toBe('Specimen')
        ->and($payload['status'])->toBe('available')
        ->and($payload['type']['coding'][0]['code'])->toBe('119297000')
        ->and($payload['subject']['reference'])->toBe('Patient/P123')
        ->and($payload['request'][0]['reference'])->toBe('ServiceRequest/sr-1')
        ->and($payload['collection']['collectedDateTime'])->toEndWith('+00:00');
});

test('Specimen gagal untuk kode UNSPECIFIED, non-SNOMED, belum diambil, atau request belum berhasil', function () {
    $data = siapkanPermintaanLab();
    $spesimen = Spesimen::create([
        'permintaan_id' => $data['permintaan']->id,
        'kode_spesimen' => 'UNSPECIFIED',
        'nama_spesimen' => 'Spesimen',
        'status' => 'menunggu_diambil',
        'waktu_pengambilan' => null,
        'diambil_oleh' => null,
    ]);
    $data['detail']->update(['spesimen_id' => $spesimen->id]);
    $baris = barisLab('Specimen', 'lab_spesimen', $spesimen->id);
    $builder = app(SpecimenPayloadBuilder::class);

    expect(fn () => $builder->bangun($baris))->toThrow(PrasyaratBelumLengkapException::class, 'belum diambil');

    $spesimen->update(['status' => 'diambil', 'waktu_pengambilan' => now()]);
    expect(fn () => $builder->bangun($baris))->toThrow(PrasyaratBelumLengkapException::class, 'UNSPECIFIED');

    $spesimen->update(['kode_spesimen' => '119297000']);
    expect(fn () => $builder->bangun($baris))->toThrow(PrasyaratBelumLengkapException::class, 'tidak ditemukan di referensi SNOMED');

    Snomed::create(['concept_id' => '119297000', 'term' => 'Blood specimen']);
    expect(fn () => $builder->bangun($baris))->toThrow(PrasyaratBelumLengkapException::class, 'ServiceRequest');
});
