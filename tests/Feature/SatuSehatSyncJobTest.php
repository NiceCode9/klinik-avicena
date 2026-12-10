<?php

use App\Jobs\SatuSehat\SatuSehatSyncJob;
use App\Jobs\SatuSehat\TungguIndukJob;
use App\Models\Erm\Diagnosis;
use App\Models\Erm\Pemeriksaan;
use App\Models\Master\Icd10;
use App\Models\Registrasi\Kunjungan;
use App\Models\SatuSehat\Sinkronisasi;
use App\Services\SatuSehat\FakeSatuSehatClient;
use App\Services\SatuSehat\HasilKirim;
use App\Services\SatuSehat\PayloadBuilder;
use App\Services\SatuSehat\PayloadBuilderResolver;
use App\Services\SatuSehat\PrasyaratBelumLengkapException;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

function buatBarisSync(string $jenis, string $aksi, array $ganti = []): Sinkronisasi
{
    return Sinkronisasi::create($ganti + [
        'jenis_resource' => $jenis,
        'aksi' => $aksi,
        'referensi_tabel' => 'reg_kunjungan',
        'referensi_id' => 1,
        'sub_kunci' => '',
    ]);
}

class PembuatPayloadUji implements PayloadBuilder
{
    public int $dipanggil = 0;

    public function __construct(
        public array $payload = ['resourceType' => 'Encounter'],
        public ?Throwable $lempar = null,
    ) {}

    public function bangun(Sinkronisasi $baris): array
    {
        $this->dipanggil++;

        if ($this->lempar) {
            throw $this->lempar;
        }

        return $this->payload;
    }
}

test('job mengirim payload, menyimpan hasil, dan melepas anak', function () {
    Queue::fake();
    $baris = buatBarisSync('Encounter', 'POST', ['sub_kunci' => 'arrived']);
    $anak = buatBarisSync('Condition', 'POST', ['sub_kunci' => 'diag-1']);
    $anak->bergantungPada()->attach($baris);

    $fake = new FakeSatuSehatClient;
    $fake->atur('post', 'Encounter', new HasilKirim(
        true,
        'enc-1',
        201,
        ['resourceType' => 'Encounter', 'id' => 'enc-1'],
    ));
    $pembuat = new PembuatPayloadUji(['resourceType' => 'Encounter', 'status' => 'arrived']);
    $job = new SatuSehatSyncJob($baris);
    $resolver = new PayloadBuilderResolver(['Encounter' => $pembuat]);

    $job->handle($fake, $resolver);

    $baris->refresh();

    expect($baris->status)->toBe('berhasil')
        ->and($baris->ihs_id)->toBe('enc-1')
        ->and($baris->payload)->toEqual(['resourceType' => 'Encounter', 'status' => 'arrived'])
        ->and($baris->jumlah_percobaan)->toBe(1)
        ->and($baris->terkirim_pada)->not->toBeNull()
        ->and($fake->panggilan)->toHaveCount(1)
        ->and($fake->panggilan[0]['method'])->toBe('POST')
        ->and($fake->panggilan[0]['path'])->toBe('Encounter');

    Queue::assertPushed(SatuSehatSyncJob::class, fn (SatuSehatSyncJob $job) => $job->sinkronisasi->id === $anak->id);

    $job->handle($fake, $resolver);

    expect($fake->panggilan)->toHaveCount(1);
});

test('PUT memakai ihs_id pada path', function () {
    $baris = buatBarisSync('Encounter', 'PUT', ['sub_kunci' => 'finished', 'ihs_id' => 'enc-1']);
    $fake = new FakeSatuSehatClient;
    $fake->atur('put', 'Encounter/enc-1', new HasilKirim(true, 'enc-1', 200, ['resourceType' => 'Encounter']));
    $pembuat = new PembuatPayloadUji(['resourceType' => 'Encounter', 'status' => 'finished']);
    $job = new SatuSehatSyncJob($baris);

    $job->handle($fake, new PayloadBuilderResolver(['Encounter' => $pembuat]));

    expect($fake->panggilan)->toHaveCount(1)
        ->and($fake->panggilan[0]['method'])->toBe('PUT')
        ->and($fake->panggilan[0]['path'])->toBe('Encounter/enc-1')
        ->and($baris->refresh()->status)->toBe('berhasil');
});

