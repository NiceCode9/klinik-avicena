<?php

use App\Events\PemeriksaanSelesai;
use App\Jobs\SatuSehat\SatuSehatSyncJob;
use App\Models\Erm\Diagnosis;
use App\Models\Erm\Pemeriksaan;
use App\Models\Master\Icd10;
use App\Models\Master\Pasien;
use App\Models\Registrasi\Kunjungan;
use App\Models\SatuSehat\Sinkronisasi;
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
function siapkanKunjunganCondition(): array
{
    $pasien = Pasien::factory()->create(['nik' => '3273010101010001']);
    $kunjungan = Kunjungan::factory()->create(['pasien_id' => $pasien->id]);
    $pemeriksaan = Pemeriksaan::factory()->create(['kunjungan_id' => $kunjungan->id]);

    return compact('kunjungan', 'pemeriksaan');
}

function tambahDiagnosis(Pemeriksaan $pemeriksaan, string $kode, string $nama, string $jenis): Diagnosis
{
    $icd10 = Icd10::firstOrCreate(['kode' => $kode], ['nama_diagnosis' => $nama]);

    return Diagnosis::create([
        'pemeriksaan_id' => $pemeriksaan->id,
        'icd10_id' => $icd10->id,
        'jenis' => $jenis,
    ]);
}

function barisEncounterCondition(string $subKunci): ?Sinkronisasi
{
    return Sinkronisasi::where('jenis_resource', 'Encounter')
        ->where('referensi_tabel', 'reg_kunjungan')
        ->where('sub_kunci', $subKunci)
        ->first();
}

test('event selesai membuat Condition untuk setiap diagnosis dengan induk Encounter', function () {
    $data = siapkanKunjunganCondition();
    $primer = tambahDiagnosis($data['pemeriksaan'], 'K35.8', 'Acute appendicitis', 'primer');
    $sekunder = tambahDiagnosis($data['pemeriksaan'], 'E11.9', 'Diabetes mellitus', 'sekunder');

    PemeriksaanSelesai::dispatch($data['pemeriksaan']);

    $arrived = barisEncounterCondition('arrived');
    $kondisi = Sinkronisasi::where('jenis_resource', 'Condition')->orderBy('id')->get();

    expect($arrived)->not->toBeNull()
        ->and($kondisi)->toHaveCount(2)
        ->and($kondisi->pluck('sub_kunci')->unique()->count())->toBe(2)
        ->and($kondisi->pluck('referensi_id')->sort()->values()->all())
        ->toBe(collect([$primer->id, $sekunder->id])->sort()->values()->all());

    foreach ($kondisi as $baris) {
        expect($baris->referensi_tabel)->toBe('erm_diagnosis')
            ->and($baris->bergantungPada()->get()->pluck('id')->all())->toBe([$arrived->id]);

        Queue::assertPushed(SatuSehatSyncJob::class, fn (SatuSehatSyncJob $job) => $job->sinkronisasi->id === $baris->id);
    }

    $finished = barisEncounterCondition('finished');

    expect($finished)->not->toBeNull()
        ->and($finished->bergantungPada()->get()->pluck('id')->all())
        ->toContain($kondisi[0]->id, $kondisi[1]->id);
});

test('diagnosis tanpa Condition tidak dibuatkan baris Condition', function () {
    $data = siapkanKunjunganCondition();

    PemeriksaanSelesai::dispatch($data['pemeriksaan']);

    expect(Sinkronisasi::where('jenis_resource', 'Condition')->count())->toBe(0);
});
