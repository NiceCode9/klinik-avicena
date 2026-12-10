<?php

use App\Events\KunjunganSelesai;
use App\Jobs\SatuSehat\SatuSehatSyncJob;
use App\Listeners\SatuSehat\CompositionListener;
use App\Models\Erm\Diagnosis;
use App\Models\Erm\Pemeriksaan;
use App\Models\Erm\Resep;
use App\Models\Erm\ResepItem;
use App\Models\Lab\Hasil;
use App\Models\Lab\Permintaan;
use App\Models\Lab\PermintaanDetail;
use App\Models\Lab\Spesimen;
use App\Models\Master\Dokter;
use App\Models\Master\Icd10;
use App\Models\Master\Obat;
use App\Models\Master\ParameterLab;
use App\Models\Master\Pasien;
use App\Models\Master\PemeriksaanLab;
use App\Models\Master\Poli;
use App\Models\Master\Satuan;
use App\Models\Registrasi\Kunjungan;
use App\Models\Registrasi\Ttv;
use App\Models\SatuSehat\Sinkronisasi;
use App\Services\SatuSehat\Payload\CompositionPayloadBuilder;
use App\Services\SatuSehat\PrasyaratBelumLengkapException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    Queue::fake();
    config(['satusehat.organization_id' => 'org-1']);
});

function buatSyncComposition(
    string $resource,
    string $tabel,
    int $id,
    string $subKunci = '',
    string $status = 'berhasil',
    ?string $ihsId = 'ref-1',
): Sinkronisasi {
    return Sinkronisasi::create([
        'jenis_resource' => $resource,
        'aksi' => $resource === 'Encounter' && $subKunci === 'finished' ? 'PUT' : 'POST',
        'referensi_tabel' => $tabel,
        'referensi_id' => $id,
        'sub_kunci' => $subKunci,
        'status' => $status,
        'ihs_id' => $ihsId,
    ]);
}

function siapkanComposition(array $gantiPemeriksaan = []): array
{
    $pasien = Pasien::factory()->create([
        'nik' => '3273010101010009',
        'nama_lengkap' => 'Budi Santoso',
        'ihs_number' => 'P123',
    ]);
    $dokter = Dokter::factory()->create([
        'nama' => 'dr. Avicena',
        'ihs_practitioner_id' => 'N100',
        'nik' => null,
        'tarif_konsultasi' => 0,
    ]);
    $poli = Poli::factory()->create();
    $kunjungan = Kunjungan::factory()->create([
        'pasien_id' => $pasien->id,
        'jenis_kunjungan' => 'poli',
        'status' => 'selesai',
        'ihs_encounter_id' => 'enc-1',
        'waktu_selesai' => now(),
    ]);
    $pemeriksaan = Pemeriksaan::create(array_merge([
        'kunjungan_id' => $kunjungan->id,
        'antrean_id' => null,
        'poli_id' => $poli->id,
        'dokter_id' => $dokter->id,
        'subjektif' => 'Demam dan batuk sejak dua hari.',
        'objektif' => 'Tenggorokan hiperemis, suhu 38 derajat.',
        'asesmen' => 'Infeksi saluran napas atas akut.',
        'rencana' => 'Istirahat, banyak minum, kontrol bila memberat.',
        'dikunci' => true,
        'dikunci_pada' => now(),
    ], $gantiPemeriksaan));

    $icd10 = Icd10::create(['kode' => 'J06.9', 'nama_diagnosis' => 'Infeksi saluran napas atas akut']);
    $diagnosis = Diagnosis::create([
        'pemeriksaan_id' => $pemeriksaan->id,
        'icd10_id' => $icd10->id,
        'jenis' => 'primer',
    ]);

    $ttv = Ttv::create([
        'kunjungan_id' => $kunjungan->id,
        'tekanan_darah_sistolik' => 120,
        'tekanan_darah_diastolik' => 80,
        'nadi' => 88,
        'frekuensi_napas' => 18,
        'suhu' => 38,
        'berat_badan' => 60,
        'tinggi_badan' => 170,
        'saturasi_oksigen' => 98,
        'gula_darah' => null,
        'skala_nyeri' => null,
        'perawat_id' => null,
    ]);

    $satuan = Satuan::create(['nama' => 'tablet']);
    $obat = Obat::create([
        'kode' => 'OBT-1',
        'nama' => 'Paracetamol 500 mg',
        'satuan_id' => $satuan->id,
        'golongan' => 'bebas',
    ]);
    $resep = Resep::create([
        'pemeriksaan_id' => $pemeriksaan->id,
        'dokter_id' => $dokter->id,
        'no_resep' => 'RSP-1',
        'status' => 'diserahkan',
    ]);
    ResepItem::create([
        'resep_id' => $resep->id,
        'jenis' => 'reguler',
        'obat_id' => $obat->id,
        'jumlah' => 10,
        'aturan_pakai' => '3x1 sesudah makan',
    ]);

    $pemeriksaanLab = PemeriksaanLab::create(['kode' => 'LAB-1', 'nama' => 'Hematologi', 'tarif' => 0]);
    $parameter = ParameterLab::create([
        'nama_parameter' => 'Hemoglobin',
        'kode_loinc' => '718-7',
        'nama_loinc' => 'Hemoglobin',
        'satuan' => 'g/dL',
        'satuan_ucum' => 'g/dL',
        'jenis_nilai' => 'numerik',
    ]);
    $pemeriksaanLab->parameterLab()->attach($parameter->id, ['urutan' => 1]);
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
        'pemeriksaan_lab_id' => $pemeriksaanLab->id,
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
    $hasil = Hasil::create([
        'permintaan_detail_id' => $detail->id,
        'parameter_lab_id' => $parameter->id,
        'nilai' => '14',
        'satuan' => 'g/dL',
        'nilai_rujukan' => '12 - 16',
        'penanda' => 'normal',
        'diinput_oleh' => null,
    ]);

    return compact(
        'pasien', 'dokter', 'kunjungan', 'pemeriksaan', 'diagnosis',
        'ttv', 'detail', 'spesimen', 'hasil',
    );
}