test('baris Re-sync yang sudah punya ihs_id dikirim PUT tanpa duplikasi', function () {
    $baris = buatBarisSync('Observation', 'POST', [
        'sub_kunci' => '1',
        'status' => 'menunggu',
        'ihs_id' => 'obs-1',
    ]);
    $fake = new FakeSatuSehatClient;
    $fake->atur('put', 'Observation/obs-1', new HasilKirim(true, 'obs-1', 200, ['resourceType' => 'Observation']));
    $job = new SatuSehatSyncJob($baris);

    $job->handle($fake, new PayloadBuilderResolver(['Observation' => new PembuatPayloadUji(['resourceType' => 'Observation'])]));

    expect($fake->panggilan)->toHaveCount(1)
        ->and($fake->panggilan[0]['method'])->toBe('PUT')
        ->and($fake->panggilan[0]['path'])->toBe('Observation/obs-1')
        ->and($fake->panggilan[0]['payload']['id'])->toBe('obs-1')
        ->and($baris->refresh()->status)->toBe('berhasil');
});

test('PUT tanpa ihs_id gagal permanen tanpa HTTP', function () {
    $baris = buatBarisSync('Encounter', 'PUT', ['sub_kunci' => 'finished']);
    $fake = new FakeSatuSehatClient;
    $pembuat = new PembuatPayloadUji(['resourceType' => 'Encounter']);
    $job = new SatuSehatSyncJob($baris);

    $job->handle($fake, new PayloadBuilderResolver(['Encounter' => $pembuat]));

    expect($baris->refresh()->status)->toBe('gagal')
        ->and($baris->pesan_galat)->toContain('IHS ID')
        ->and($baris->payload)->toBeNull()
        ->and($baris->jumlah_percobaan)->toBe(0)
        ->and($fake->panggilan)->toBe([]);
});

test('induk yang masih menunggu menjadwalkan job tunggu tanpa menambah percobaan', function () {
    Queue::fake();
    $induk = buatBarisSync('Encounter', 'POST', ['sub_kunci' => 'arrived']);
    $anak = buatBarisSync('Condition', 'POST', ['sub_kunci' => 'diag-1']);
    $anak->bergantungPada()->attach($induk);

    $fake = new FakeSatuSehatClient;
    $pembuat = new PembuatPayloadUji;
    $job = new SatuSehatSyncJob($anak);

    $job->handle($fake, new PayloadBuilderResolver(['Condition' => $pembuat]));

    $anak->refresh();

    expect($pembuat->dipanggil)->toBe(0)
        ->and($anak->status)->toBe('menunggu')
        ->and($anak->jumlah_percobaan)->toBe(0)
        ->and($fake->panggilan)->toBe([]);

    Queue::assertPushed(TungguIndukJob::class, fn (TungguIndukJob $job) => $job->sinkronisasi->id === $anak->id);
});

test('job tunggu mengirim ulang job sinkronisasi', function () {
    Queue::fake();
    $baris = buatBarisSync('Encounter', 'POST', ['sub_kunci' => 'arrived']);
    $job = new TungguIndukJob($baris);

    $job->handle();

    expect($job->uniqueFor)->toBe(3600)
        ->and($job->queue)->toBe('satusehat');

    Queue::assertPushed(SatuSehatSyncJob::class, fn (SatuSehatSyncJob $job) => $job->sinkronisasi->id === $baris->id);
});

test('induk menunggu lebih diutamakan daripada induk gagal', function () {
    Queue::fake();
    $menunggu = buatBarisSync('Encounter', 'POST', ['sub_kunci' => 'arrived']);
    $gagal = buatBarisSync('Condition', 'POST', ['sub_kunci' => 'diag-1', 'status' => 'gagal']);
    $anak = buatBarisSync('Composition', 'POST', ['sub_kunci' => 'resume']);
    $anak->bergantungPada()->attach([$menunggu, $gagal]);

    $fake = new FakeSatuSehatClient;
    $pembuat = new PembuatPayloadUji;
    $job = new SatuSehatSyncJob($anak);

    $job->handle($fake, new PayloadBuilderResolver(['Composition' => $pembuat]));

    expect($anak->refresh()->status)->toBe('menunggu')
        ->and($fake->panggilan)->toBe([])
        ->and($pembuat->dipanggil)->toBe(0);

    Queue::assertPushed(TungguIndukJob::class, fn (TungguIndukJob $job) => $job->sinkronisasi->id === $anak->id);
});

