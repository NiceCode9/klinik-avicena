<?php

use App\Models\Apotek\PenjualanUmum;
use App\Models\Erm\Diagnosis;
use App\Models\Erm\Pemeriksaan;
use App\Models\Lab\Permintaan;
use App\Models\Master\Dokter;
use App\Models\Master\Icd10;
use App\Models\Master\Lokasi;
use App\Models\Master\Nakes;
use App\Models\Master\Pasien;
use App\Models\Master\Poli;
use App\Models\Registrasi\Kunjungan;
use App\Models\Registrasi\KunjunganRiwayatStatus;
use App\Models\SatuSehat\Sinkronisasi;
use App\Models\User;
use App\Services\SatuSehat\Payload\EncounterPayloadBuilder;
use App\Services\SatuSehat\PrasyaratBelumLengkapException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

beforeEach(function () {
    config([
        'satusehat.organization_id' => 'org-1',
        'satusehat.service_type_system' => 'http://snomed.info/sct',
        'satusehat.service_type_apotek' => null,
        'satusehat.nama_service_type_apotek' => null,
    ]);
});

/**
 * @return array{pasien: Pasien, poli: Poli, dokter: Dokter, kunjungan: Kunjungan, pemeriksaan: Pemeriksaan}
 */
function siapkanEncounterPoli(array $ganti = []): array
{
    $pasien = Pasien::factory()->create([
        'nik' => '3273010101010001',
        'nama_lengkap' => 'Budi Santoso',
        'ihs_number' => 'P123',
    ]);
    $poli = Poli::factory()->create([
        'kode' => 'INT',
        'nama' => 'Poli Umum',
        'kode_tipe_pelayanan' => '419192003',
        'nama_tipe_pelayanan' => 'Internal medicine',
        'ihs_location_id' => 'loc-1',
    ]);
    $dokter = Dokter::factory()->create([
        'nama' => 'dr. Uji',
        'poli_id' => $poli->id,
        'ihs_practitioner_id' => 'N100',
        'nik' => null,
        'tarif_konsultasi' => 0,
    ]);
    $kunjungan = Kunjungan::factory()->create(array_merge([
        'pasien_id' => $pasien->id,
        'no_kunjungan' => 'KJ-001',
        'jenis_kunjungan' => 'poli',
        'waktu_datang' => Carbon::parse('2026-12-09 10:00:00', 'Asia/Jakarta'),
        'waktu_mulai' => null,
        'waktu_selesai' => null,
        'kode_cara_keluar' => null,
        'nama_cara_keluar' => null,
    ], $ganti));
    $pemeriksaan = Pemeriksaan::factory()->create([
        'kunjungan_id' => $kunjungan->id,
        'poli_id' => $poli->id,
        'dokter_id' => $dokter->id,
    ]);

    return compact('pasien', 'poli', 'dokter', 'kunjungan', 'pemeriksaan');
}

/**
 * @param  array<int, array{0: string, 1: string}>  $statuses
 */
function riwayatEncounter(Kunjungan $kunjungan, array $statuses): void
{
    foreach ($statuses as [$status, $jam]) {
        KunjunganRiwayatStatus::create([
            'kunjungan_id' => $kunjungan->id,
            'status' => $status,
            'waktu' => Carbon::parse('2026-12-09 '.$jam, 'Asia/Jakarta'),
            'dibuat_oleh' => null,
        ]);
    }
}

function barisEncounter(Kunjungan $kunjungan, string $subKunci, string $aksi = 'PUT'): Sinkronisasi
{
    return Sinkronisasi::create([
        'jenis_resource' => 'Encounter',
        'aksi' => $aksi,
        'referensi_tabel' => 'reg_kunjungan',
        'referensi_id' => $kunjungan->id,
        'sub_kunci' => $subKunci,
        'ihs_id' => $aksi === 'PUT' ? 'enc-1' : null,
    ]);
}

