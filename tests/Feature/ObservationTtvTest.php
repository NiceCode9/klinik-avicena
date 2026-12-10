<?php

use App\Events\TtvDisimpan;
use App\Jobs\SatuSehat\SatuSehatSyncJob;
use App\Models\Master\Pasien;
use App\Models\Registrasi\Kunjungan;
use App\Models\Registrasi\Ttv;
use App\Models\SatuSehat\Sinkronisasi;
use App\Services\SatuSehat\Payload\ObservationTtvPayloadBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    Queue::fake();
    config(['satusehat.organization_id' => 'org-1']);
});

/**
 * @return array{ttv: Ttv, kunjungan: Kunjungan}
 */
function siapkanTtv(array $ganti = []): array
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
    $ttv = Ttv::create(array_merge([
        'kunjungan_id' => $kunjungan->id,
        'tekanan_darah_sistolik' => 120,
        'tekanan_darah_diastolik' => 80,
        'nadi' => 80,
        'frekuensi_napas' => 18,
        'suhu' => 36.5,
        'berat_badan' => 60.5,
        'tinggi_badan' => 170,
        'saturasi_oksigen' => 98,
        'gula_darah' => 110,
        'skala_nyeri' => 3,
        'perawat_id' => null,
    ], $ganti));

    return compact('ttv', 'kunjungan');
}

function barisTtv(Ttv $ttv, string $subKunci): Sinkronisasi
{
    return Sinkronisasi::create([
        'jenis_resource' => 'Observation',
        'aksi' => 'POST',
        'referensi_tabel' => 'reg_ttv',
        'referensi_id' => $ttv->id,
        'sub_kunci' => $subKunci,
    ]);
}

test('builder TTV memetakan sembilan ukuran dengan LOINC dan UCUM', function () {
    $data = siapkanTtv();
    $builder = app(ObservationTtvPayloadBuilder::class);

    foreach (config('satusehat.ttv') as $subKunci => $konfigurasi) {
        $payload = $builder->bangun(barisTtv($data['ttv'], $subKunci));

        expect($payload['code']['coding'][0]['code'])->toBe($konfigurasi['code'])
            ->and($payload['category'][0]['coding'][0]['code'])->toBe('vital-signs')
            ->and($payload['subject']['reference'])->toBe('Patient/P123')
            ->and($payload['encounter']['reference'])->toBe('Encounter/enc-1');

        if ($subKunci === 'tekanan_darah') {
            expect($payload['component'])->toHaveCount(2)
                ->and($payload['component'][0]['code']['coding'][0]['code'])->toBe('8480-6')
                ->and($payload['component'][1]['code']['coding'][0]['code'])->toBe('8462-4');
        } else {
            expect($payload['valueQuantity']['code'])->toBe($konfigurasi['ucum']);
        }
    }
});

test('listener TTV membuat baris hanya untuk nilai yang terisi', function () {
    $data = siapkanTtv([
        'saturasi_oksigen' => null,
        'gula_darah' => null,
        'skala_nyeri' => null,
    ]);

    TtvDisimpan::dispatch($data['ttv']);

    $arrived = Sinkronisasi::where('jenis_resource', 'Encounter')->where('sub_kunci', 'arrived')->first();
    $observations = Sinkronisasi::where('jenis_resource', 'Observation')->orderBy('id')->get();

    expect($arrived)->not->toBeNull()
        ->and($observations)->toHaveCount(6)
        ->and($observations->pluck('sub_kunci')->all())->toBe([
            'tekanan_darah',
            'nadi',
            'frekuensi_napas',
            'suhu',
            'berat_badan',
            'tinggi_badan',
        ]);

    foreach ($observations as $baris) {
        expect($baris->bergantungPada()->get()->pluck('id')->all())->toBe([$arrived->id]);
        Queue::assertPushed(SatuSehatSyncJob::class, fn (SatuSehatSyncJob $job) => $job->sinkronisasi->id === $baris->id);
    }
});

test('listener TTV membuat sembilan baris bila semua nilai terisi', function () {
    $data = siapkanTtv();

    TtvDisimpan::dispatch($data['ttv']);

    expect(Sinkronisasi::where('jenis_resource', 'Observation')->count())->toBe(9);
});