test('anak dengan induk berhasil tetap dikirim', function () {
    $induk = buatBarisSync('Encounter', 'POST', ['sub_kunci' => 'arrived', 'status' => 'berhasil']);
    $anak = buatBarisSync('Condition', 'POST', ['sub_kunci' => 'diag-1']);
    $anak->bergantungPada()->attach($induk);

    $fake = new FakeSatuSehatClient;
    $fake->atur('post', 'Condition', new HasilKirim(true, 'cond-1', 201, ['resourceType' => 'Condition']));
    $job = new SatuSehatSyncJob($anak);

    $job->handle($fake, new PayloadBuilderResolver(['Condition' => new PembuatPayloadUji(['resourceType' => 'Condition'])]));

    expect($anak->refresh()->status)->toBe('berhasil')
        ->and($fake->panggilan)->toHaveCount(1);
});

test('induk gagal menandai anak gagal tanpa HTTP', function () {
    $induk = buatBarisSync('Encounter', 'POST', ['sub_kunci' => 'arrived', 'status' => 'gagal']);
    $anak = buatBarisSync('Condition', 'POST', ['sub_kunci' => 'diag-1']);
    $anak->bergantungPada()->attach($induk);

    $fake = new FakeSatuSehatClient;
    $pembuat = new PembuatPayloadUji;
    $job = new SatuSehatSyncJob($anak);

    $job->handle($fake, new PayloadBuilderResolver(['Condition' => $pembuat]));

    $anak->refresh();

    expect($anak->status)->toBe('gagal')
        ->and($anak->pesan_galat)->toContain('Induk gagal')
        ->and($anak->pesan_galat)->toContain('arrived')
        ->and($pembuat->dipanggil)->toBe(0)
        ->and($fake->panggilan)->toBe([]);
});

test('Composition tetap dikirim meski ada induk gagal', function () {
    $induk = buatBarisSync('Encounter', 'POST', ['sub_kunci' => 'arrived', 'status' => 'gagal']);
    $composition = buatBarisSync('Composition', 'POST', ['sub_kunci' => 'resume']);
    $composition->bergantungPada()->attach($induk);

    $fake = new FakeSatuSehatClient;
    $fake->atur('post', 'Composition', new HasilKirim(true, 'comp-1', 201, ['resourceType' => 'Composition']));
    $pembuat = new PembuatPayloadUji(['resourceType' => 'Composition']);
    $job = new SatuSehatSyncJob($composition);

    $job->handle($fake, new PayloadBuilderResolver(['Composition' => $pembuat]));

    $composition->refresh();

    expect($composition->status)->toBe('berhasil')
        ->and($composition->ihs_id)->toBe('comp-1')
        ->and($composition->pesan_galat)->toContain('Induk gagal')
        ->and($fake->panggilan)->toHaveCount(1);
});

test('galat permanen menandai baris gagal tanpa retry', function () {
    $baris = buatBarisSync('Encounter', 'POST', ['sub_kunci' => 'arrived']);
    $fake = new FakeSatuSehatClient;
    $fake->atur('post', 'Encounter', new HasilKirim(
        false,
        null,
        422,
        ['issue' => [['details' => ['text' => 'validasi gagal']]]],
        'validasi gagal',
        HasilKirim::PERMANEN,
    ));
    $job = new SatuSehatSyncJob($baris);

    $job->handle($fake, new PayloadBuilderResolver(['Encounter' => new PembuatPayloadUji]));

    $baris->refresh();

    expect($baris->status)->toBe('gagal')
        ->and($baris->pesan_galat)->toBe('validasi gagal')
        ->and($baris->jumlah_percobaan)->toBe(1)
        ->and($baris->respons)->toHaveKey('issue');
});