function buatDiagnosisEncounter(Pemeriksaan $pemeriksaan, bool $denganCondition = true): void
{
    $icd10 = [
        Icd10::create(['kode' => 'A15.0', 'nama_diagnosis' => 'Tuberculosis of lung']),
        Icd10::create(['kode' => 'E11.9', 'nama_diagnosis' => 'Non-insulin-dependent diabetes mellitus']),
    ];

    foreach ($icd10 as $i => $icd) {
        $diagnosis = Diagnosis::create([
            'pemeriksaan_id' => $pemeriksaan->id,
            'icd10_id' => $icd->id,
            'jenis' => $i === 0 ? 'primer' : 'sekunder',
        ]);

        if ($denganCondition) {
            Sinkronisasi::create([
                'jenis_resource' => 'Condition',
                'aksi' => 'POST',
                'referensi_tabel' => 'erm_diagnosis',
                'referensi_id' => $diagnosis->id,
                'sub_kunci' => 'diag-'.$diagnosis->id,
                'status' => 'berhasil',
                'ihs_id' => 'cond-'.$diagnosis->id,
            ]);
        }
    }
}

test('payload arrived memuat identitas, poli, praktisi, dan waktu UTC', function () {
    $data = siapkanEncounterPoli();
    riwayatEncounter($data['kunjungan'], [['terdaftar', '10:00']]);

    $payload = app(EncounterPayloadBuilder::class)->bangun(barisEncounter($data['kunjungan'], 'arrived', 'POST'));

    expect($payload['resourceType'])->toBe('Encounter')
        ->and($payload['status'])->toBe('arrived')
        ->and($payload['identifier'][0])->toBe([
            'system' => 'http://sys-ids.kemkes.go.id/encounter/org-1',
            'value' => 'KJ-001',
        ])
        ->and($payload['class']['code'])->toBe('AMB')
        ->and($payload['classHistory'][0]['class']['code'])->toBe('AMB')
        ->and($payload['classHistory'][0]['period']['start'])->toBe('2026-12-09T03:00:00+00:00')
        ->and($payload['serviceType']['coding'][0])->toBe([
            'system' => 'http://snomed.info/sct',
            'code' => '419192003',
            'display' => 'Internal medicine',
        ])
        ->and($payload['subject']['reference'])->toBe('Patient/P123')
        ->and($payload['participant'][0]['type'][0]['coding'][0]['code'])->toBe('ATND')
        ->and($payload['participant'][0]['individual']['reference'])->toBe('Practitioner/N100')
        ->and($payload['period']['start'])->toBe('2026-12-09T03:00:00+00:00')
        ->and($payload['location'][0]['location']['reference'])->toBe('Location/loc-1')
        ->and($payload['serviceProvider']['reference'])->toBe('Organization/org-1')
        ->and($payload['statusHistory'])->toHaveCount(1)
        ->and($payload['statusHistory'][0]['status'])->toBe('arrived')
        ->and($payload['statusHistory'][0]['period']['start'])->toBe('2026-12-09T03:00:00+00:00')
        ->and($payload)->not->toHaveKey('diagnosis');
});

test('payload in-progress memuat riwayat arrived tertutup dan in-progress terbuka', function () {
    $data = siapkanEncounterPoli([
        'waktu_mulai' => Carbon::parse('2026-12-09 10:30:00', 'Asia/Jakarta'),
    ]);
    riwayatEncounter($data['kunjungan'], [
        ['terdaftar', '10:00'],
        ['diperiksa', '10:30'],
    ]);

    $payload = app(EncounterPayloadBuilder::class)->bangun(barisEncounter($data['kunjungan'], 'in-progress'));

    expect($payload['status'])->toBe('in-progress')
        ->and($payload['id'])->toBe('enc-1')
        ->and($payload['period'])->not->toHaveKey('end')
        ->and($payload['statusHistory'])->toHaveCount(2)
        ->and($payload['statusHistory'][0]['status'])->toBe('arrived')
        ->and($payload['statusHistory'][0]['period']['end'])->toBe('2026-12-09T03:30:00+00:00')
        ->and($payload['statusHistory'][1]['status'])->toBe('in-progress')
        ->and($payload['statusHistory'][1]['period'])->not->toHaveKey('end');
});

