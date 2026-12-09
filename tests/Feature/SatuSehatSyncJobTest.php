<?php

use App\Jobs\SatuSehat\SatuSehatSyncJob;
use App\Models\SatuSehat\Sinkronisasi;
use App\Services\SatuSehat\FakeSatuSehatClient;
use App\Services\SatuSehat\HasilKirim;
use App\Services\SatuSehat\PayloadBuilder;
use App\Services\SatuSehat\PayloadBuilderResolver;
use App\Services\SatuSehat\PrasyaratBelumLengkapException;
use Illuminate\Contracts\Queue\Job;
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

test('PUT tanpa ihs_id gagal permanen tanpa HTTP', function () {
    $baris = buatBarisSync('Encounter', 'PUT', ['sub_kunci' => 'finished']);
    $fake = new FakeSatuSehatClient;
    $pembuat = new PembuatPayloadUji(['resourceType' => 'Encounter']);
    $job = new SatuSehatSyncJob($baris);

    $job->handle($fake, new PayloadBuilderResolver(['Encounter' => $pembuat]));

    expect($baris->refresh()->status)->toBe('gagal')
        ->and($baris->pesan_galat)->toContain('IHS ID')
        ->and($fake->panggilan)->toBe([]);
});

test('induk yang masih menunggu me-release job tanpa menambah percobaan', function () {
    $induk = buatBarisSync('Encounter', 'POST', ['sub_kunci' => 'arrived']);
    $anak = buatBarisSync('Condition', 'POST', ['sub_kunci' => 'diag-1']);
    $anak->bergantungPada()->attach($induk);

    $fake = new FakeSatuSehatClient;
    $pembuat = new PembuatPayloadUji;
    $job = new SatuSehatSyncJob($anak);
    $pekerjaan = Mockery::mock(Job::class);
    $pekerjaan->shouldReceive('release')->once()->with(60);
    $job->job = $pekerjaan;

    $job->handle($fake, new PayloadBuilderResolver(['Condition' => $pembuat]));

    $anak->refresh();

    expect($pembuat->dipanggil)->toBe(0)
        ->and($anak->status)->toBe('menunggu')
        ->and($anak->jumlah_percobaan)->toBe(0)
        ->and($fake->panggilan)->toBe([]);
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

test('galat sementara melempar exception lalu failed menandai gagal', function () {
    $baris = buatBarisSync('Encounter', 'POST', ['sub_kunci' => 'arrived']);
    $fake = new FakeSatuSehatClient;
    $fake->atur('post', 'Encounter', new HasilKirim(
        false,
        null,
        500,
        [],
        'Gateway Timeout',
        HasilKirim::SEMENTARA,
    ));
    $job = new SatuSehatSyncJob($baris);

    expect(fn () => $job->handle($fake, new PayloadBuilderResolver(['Encounter' => new PembuatPayloadUji])))
        ->toThrow(RuntimeException::class, 'Gateway Timeout');

    $baris->refresh();

    expect($baris->status)->toBe('menunggu')
        ->and($baris->pesan_galat)->toBe('Gateway Timeout')
        ->and($baris->jumlah_percobaan)->toBe(1);

    $job->failed(new RuntimeException('Percobaan habis.'));

    expect($baris->refresh()->status)->toBe('gagal')
        ->and($baris->pesan_galat)->toBe('Gateway Timeout');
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

test('failed saat induk masih menunggu menjadwalkan ulang tanpa menandai gagal', function () {
    Queue::fake();
    $induk = buatBarisSync('Encounter', 'POST', ['sub_kunci' => 'arrived']);
    $anak = buatBarisSync('Condition', 'POST', ['sub_kunci' => 'diag-1']);
    $anak->bergantungPada()->attach($induk);

    $job = new SatuSehatSyncJob($anak);
    $job->failed(new RuntimeException('Percobaan habis.'));

    expect($anak->refresh()->status)->toBe('menunggu');

    Queue::assertPushed(SatuSehatSyncJob::class, fn (SatuSehatSyncJob $job) => $job->sinkronisasi->id === $anak->id);
});

test('job memakai queue, retry, backoff, dan unique per baris', function () {
    $baris = buatBarisSync('Encounter', 'POST', ['sub_kunci' => 'arrived']);
    $job = new SatuSehatSyncJob($baris);

    expect($job)->toBeInstanceOf(ShouldBeUnique::class)
        ->and($job->tries)->toBe(4)
        ->and($job->backoff)->toBe([60, 300, 900])
        ->and($job->queue)->toBe('satusehat')
        ->and($job->uniqueId())->toBe((string) $baris->id);
});