test('galat sementara melempar exception umum tanpa membocorkan detail API', function () {
    $baris = buatBarisSync('Encounter', 'POST', ['sub_kunci' => 'arrived']);
    $pesanApi = 'identifier 3273010101010001 tidak valid';
    $fake = new FakeSatuSehatClient;
    $fake->atur('post', 'Encounter', new HasilKirim(
        false,
        null,
        500,
        [],
        $pesanApi,
        HasilKirim::SEMENTARA,
    ));
    $job = new SatuSehatSyncJob($baris);

    try {
        $job->handle($fake, new PayloadBuilderResolver(['Encounter' => new PembuatPayloadUji]));
        $this->fail('Seharusnya melempar RuntimeException.');
    } catch (RuntimeException $e) {
        expect($e->getMessage())->toBe('Gagal sementara mengirim SATUSEHAT.')
            ->and($e->getMessage())->not->toContain('3273010101010001');
    }

    $baris->refresh();

    expect($baris->status)->toBe('menunggu')
        ->and($baris->pesan_galat)->toBe($pesanApi)
        ->and($baris->jumlah_percobaan)->toBe(1);

    $job->failed(new RuntimeException('Percobaan habis.'));

    expect($baris->refresh()->status)->toBe('gagal')
        ->and($baris->pesan_galat)->toBe($pesanApi);
});

test('prasyarat belum lengkap menandai gagal tanpa HTTP', function () {
    $baris = buatBarisSync('Encounter', 'POST', ['sub_kunci' => 'arrived']);
    $fake = new FakeSatuSehatClient;
    $pembuat = new PembuatPayloadUji(lempar: new PrasyaratBelumLengkapException('Pasien belum punya IHS Number.'));
    $job = new SatuSehatSyncJob($baris);

    $job->handle($fake, new PayloadBuilderResolver(['Encounter' => $pembuat]));

    $baris->refresh();

    expect($baris->status)->toBe('gagal')
        ->and($baris->pesan_galat)->toBe('Pasien belum punya IHS Number.')
        ->and($pembuat->dipanggil)->toBe(1)
        ->and($fake->panggilan)->toBe([]);
});

test('resource tanpa builder ditandai gagal tanpa HTTP', function () {
    $baris = buatBarisSync('Medication', 'POST');
    $fake = new FakeSatuSehatClient;
    $job = new SatuSehatSyncJob($baris);

    $job->handle($fake, new PayloadBuilderResolver);

    expect($baris->refresh()->status)->toBe('gagal')
        ->and($baris->pesan_galat)->toBe('Payload Medication belum didukung.')
        ->and($fake->panggilan)->toBe([]);
});

test('job berhasil yang di-retry tetap melepas anak', function () {
    Queue::fake();
    $baris = buatBarisSync('Encounter', 'POST', ['sub_kunci' => 'arrived', 'status' => 'berhasil']);
    $anak = buatBarisSync('Condition', 'POST', ['sub_kunci' => 'diag-1']);
    $anak->bergantungPada()->attach($baris);

    $fake = new FakeSatuSehatClient;
    $job = new SatuSehatSyncJob($baris);

    $job->handle($fake, new PayloadBuilderResolver);

    expect($fake->panggilan)->toBe([]);

    Queue::assertPushed(SatuSehatSyncJob::class, fn (SatuSehatSyncJob $job) => $job->sinkronisasi->id === $anak->id);
});

test('fan-out hanya mengirim anak yang masih menunggu', function () {
    Queue::fake();
    $baris = buatBarisSync('Encounter', 'POST', ['sub_kunci' => 'arrived']);
    $menunggu = buatBarisSync('Condition', 'POST', ['sub_kunci' => 'diag-1']);
    $selesai = buatBarisSync('Observation', 'POST', ['sub_kunci' => 'nadi', 'status' => 'berhasil']);
    $menunggu->bergantungPada()->attach($baris);
    $selesai->bergantungPada()->attach($baris);

    $fake = new FakeSatuSehatClient;
    $fake->atur('post', 'Encounter', new HasilKirim(true, 'enc-1', 201, ['resourceType' => 'Encounter']));
    $job = new SatuSehatSyncJob($baris);

    $job->handle($fake, new PayloadBuilderResolver(['Encounter' => new PembuatPayloadUji]));

    Queue::assertPushed(SatuSehatSyncJob::class, fn (SatuSehatSyncJob $job) => $job->sinkronisasi->id === $menunggu->id);
    Queue::assertNotPushed(SatuSehatSyncJob::class, fn (SatuSehatSyncJob $job) => $job->sinkronisasi->id === $selesai->id);
});