test('payload finished memuat diagnosis, cara keluar, dan lama perawatan', function () {
    $data = siapkanEncounterPoli([
        'waktu_mulai' => Carbon::parse('2026-12-09 10:30:00', 'Asia/Jakarta'),
        'waktu_selesai' => Carbon::parse('2026-12-09 11:00:00', 'Asia/Jakarta'),
        'kode_cara_keluar' => 'pulang',
        'nama_cara_keluar' => 'Pulang',
    ]);
    riwayatEncounter($data['kunjungan'], [
        ['terdaftar', '10:00'],
        ['diperiksa', '10:30'],
        ['selesai', '11:00'],
    ]);
    buatDiagnosisEncounter($data['pemeriksaan']);

    $payload = app(EncounterPayloadBuilder::class)->bangun(barisEncounter($data['kunjungan'], 'finished'));

    expect($payload['status'])->toBe('finished')
        ->and($payload['period']['end'])->toBe('2026-12-09T04:00:00+00:00')
        ->and($payload['classHistory'][0]['period']['end'])->toBe('2026-12-09T04:00:00+00:00')
        ->and($payload['length']['value'])->toBe(60)
        ->and($payload['length']['code'])->toBe('min')
        ->and($payload['hospitalization']['dischargeDisposition']['coding'][0])->toBe([
            'system' => 'http://terminology.hl7.org/CodeSystem/discharge-disposition',
            'code' => 'home',
            'display' => 'Home',
        ])
        ->and($payload['statusHistory'])->toHaveCount(3)
        ->and($payload['statusHistory'][2]['status'])->toBe('finished')
        ->and($payload['diagnosis'])->toHaveCount(2)
        ->and($payload['diagnosis'][0]['condition']['reference'])->toStartWith('Condition/cond-')
        ->and($payload['diagnosis'][0]['use']['coding'][0]['code'])->toBe('DD')
        ->and($payload['diagnosis'][0]['rank'])->toBe(1)
        ->and($payload['diagnosis'][1]['rank'])->toBe(2);
});

test('prasyarat IHS pasien, dokter, poli, dan organisasi gagal dengan pesan jelas', function () {
    $data = siapkanEncounterPoli();
    riwayatEncounter($data['kunjungan'], [['terdaftar', '10:00']]);
    $baris = barisEncounter($data['kunjungan'], 'arrived', 'POST');
    $builder = app(EncounterPayloadBuilder::class);

    $data['pasien']->update(['ihs_number' => null]);
    expect(fn () => $builder->bangun($baris))->toThrow(PrasyaratBelumLengkapException::class, 'IHS Number pasien');

    $data['pasien']->update(['ihs_number' => 'P123']);
    $data['dokter']->update(['ihs_practitioner_id' => null]);
    expect(fn () => $builder->bangun($baris))->toThrow(PrasyaratBelumLengkapException::class, 'IHS Practitioner dokter');

    $data['dokter']->update(['ihs_practitioner_id' => 'N100']);
    $data['poli']->update(['kode_tipe_pelayanan' => null]);
    expect(fn () => $builder->bangun($baris))->toThrow(PrasyaratBelumLengkapException::class, 'serviceType poli');

    $data['poli']->update(['kode_tipe_pelayanan' => '419192003']);
    $data['poli']->update(['ihs_location_id' => null]);
    expect(fn () => $builder->bangun($baris))->toThrow(PrasyaratBelumLengkapException::class, 'IHS Location poli');

    $data['poli']->update(['ihs_location_id' => 'loc-1']);
    config(['satusehat.organization_id' => '']);
    expect(fn () => $builder->bangun($baris))->toThrow(PrasyaratBelumLengkapException::class, 'Organization');
});