function barisComposition(Kunjungan $kunjungan): Sinkronisasi
{
    return Sinkronisasi::create([
        'jenis_resource' => 'Composition',
        'aksi' => 'POST',
        'referensi_tabel' => 'reg_kunjungan',
        'referensi_id' => $kunjungan->id,
        'sub_kunci' => '',
    ]);
}

test('builder Composition memuat seluruh section dan referensi IHS', function () {
    $data = siapkanComposition();

    buatSyncComposition('Encounter', 'reg_kunjungan', $data['kunjungan']->id, 'arrived', 'berhasil', 'enc-1');
    buatSyncComposition('Encounter', 'reg_kunjungan', $data['kunjungan']->id, 'finished', 'berhasil', 'enc-1');
    buatSyncComposition('Condition', 'erm_diagnosis', $data['diagnosis']->id, 'diag-'.$data['diagnosis']->id, 'berhasil', 'cond-1');
    buatSyncComposition('Observation', 'reg_ttv', $data['ttv']->id, 'tekanan_darah', 'berhasil', 'obs-td');
    buatSyncComposition('Observation', 'reg_ttv', $data['ttv']->id, 'suhu', 'berhasil', 'obs-suhu');
    buatSyncComposition('Observation', 'reg_ttv', $data['ttv']->id, 'nadi', 'gagal', null);
    buatSyncComposition('ServiceRequest', 'lab_permintaan_detail', $data['detail']->id, 'lab-1', 'berhasil', 'sr-1');
    buatSyncComposition('Specimen', 'lab_spesimen', $data['spesimen']->id, '', 'berhasil', 'spec-1');
    buatSyncComposition('Observation', 'lab_hasil', $data['hasil']->id, (string) $data['hasil']->id, 'berhasil', 'obs-lab-1');

    $payload = app(CompositionPayloadBuilder::class)->bangun(barisComposition($data['kunjungan']));

    expect($payload['resourceType'])->toBe('Composition')
        ->and($payload['status'])->toBe('final')
        ->and($payload['type']['coding'][0]['code'])->toBe('88645-7')
        ->and($payload['category'][0]['coding'][0]['code'])->toBe('LP173421-1')
        ->and($payload['subject']['reference'])->toBe('Patient/P123')
        ->and($payload['encounter']['reference'])->toBe('Encounter/enc-1')
        ->and($payload['author'][0]['reference'])->toBe('Practitioner/N100')
        ->and($payload['custodian']['reference'])->toBe('Organization/org-1')
        ->and($payload['attester'][0]['mode'])->toBe('legal')
        ->and(collect($payload['section'])->pluck('title')->all())->toBe([
            'Anamnesis',
            'Pemeriksaan Fisik',
            'Pemeriksaan Penunjang',
            'Diagnosis',
            'Farmasi',
            'Rencana Tindak Lanjut',
        ]);

    $fisik = $payload['section'][1]['section'];
    expect($fisik[0]['entry'])->toBe([
        ['reference' => 'Observation/obs-td'],
        ['reference' => 'Observation/obs-suhu'],
    ]);

    $lab = $payload['section'][2]['section'][0]['entry'];
    expect($lab)->toBe([
        ['reference' => 'ServiceRequest/sr-1'],
        ['reference' => 'Specimen/spec-1'],
        ['reference' => 'Observation/obs-lab-1'],
    ]);

    expect($payload['section'][3]['section'][0]['entry'])->toBe([['reference' => 'Condition/cond-1']])
        ->and($payload['section'][3]['section'][0]['text']['div'])->toContain('J06.9')
        ->and($payload['section'][4]['section'][0]['text']['div'])->toContain('Paracetamol 500 mg')
        ->and($payload['section'][5]['text']['div'])->toContain('Istirahat');
});