test('failed tanpa percobaan dan tanpa induk memakai pesan Indonesia', function () {
    $baris = buatBarisSync('Encounter', 'POST', ['sub_kunci' => 'arrived']);
    $job = new SatuSehatSyncJob($baris);

    $job->failed(new RuntimeException('MaxAttemptsExceededException'));

    expect($baris->refresh()->status)->toBe('gagal')
        ->and($baris->pesan_galat)->toBe('Job SATUSEHAT gagal saat mengirim.');
});

test('failed saat induk masih menunggu menjadwalkan ulang tanpa menandai gagal', function () {
    Queue::fake();
    $induk = buatBarisSync('Encounter', 'POST', ['sub_kunci' => 'arrived']);
    $anak = buatBarisSync('Condition', 'POST', ['sub_kunci' => 'diag-1']);
    $anak->bergantungPada()->attach($induk);

    $job = new SatuSehatSyncJob($anak);
    $job->failed(new RuntimeException('Percobaan habis.'));

    expect($anak->refresh()->status)->toBe('menunggu');

    Queue::assertPushed(TungguIndukJob::class, fn (TungguIndukJob $job) => $job->sinkronisasi->id === $anak->id);
});

test('failed tanpa percobaan mengirim menjadwalkan tunggu meski induk sudah berhasil', function () {
    Queue::fake();
    $induk = buatBarisSync('Encounter', 'POST', ['sub_kunci' => 'arrived', 'status' => 'berhasil']);
    $anak = buatBarisSync('Condition', 'POST', ['sub_kunci' => 'diag-1']);
    $anak->bergantungPada()->attach($induk);

    $job = new SatuSehatSyncJob($anak);
    $job->failed(new RuntimeException('Worker berhenti sebelum mengirim.'));

    expect($anak->refresh()->status)->toBe('menunggu');

    Queue::assertPushed(TungguIndukJob::class, fn (TungguIndukJob $job) => $job->sinkronisasi->id === $anak->id);
});

test('sukses arrived menyimpan ihs_encounter_id dan menyalin ke anak', function () {
    Queue::fake();
    $kunjungan = Kunjungan::factory()->create();
    $baris = buatBarisSync('Encounter', 'POST', [
        'referensi_id' => $kunjungan->id,
        'sub_kunci' => 'arrived',
    ]);
    $anak = buatBarisSync('Encounter', 'PUT', [
        'referensi_id' => $kunjungan->id,
        'sub_kunci' => 'in-progress',
    ]);
    $anak->bergantungPada()->attach($baris);

    $fake = new FakeSatuSehatClient;
    $fake->atur('post', 'Encounter', new HasilKirim(
        true,
        'enc-1',
        201,
        ['resourceType' => 'Encounter', 'id' => 'enc-1'],
    ));
    $job = new SatuSehatSyncJob($baris);

    $job->handle($fake, new PayloadBuilderResolver(['Encounter' => new PembuatPayloadUji]));

    expect($kunjungan->refresh()->ihs_encounter_id)->toBe('enc-1')
        ->and($anak->refresh()->ihs_id)->toBe('enc-1');
});

test('PUT Encounter memakai ihs_encounter_id domain bila baris belum punya', function () {
    $kunjungan = Kunjungan::factory()->create(['ihs_encounter_id' => 'enc-domain']);
    $baris = buatBarisSync('Encounter', 'PUT', [
        'referensi_id' => $kunjungan->id,
        'sub_kunci' => 'in-progress',
    ]);

    $fake = new FakeSatuSehatClient;
    $fake->atur('put', 'Encounter/enc-domain', new HasilKirim(true, 'enc-domain', 200, ['resourceType' => 'Encounter']));
    $job = new SatuSehatSyncJob($baris);

    $job->handle($fake, new PayloadBuilderResolver(['Encounter' => new PembuatPayloadUji]));

    expect($baris->refresh()->status)->toBe('berhasil')
        ->and($baris->ihs_id)->toBe('enc-domain')
        ->and($fake->panggilan[0]['path'])->toBe('Encounter/enc-domain');
});

