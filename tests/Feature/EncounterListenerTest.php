<?php

use App\Events\KunjunganDidaftarkan;
use App\Events\PemeriksaanDimulai;
use App\Events\PemeriksaanSelesai;
use App\Jobs\SatuSehat\SatuSehatSyncJob;
use App\Listeners\SatuSehat\EncounterFinishedListener;
use App\Models\Erm\Diagnosis;
use App\Models\Erm\Pemeriksaan;
use App\Models\Master\Dokter;
use App\Models\Master\Icd10;
use App\Models\Master\Pasien;
use App\Models\Master\Poli;
use App\Models\Registrasi\Kunjungan;
use App\Models\SatuSehat\Sinkronisasi;
use App\Services\SatuSehat\FakeSatuSehatClient;
use App\Services\SatuSehat\HasilKirim;
use App\Services\SatuSehat\Payload\EncounterPayloadBuilder;
use App\Services\SatuSehat\PayloadBuilderResolver;
use App\Services\SatuSehat\SinkronisasiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    Queue::fake();
    config(['satusehat.organization_id' => 'org-1']);
});

/**
 * @return array{kunjungan: Kunjungan, pemeriksaan: Pemeriksaan}
 */
function siapkanKunjunganListener(): array
{
    $pasien = Pasien::factory()->create(['nik' => '3273010101010001']);
    $poli = Poli::factory()->create(['kode' => 'INT', 'nama' => 'Poli Umum']);
    $dokter = Dokter::factory()->create([
        'nama' => 'dr. Uji',
        'poli_id' => $poli->id,
        'nik' => null,
        'tarif_konsultasi' => 0,
    ]);
    $kunjungan = Kunjungan::factory()->create([
        'pasien_id' => $pasien->id,
        'jenis_kunjungan' => 'poli',
    ]);
    $pemeriksaan = Pemeriksaan::factory()->create([
        'kunjungan_id' => $kunjungan->id,
        'poli_id' => $poli->id,
        'dokter_id' => $dokter->id,
    ]);

    return compact('kunjungan', 'pemeriksaan');
}

function barisEncounterUntuk(string $subKunci): ?Sinkronisasi
{
    return Sinkronisasi::where('jenis_resource', 'Encounter')
        ->where('referensi_tabel', 'reg_kunjungan')
        ->where('sub_kunci', $subKunci)
        ->first();
}

test('event pendaftaran membuat baris arrived dan menjadwalkan job', function () {
    $data = siapkanKunjunganListener();

    KunjunganDidaftarkan::dispatch($data['kunjungan']);

    $baris = barisEncounterUntuk('arrived');

    expect($baris)->not->toBeNull()
        ->and($baris->aksi)->toBe('POST')
        ->and($baris->referensi_id)->toBe($data['kunjungan']->id)
        ->and($baris->status)->toBe('menunggu');

    Queue::assertPushed(SatuSehatSyncJob::class, fn (SatuSehatSyncJob $job) => $job->sinkronisasi->id === $baris->id);
});

test('event mulai membuat baris in-progress dengan induk arrived', function () {
    $data = siapkanKunjunganListener();
    $arrived = app(SinkronisasiService::class)->buat('Encounter', 'POST', $data['kunjungan'], 'arrived');

    PemeriksaanDimulai::dispatch($data['pemeriksaan']);

    $baris = barisEncounterUntuk('in-progress');

    expect($baris)->not->toBeNull()
        ->and($baris->aksi)->toBe('PUT')
        ->and($baris->bergantungPada()->get()->pluck('id')->all())->toBe([$arrived->id]);

    Queue::assertPushed(SatuSehatSyncJob::class, fn (SatuSehatSyncJob $job) => $job->sinkronisasi->id === $baris->id);
});