test('finished tanpa cara keluar atau waktu selesai gagal permanen', function () {
    $data = siapkanEncounterPoli([
        'waktu_mulai' => Carbon::parse('2026-12-09 10:30:00', 'Asia/Jakarta'),
        'waktu_selesai' => null,
        'kode_cara_keluar' => null,
    ]);
    riwayatEncounter($data['kunjungan'], [['terdaftar', '10:00'], ['diperiksa', '10:30']]);
    $builder = app(EncounterPayloadBuilder::class);
    $baris = barisEncounter($data['kunjungan'], 'finished');

    expect(fn () => $builder->bangun($baris))->toThrow(PrasyaratBelumLengkapException::class, 'Waktu selesai');

    $data['kunjungan']->update([
        'waktu_selesai' => Carbon::parse('2026-12-09 11:00:00', 'Asia/Jakarta'),
    ]);
    expect(fn () => $builder->bangun($baris))->toThrow(PrasyaratBelumLengkapException::class, 'Cara keluar');

    $data['kunjungan']->update([
        'kode_cara_keluar' => 'pulang',
        'nama_cara_keluar' => 'Pulang',
    ]);
    buatDiagnosisEncounter($data['pemeriksaan'], denganCondition: false);
    expect(fn () => $builder->bangun($baris))->toThrow(PrasyaratBelumLengkapException::class, 'Condition diagnosis');
});

test('riwayat status dipakai saat kolom waktu kosong', function () {
    $data = siapkanEncounterPoli([
        'waktu_datang' => null,
        'waktu_mulai' => null,
    ]);
    riwayatEncounter($data['kunjungan'], [
        ['terdaftar', '10:00'],
        ['diperiksa', '10:30'],
    ]);

    $payload = app(EncounterPayloadBuilder::class)->bangun(barisEncounter($data['kunjungan'], 'in-progress'));

    expect($payload['period']['start'])->toBe('2026-12-09T03:00:00+00:00')
        ->and($payload['statusHistory'][0]['period']['end'])->toBe('2026-12-09T03:30:00+00:00')
        ->and($payload['statusHistory'][1]['period']['start'])->toBe('2026-12-09T03:30:00+00:00');
});

test('peta cara keluar kosong gagal permanen', function () {
    $data = siapkanEncounterPoli([
        'waktu_mulai' => Carbon::parse('2026-12-09 10:30:00', 'Asia/Jakarta'),
        'waktu_selesai' => Carbon::parse('2026-12-09 11:00:00', 'Asia/Jakarta'),
        'kode_cara_keluar' => 'pulang',
    ]);
    riwayatEncounter($data['kunjungan'], [['terdaftar', '10:00'], ['diperiksa', '10:30'], ['selesai', '11:00']]);
    buatDiagnosisEncounter($data['pemeriksaan']);
    config(['satusehat.cara_keluar' => []]);

    expect(fn () => app(EncounterPayloadBuilder::class)->bangun(barisEncounter($data['kunjungan'], 'finished')))
        ->toThrow(PrasyaratBelumLengkapException::class, 'Cara keluar');
});

test('serviceType memakai kode sebagai display bila nama kosong', function () {
    $data = siapkanEncounterPoli();
    $data['poli']->update(['nama_tipe_pelayanan' => null]);
    riwayatEncounter($data['kunjungan'], [['terdaftar', '10:00']]);

    $payload = app(EncounterPayloadBuilder::class)->bangun(barisEncounter($data['kunjungan'], 'arrived', 'POST'));

    expect($payload['serviceType']['coding'][0]['display'])->toBe('419192003');
});

test('waktu datang kosong memakai created_at', function () {
    $data = siapkanEncounterPoli([
        'waktu_datang' => null,
        'created_at' => Carbon::parse('2026-12-09 10:00:00', 'Asia/Jakarta'),
    ]);

    $payload = app(EncounterPayloadBuilder::class)->bangun(barisEncounter($data['kunjungan'], 'arrived', 'POST'));

    expect($payload['period']['start'])->toBe('2026-12-09T03:00:00+00:00');
});