test('job berhasil tetap menyinkronkan ihs_encounter_id saat di-retry', function () {
    Queue::fake();
    $kunjungan = Kunjungan::factory()->create();
    $baris = buatBarisSync('Encounter', 'POST', [
        'referensi_id' => $kunjungan->id,
        'sub_kunci' => 'arrived',
        'status' => 'berhasil',
        'ihs_id' => 'enc-1',
    ]);

    $job = new SatuSehatSyncJob($baris);
    $job->handle(new FakeSatuSehatClient, new PayloadBuilderResolver);

    expect($kunjungan->refresh()->ihs_encounter_id)->toBe('enc-1');
});

test('sukses Condition menyimpan ihs_condition_id', function () {
    $pemeriksaan = Pemeriksaan::factory()->create();
    $icd10 = Icd10::create(['kode' => 'K35.8', 'nama_diagnosis' => 'Acute appendicitis']);
    $diagnosis = Diagnosis::create([
        'pemeriksaan_id' => $pemeriksaan->id,
        'icd10_id' => $icd10->id,
        'jenis' => 'primer',
    ]);
    $baris = buatBarisSync('Condition', 'POST', [
        'referensi_tabel' => 'erm_diagnosis',
        'referensi_id' => $diagnosis->id,
        'sub_kunci' => 'diag-'.$diagnosis->id,
    ]);

    $fake = new FakeSatuSehatClient;
    $fake->atur('post', 'Condition', new HasilKirim(true, 'cond-1', 201, ['resourceType' => 'Condition']));
    $job = new SatuSehatSyncJob($baris);

    $job->handle($fake, new PayloadBuilderResolver(['Condition' => new PembuatPayloadUji(['resourceType' => 'Condition'])]));

    expect($diagnosis->refresh()->ihs_condition_id)->toBe('cond-1');
});

test('job Condition berhasil yang di-retry tetap menyimpan ihs_condition_id', function () {
    $pemeriksaan = Pemeriksaan::factory()->create();
    $icd10 = Icd10::create(['kode' => 'K35.8', 'nama_diagnosis' => 'Acute appendicitis']);
    $diagnosis = Diagnosis::create([
        'pemeriksaan_id' => $pemeriksaan->id,
        'icd10_id' => $icd10->id,
        'jenis' => 'primer',
    ]);
    $baris = buatBarisSync('Condition', 'POST', [
        'referensi_tabel' => 'erm_diagnosis',
        'referensi_id' => $diagnosis->id,
        'sub_kunci' => 'diag-'.$diagnosis->id,
        'status' => 'berhasil',
        'ihs_id' => 'cond-1',
    ]);

    $job = new SatuSehatSyncJob($baris);
    $job->handle(new FakeSatuSehatClient, new PayloadBuilderResolver);

    expect($diagnosis->refresh()->ihs_condition_id)->toBe('cond-1');
});

test('sukses tanpa ihs_id pada Encounter ditandai gagal', function () {
    $baris = buatBarisSync('Encounter', 'POST', ['sub_kunci' => 'arrived']);
    $fake = new FakeSatuSehatClient;
    $fake->atur('post', 'Encounter', new HasilKirim(
        true,
        null,
        201,
        ['resourceType' => 'Encounter'],
    ));
    $job = new SatuSehatSyncJob($baris);

    $job->handle($fake, new PayloadBuilderResolver(['Encounter' => new PembuatPayloadUji]));

    expect($baris->refresh()->status)->toBe('gagal')
        ->and($baris->pesan_galat)->toBe('Respons SATUSEHAT tidak memuat IHS ID.');
});

test('job memakai queue, retry, backoff, dan unique per baris', function () {
    $baris = buatBarisSync('Encounter', 'POST', ['sub_kunci' => 'arrived']);
    $job = new SatuSehatSyncJob($baris);

    expect($job)->toBeInstanceOf(ShouldBeUnique::class)
        ->and($job->tries)->toBe(4)
        ->and($job->uniqueFor)->toBe(3600)
        ->and($job->backoff)->toBe([60, 300, 900])
        ->and($job->queue)->toBe('satusehat')
        ->and($job->uniqueId())->toBe((string) $baris->id);
});