test('event mulai membuat arrived bila belum ada', function () {
    $data = siapkanKunjunganListener();

    PemeriksaanDimulai::dispatch($data['pemeriksaan']);

    $arrived = barisEncounterUntuk('arrived');
    $baris = barisEncounterUntuk('in-progress');

    expect($arrived)->not->toBeNull()
        ->and($baris)->not->toBeNull()
        ->and($baris->bergantungPada()->get()->pluck('id')->all())->toBe([$arrived->id]);

    Queue::assertPushed(SatuSehatSyncJob::class, fn (SatuSehatSyncJob $job) => $job->sinkronisasi->id === $arrived->id);
});

test('event selesai membuat baris finished dengan induk in-progress dan condition', function () {
    $data = siapkanKunjunganListener();
    $layanan = app(SinkronisasiService::class);
    $arrived = $layanan->buat('Encounter', 'POST', $data['kunjungan'], 'arrived');
    $inProgress = $layanan->buat('Encounter', 'PUT', $data['kunjungan'], 'in-progress', [$arrived]);

    $icd10 = Icd10::create(['kode' => 'A15.0', 'nama_diagnosis' => 'Tuberculosis of lung']);
    $diagnosis = Diagnosis::create([
        'pemeriksaan_id' => $data['pemeriksaan']->id,
        'icd10_id' => $icd10->id,
        'jenis' => 'primer',
    ]);
    $condition = Sinkronisasi::create([
        'jenis_resource' => 'Condition',
        'aksi' => 'POST',
        'referensi_tabel' => 'erm_diagnosis',
        'referensi_id' => $diagnosis->id,
        'sub_kunci' => 'diag-'.$diagnosis->id,
        'status' => 'berhasil',
        'ihs_id' => 'cond-1',
    ]);

    PemeriksaanSelesai::dispatch($data['pemeriksaan']);

    $baris = barisEncounterUntuk('finished');

    expect($baris)->not->toBeNull()
        ->and($baris->aksi)->toBe('PUT')
        ->and($baris->bergantungPada()->get()->pluck('id')->sort()->values()->all())
        ->toBe(collect([$arrived->id, $inProgress->id, $condition->id])->sort()->values()->all());

    Queue::assertPushed(SatuSehatSyncJob::class, fn (SatuSehatSyncJob $job) => $job->sinkronisasi->id === $baris->id);
});

test('event selesai tanpa in-progress tetap menunggu arrived', function () {
    $data = siapkanKunjunganListener();
    $layanan = app(SinkronisasiService::class);
    $arrived = $layanan->buat('Encounter', 'POST', $data['kunjungan'], 'arrived');

    $icd10 = Icd10::create(['kode' => 'A15.0', 'nama_diagnosis' => 'Tuberculosis of lung']);
    $diagnosis = Diagnosis::create([
        'pemeriksaan_id' => $data['pemeriksaan']->id,
        'icd10_id' => $icd10->id,
        'jenis' => 'primer',
    ]);
    $condition = Sinkronisasi::create([
        'jenis_resource' => 'Condition',
        'aksi' => 'POST',
        'referensi_tabel' => 'erm_diagnosis',
        'referensi_id' => $diagnosis->id,
        'sub_kunci' => 'diag-'.$diagnosis->id,
        'status' => 'berhasil',
        'ihs_id' => 'cond-1',
    ]);

    PemeriksaanSelesai::dispatch($data['pemeriksaan']);

    $baris = barisEncounterUntuk('finished');

    expect($baris)->not->toBeNull()
        ->and($baris->bergantungPada()->get()->pluck('id')->sort()->values()->all())
        ->toBe(collect([$arrived->id, $condition->id])->sort()->values()->all());
});