test('kunjungan lab mandiri memakai poli LAB dan dokter lab', function () {
    $pasien = Pasien::factory()->create(['nik' => '3273010101010002', 'ihs_number' => 'P123']);
    $poliLab = Poli::factory()->create([
        'kode' => 'LAB',
        'nama' => 'Laboratorium',
        'kode_tipe_pelayanan' => '419192003',
        'nama_tipe_pelayanan' => 'Internal medicine',
        'ihs_location_id' => 'loc-lab',
    ]);
    $dokter = Dokter::factory()->create([
        'nama' => 'dr. Lab',
        'poli_id' => $poliLab->id,
        'ihs_practitioner_id' => 'N100',
        'nik' => null,
        'tarif_konsultasi' => 0,
    ]);
    $kunjungan = Kunjungan::factory()->create([
        'pasien_id' => $pasien->id,
        'no_kunjungan' => 'KJ-LAB-1',
        'jenis_kunjungan' => 'lab_mandiri',
        'waktu_datang' => Carbon::parse('2026-12-09 10:00:00', 'Asia/Jakarta'),
    ]);
    Permintaan::create([
        'no_permintaan' => 'LP-1',
        'kunjungan_id' => $kunjungan->id,
        'sumber' => 'mandiri',
        'rujukan_lab_id' => null,
        'dokter_id' => $dokter->id,
        'petugas_id' => User::factory()->create()->id,
        'status' => 'menunggu',
        'dikunci' => false,
        'antrean_id' => null,
    ]);
    riwayatEncounter($kunjungan, [['terdaftar', '10:00']]);

    $payload = app(EncounterPayloadBuilder::class)->bangun(barisEncounter($kunjungan, 'arrived', 'POST'));

    expect($payload['serviceType']['coding'][0]['code'])->toBe('419192003')
        ->and($payload['location'][0]['location']['reference'])->toBe('Location/loc-lab')
        ->and($payload['participant'][0]['individual']['reference'])->toBe('Practitioner/N100');
});

test('kunjungan apotek umum memakai config serviceType dan lokasi APT', function () {
    config([
        'satusehat.service_type_apotek' => '64',
        'satusehat.nama_service_type_apotek' => 'Pharmacy',
        'satusehat.service_type_apotek_system' => 'http://terminology.hl7.org/CodeSystem/service-type',
    ]);

    $pasien = Pasien::factory()->create(['nik' => '3273010101010003', 'ihs_number' => 'P123']);
    $user = User::factory()->create(['nama' => 'apt. Uji']);
    Nakes::create([
        'nama' => 'apt. Uji',
        'jenis' => 'apoteker',
        'pengguna_id' => $user->id,
        'ihs_practitioner_id' => 'N300',
    ]);
    Lokasi::create(['kode' => 'APT', 'nama' => 'Apotek', 'ihs_location_id' => 'loc-apt']);
    $kunjungan = Kunjungan::factory()->create([
        'pasien_id' => $pasien->id,
        'no_kunjungan' => 'KJ-APT-1',
        'jenis_kunjungan' => 'apotek_umum',
        'waktu_datang' => Carbon::parse('2026-12-09 10:00:00', 'Asia/Jakarta'),
    ]);
    PenjualanUmum::create([
        'no_penjualan' => 'PJ-1',
        'kunjungan_id' => $kunjungan->id,
        'pasien_id' => $pasien->id,
        'tanggal' => today(),
        'petugas_id' => $user->id,
        'status' => 'draf',
    ]);
    riwayatEncounter($kunjungan, [['terdaftar', '10:00']]);

    $payload = app(EncounterPayloadBuilder::class)->bangun(barisEncounter($kunjungan, 'arrived', 'POST'));

    expect($payload['serviceType']['coding'][0])->toBe([
        'system' => 'http://terminology.hl7.org/CodeSystem/service-type',
        'code' => '64',
        'display' => 'Pharmacy',
    ])
        ->and($payload['location'][0]['location']['reference'])->toBe('Location/loc-apt')
        ->and($payload['participant'][0]['individual']['reference'])->toBe('Practitioner/N300');
});
