<?php

use App\Models\Lab\Hasil;
use App\Models\Lab\Permintaan;
use App\Models\Lab\PermintaanDetail;
use App\Models\Lab\Spesimen;
use App\Models\Master\Dokter;
use App\Models\Master\ParameterLab;
use App\Models\Master\Pasien;
use App\Models\Master\PemeriksaanLab;
use App\Models\Registrasi\Kunjungan;
use App\Models\SatuSehat\Sinkronisasi;
use App\Services\SatuSehat\Payload\ObservationLabPayloadBuilder;
use App\Services\SatuSehat\PrasyaratBelumLengkapException;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['satusehat.organization_id' => 'org-1']);
});

/**
 * @return array{hasil: Hasil, parameter: ParameterLab, detail: PermintaanDetail, kunjungan: Kunjungan, spesimen: Spesimen}
 */
function siapkanObservationLab(array $gantiParameter = [], array $gantiHasil = []): array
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
        'nama' => 'Hematologi',
        'tarif' => 0,
    ]);
    $parameter = ParameterLab::create(array_merge([
        'nama_parameter' => 'Hemoglobin',
        'kode_loinc' => '718-7',
        'nama_loinc' => 'Hemoglobin [Mass/volume] in Blood',
        'satuan' => 'g/dL',
        'satuan_ucum' => 'g/dL',
        'jenis_nilai' => 'numerik',
        'nilai_rujukan_min' => 12,
        'nilai_rujukan_max' => 16,
    ], $gantiParameter));
    $pemeriksaan->parameterLab()->attach($parameter->id, ['urutan' => 1]);
    $permintaan = Permintaan::create([
        'no_permintaan' => 'LP-1',
        'kunjungan_id' => $kunjungan->id,
        'sumber' => 'mandiri',
        'rujukan_lab_id' => null,
        'dokter_id' => $dokter->id,
        'petugas_id' => null,
        'status' => 'selesai',
        'dikunci' => true,
        'dikunci_pada' => now(),
    ]);
    $detail = PermintaanDetail::create([
        'permintaan_id' => $permintaan->id,
        'pemeriksaan_lab_id' => $pemeriksaan->id,
        'tarif' => 0,
    ]);
    $spesimen = Spesimen::create([
        'permintaan_id' => $permintaan->id,
        'kode_spesimen' => '119297000',
        'nama_spesimen' => 'Blood specimen',
        'status' => 'diterima',
        'waktu_pengambilan' => now(),
        'diambil_oleh' => null,
    ]);
    $detail->update(['spesimen_id' => $spesimen->id]);
    $hasil = Hasil::create(array_merge([
        'permintaan_detail_id' => $detail->id,
        'parameter_lab_id' => $parameter->id,
        'nilai' => '14',
        'satuan' => 'g/dL',
        'nilai_rujukan' => '12 - 16',
        'penanda' => 'normal',
        'diinput_oleh' => null,
    ], $gantiHasil));

    Sinkronisasi::create([
        'jenis_resource' => 'ServiceRequest',
        'aksi' => 'POST',
        'referensi_tabel' => 'lab_permintaan_detail',
        'referensi_id' => $detail->id,
        'sub_kunci' => 'lab-'.$pemeriksaan->id,
        'status' => 'berhasil',
        'ihs_id' => 'sr-1',
    ]);
    Sinkronisasi::create([
        'jenis_resource' => 'Specimen',
        'aksi' => 'POST',
        'referensi_tabel' => 'lab_spesimen',
        'referensi_id' => $spesimen->id,
        'sub_kunci' => '',
        'status' => 'berhasil',
        'ihs_id' => 'spec-1',
    ]);

    return compact('hasil', 'parameter', 'detail', 'kunjungan', 'spesimen');
}

function barisObservationLab(Hasil $hasil): Sinkronisasi
{
    return Sinkronisasi::create([
        'jenis_resource' => 'Observation',
        'aksi' => 'POST',
        'referensi_tabel' => 'lab_hasil',
        'referensi_id' => $hasil->id,
        'sub_kunci' => (string) $hasil->id,
    ]);
}

test('Observation numerik memuat LOINC, valueQuantity, interpretasi, dan referensi', function () {
    $data = siapkanObservationLab();

    $payload = app(ObservationLabPayloadBuilder::class)->bangun(barisObservationLab($data['hasil']));

    expect($payload['resourceType'])->toBe('Observation')
        ->and($payload['status'])->toBe('final')
        ->and($payload['category'][0]['coding'][0]['code'])->toBe('laboratory')
        ->and($payload['code']['coding'][0])->toBe([
            'system' => 'http://loinc.org',
            'code' => '718-7',
            'display' => 'Hemoglobin [Mass/volume] in Blood',
        ])
        ->and($payload['valueQuantity']['value'])->toBe(14.0)
        ->and($payload['valueQuantity']['code'])->toBe('g/dL')
        ->and($payload['interpretation'][0]['coding'][0]['code'])->toBe('N')
        ->and($payload['referenceRange'][0]['text'])->toBe('12 - 16')
        ->and($payload['basedOn'][0]['reference'])->toBe('ServiceRequest/sr-1')
        ->and($payload['specimen']['reference'])->toBe('Specimen/spec-1')
        ->and($payload['encounter']['reference'])->toBe('Encounter/enc-1');
});

test('interpretasi rendah dan tinggi memakai kode L dan H', function () {
    $data = siapkanObservationLab(['nilai_rujukan_min' => 12]);
    $builder = app(ObservationLabPayloadBuilder::class);
    $baris = barisObservationLab($data['hasil']);

    $data['hasil']->update(['penanda' => 'rendah']);
    expect($builder->bangun($baris)['interpretation'][0]['coding'][0]['code'])->toBe('L');

    $data['hasil']->update(['penanda' => 'tinggi']);
    expect($builder->bangun($baris)['interpretation'][0]['coding'][0]['code'])->toBe('H');
});

test('Observation kualitatif memakai valueString', function () {
    $data = siapkanObservationLab(
        ['jenis_nilai' => 'kualitatif', 'satuan_ucum' => null],
        ['nilai' => 'Positif', 'satuan' => null, 'penanda' => null],
    );

    $payload = app(ObservationLabPayloadBuilder::class)->bangun(barisObservationLab($data['hasil']));

    expect($payload['valueString'])->toBe('Positif')
        ->and($payload)->not->toHaveKey('valueQuantity')
        ->and($payload)->not->toHaveKey('interpretation');
});

test('Observation gagal bila LOINC, UCUM, atau ServiceRequest belum siap', function () {
    $data = siapkanObservationLab();
    $builder = app(ObservationLabPayloadBuilder::class);
    $baris = barisObservationLab($data['hasil']);

    $data['parameter']->update(['kode_loinc' => null]);
    expect(fn () => $builder->bangun($baris))->toThrow(PrasyaratBelumLengkapException::class, 'LOINC');

    $data['parameter']->update(['kode_loinc' => '718-7']);
    $data['parameter']->update(['satuan_ucum' => null]);
    expect(fn () => $builder->bangun($baris))->toThrow(PrasyaratBelumLengkapException::class, 'UCUM');

    $data['parameter']->update(['satuan_ucum' => 'g/dL']);
    Sinkronisasi::where('jenis_resource', 'ServiceRequest')->delete();
    expect(fn () => $builder->bangun($baris))->toThrow(PrasyaratBelumLengkapException::class, 'ServiceRequest');
});