test('listener finished tanpa condition tidak menjadwalkan pengiriman', function () {
    $data = siapkanKunjunganListener();
    $layanan = app(SinkronisasiService::class);
    $arrived = $layanan->buat('Encounter', 'POST', $data['kunjungan'], 'arrived');
    $layanan->buat('Encounter', 'PUT', $data['kunjungan'], 'in-progress', [$arrived]);

    $icd10 = Icd10::create(['kode' => 'A15.0', 'nama_diagnosis' => 'Tuberculosis of lung']);
    Diagnosis::create([
        'pemeriksaan_id' => $data['pemeriksaan']->id,
        'icd10_id' => $icd10->id,
        'jenis' => 'primer',
    ]);

    app(EncounterFinishedListener::class)->handle(new PemeriksaanSelesai($data['pemeriksaan']));

    $baris = barisEncounterUntuk('finished');

    expect($baris)->not->toBeNull()
        ->and($baris->status)->toBe('menunggu');

    Queue::assertNotPushed(SatuSehatSyncJob::class, fn (SatuSehatSyncJob $job) => $job->sinkronisasi->id === $baris->id);
});

test('event selesai ulang mengembalikan finished berhasil ke menunggu', function () {
    $data = siapkanKunjunganListener();
    $layanan = app(SinkronisasiService::class);
    $arrived = $layanan->buat('Encounter', 'POST', $data['kunjungan'], 'arrived');
    $layanan->buat('Encounter', 'PUT', $data['kunjungan'], 'in-progress', [$arrived]);

    $icd10 = Icd10::create(['kode' => 'A15.0', 'nama_diagnosis' => 'Tuberculosis of lung']);
    $diagnosis = Diagnosis::create([
        'pemeriksaan_id' => $data['pemeriksaan']->id,
        'icd10_id' => $icd10->id,
        'jenis' => 'primer',
    ]);
    Sinkronisasi::create([
        'jenis_resource' => 'Condition',
        'aksi' => 'POST',
        'referensi_tabel' => 'erm_diagnosis',
        'referensi_id' => $diagnosis->id,
        'sub_kunci' => 'diag-'.$diagnosis->id,
        'status' => 'berhasil',
        'ihs_id' => 'cond-1',
    ]);

    $finished = $layanan->buat('Encounter', 'PUT', $data['kunjungan'], 'finished');
    $finished->update(['status' => 'berhasil', 'ihs_id' => 'enc-1']);

    PemeriksaanSelesai::dispatch($data['pemeriksaan']);

    expect($finished->refresh()->status)->toBe('menunggu')
        ->and($finished->ihs_id)->toBe('enc-1');

    Queue::assertPushed(SatuSehatSyncJob::class, fn (SatuSehatSyncJob $job) => $job->sinkronisasi->id === $finished->id);
});

test('event pendaftaran sampai job mengirim Encounter memakai builder asli', function () {
    $data = siapkanKunjunganListener();
    $data['kunjungan']->pasien->update(['ihs_number' => 'P123']);
    $data['pemeriksaan']->poli->update([
        'kode_tipe_pelayanan' => '419192003',
        'nama_tipe_pelayanan' => 'Internal medicine',
        'ihs_location_id' => 'loc-1',
    ]);
    $data['pemeriksaan']->dokter->update(['ihs_practitioner_id' => 'N100']);

    KunjunganDidaftarkan::dispatch($data['kunjungan']);

    $baris = barisEncounterUntuk('arrived');
    $fake = new FakeSatuSehatClient;
    $fake->atur('post', 'Encounter', new HasilKirim(
        true,
        'enc-1',
        201,
        ['resourceType' => 'Encounter', 'id' => 'enc-1'],
    ));

    $job = new SatuSehatSyncJob($baris);
    $job->handle($fake, new PayloadBuilderResolver(['Encounter' => new EncounterPayloadBuilder]));

    expect($baris->refresh()->status)->toBe('berhasil')
        ->and($data['kunjungan']->refresh()->ihs_encounter_id)->toBe('enc-1')
        ->and($fake->panggilan[0]['path'])->toBe('Encounter')
        ->and($fake->panggilan[0]['payload']['status'])->toBe('arrived');
});

test('event pendaftaran berulang tidak menggandakan baris', function () {
    $data = siapkanKunjunganListener();

    KunjunganDidaftarkan::dispatch($data['kunjungan']);
    KunjunganDidaftarkan::dispatch($data['kunjungan']);

    expect(Sinkronisasi::where('jenis_resource', 'Encounter')->count())->toBe(1);
});
