<?php

use App\Models\Erm\Diagnosis;
use App\Models\Erm\Pemeriksaan;
use App\Models\Master\Icd10;
use App\Models\Master\Pasien;
use App\Models\Registrasi\Kunjungan;
use App\Models\SatuSehat\Sinkronisasi;
use App\Services\SatuSehat\Payload\ConditionPayloadBuilder;
use App\Services\SatuSehat\PrasyaratBelumLengkapException;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['satusehat.organization_id' => 'org-1']);
});

/**
 * @return array{kunjungan: Kunjungan, pemeriksaan: Pemeriksaan, diagnosis: Diagnosis, icd10: Icd10}
 */
function siapkanCondition(): array
{
    $pasien = Pasien::factory()->create([
        'nik' => '3273010101010001',
        'nama_lengkap' => 'Budi Santoso',
        'ihs_number' => 'P123',
    ]);
    $kunjungan = Kunjungan::factory()->create([
        'pasien_id' => $pasien->id,
        'no_kunjungan' => 'KJ-001',
        'ihs_encounter_id' => 'enc-1',
    ]);
    $pemeriksaan = Pemeriksaan::factory()->create(['kunjungan_id' => $kunjungan->id]);
    $icd10 = Icd10::create([
        'kode' => 'K35.8',
        'nama_diagnosis' => 'Acute appendicitis, other and unspecified',
    ]);
    $diagnosis = Diagnosis::create([
        'pemeriksaan_id' => $pemeriksaan->id,
        'icd10_id' => $icd10->id,
        'jenis' => 'primer',
    ]);

    return compact('kunjungan', 'pemeriksaan', 'diagnosis', 'icd10');
}

function barisCondition(Diagnosis $diagnosis): Sinkronisasi
{
    return Sinkronisasi::create([
        'jenis_resource' => 'Condition',
        'aksi' => 'POST',
        'referensi_tabel' => 'erm_diagnosis',
        'referensi_id' => $diagnosis->id,
        'sub_kunci' => 'diag-'.$diagnosis->id,
    ]);
}

test('payload Condition diagnosis memuat ICD-10, pasien, dan Encounter', function () {
    $data = siapkanCondition();

    $payload = app(ConditionPayloadBuilder::class)->bangun(barisCondition($data['diagnosis']));

    expect($payload['resourceType'])->toBe('Condition')
        ->and($payload['identifier'][0])->toBe([
            'system' => 'http://sys-ids.kemkes.go.id/condition/org-1',
            'value' => (string) $data['diagnosis']->id,
        ])
        ->and($payload['clinicalStatus']['coding'][0]['code'])->toBe('active')
        ->and($payload['category'][0]['coding'][0]['code'])->toBe('encounter-diagnosis')
        ->and($payload['code']['coding'][0])->toBe([
            'system' => 'http://hl7.org/fhir/sid/icd-10',
            'code' => 'K35.8',
            'display' => 'Acute appendicitis, other and unspecified',
        ])
        ->and($payload['code']['text'])->toBe('Acute appendicitis, other and unspecified')
        ->and($payload['subject']['reference'])->toBe('Patient/P123')
        ->and($payload['subject']['display'])->toBe('Budi Santoso')
        ->and($payload['encounter']['reference'])->toBe('Encounter/enc-1');
});

test('Condition gagal permanen bila pasien, Encounter, atau ICD-10 belum lengkap', function () {
    $data = siapkanCondition();
    $baris = barisCondition($data['diagnosis']);
    $builder = app(ConditionPayloadBuilder::class);

    $data['kunjungan']->pasien->update(['ihs_number' => null]);
    expect(fn () => $builder->bangun($baris))->toThrow(PrasyaratBelumLengkapException::class, 'IHS Number pasien');

    $data['kunjungan']->pasien->update(['ihs_number' => 'P123']);
    $data['kunjungan']->update(['ihs_encounter_id' => null]);
    expect(fn () => $builder->bangun($baris))->toThrow(PrasyaratBelumLengkapException::class, 'IHS Encounter');

    $data['kunjungan']->update(['ihs_encounter_id' => 'enc-1']);
    $data['icd10']->update(['kode' => '']);
    expect(fn () => $builder->bangun($baris))->toThrow(PrasyaratBelumLengkapException::class, 'ICD-10');

    $data['icd10']->update(['kode' => 'K35.8']);
    config(['satusehat.organization_id' => '']);
    expect(fn () => $builder->bangun($baris))->toThrow(PrasyaratBelumLengkapException::class, 'Organization');

    expect(fn () => $builder->bangun(new Sinkronisasi([
        'jenis_resource' => 'Condition',
        'aksi' => 'POST',
        'referensi_tabel' => 'erm_diagnosis',
        'referensi_id' => 999999,
        'sub_kunci' => 'diag-999999',
    ])))->toThrow(PrasyaratBelumLengkapException::class, 'tidak ditemukan');
});

test('Condition memakai fallback Encounter arrived yang berhasil', function () {
    $data = siapkanCondition();
    $data['kunjungan']->update(['ihs_encounter_id' => null]);

    Sinkronisasi::create([
        'jenis_resource' => 'Encounter',
        'aksi' => 'POST',
        'referensi_tabel' => 'reg_kunjungan',
        'referensi_id' => $data['kunjungan']->id,
        'sub_kunci' => 'arrived',
        'status' => 'berhasil',
        'ihs_id' => 'enc-fallback',
    ]);

    $payload = app(ConditionPayloadBuilder::class)->bangun(barisCondition($data['diagnosis']));

    expect($payload['encounter']['reference'])->toBe('Encounter/enc-fallback');
});

test('kode dan nama ICD-10 di-trim di payload', function () {
    $data = siapkanCondition();
    $data['icd10']->update([
        'kode' => ' K35.8 ',
        'nama_diagnosis' => ' Acute appendicitis ',
    ]);

    $payload = app(ConditionPayloadBuilder::class)->bangun(barisCondition($data['diagnosis']));

    expect($payload['code']['coding'][0]['code'])->toBe('K35.8')
        ->and($payload['code']['coding'][0]['display'])->toBe('Acute appendicitis')
        ->and($payload['code']['text'])->toBe('Acute appendicitis');
});