test('builder Composition menolak resume medis tanpa isi', function () {
    $data = siapkanComposition([
        'subjektif' => null,
        'objektif' => null,
        'asesmen' => null,
        'rencana' => null,
    ]);
    $data['diagnosis']->delete();
    $data['pemeriksaan']->resep()->update(['status' => 'batal']);

    expect(fn () => app(CompositionPayloadBuilder::class)->bangun(barisComposition($data['kunjungan'])))
        ->toThrow(PrasyaratBelumLengkapException::class, 'belum memiliki isi');
});

test('listener KunjunganSelesai membuat Composition setelah Encounter finished', function () {
    $data = siapkanComposition();
    $finished = buatSyncComposition('Encounter', 'reg_kunjungan', $data['kunjungan']->id, 'finished', 'berhasil', 'enc-1');
    $condition = buatSyncComposition('Condition', 'erm_diagnosis', $data['diagnosis']->id, 'diag-'.$data['diagnosis']->id, 'berhasil', 'cond-1');
    $ttv = buatSyncComposition('Observation', 'reg_ttv', $data['ttv']->id, 'suhu', 'berhasil', 'obs-suhu');

    app(CompositionListener::class)->handle(new KunjunganSelesai($data['kunjungan']));

    $composition = Sinkronisasi::where('jenis_resource', 'Composition')->first();

    expect($composition)->not->toBeNull()
        ->and($composition->referensi_tabel)->toBe('reg_kunjungan')
        ->and($composition->referensi_id)->toBe($data['kunjungan']->id)
        ->and($composition->bergantungPada()->pluck('sts_sinkronisasi.id')->sort()->values()->all())
        ->toBe(collect([$finished->id, $condition->id, $ttv->id])->sort()->values()->all());

    Queue::assertPushed(SatuSehatSyncJob::class, fn (SatuSehatSyncJob $job) => $job->sinkronisasi->id === $composition->id);
});

test('Composition tidak dibuat bila Encounter belum finished', function () {
    $data = siapkanComposition();
    buatSyncComposition('Encounter', 'reg_kunjungan', $data['kunjungan']->id, 'arrived', 'berhasil', 'enc-1');

    app(CompositionListener::class)->handle(new KunjunganSelesai($data['kunjungan']));

    expect(Sinkronisasi::where('jenis_resource', 'Composition')->exists())->toBeFalse();
    Queue::assertNotPushed(SatuSehatSyncJob::class);
});
