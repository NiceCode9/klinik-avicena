<?php

use App\Events\LabDiminta;
use App\Events\SpesimenDiambil;
use App\Jobs\SatuSehat\SatuSehatSyncJob;
use App\Models\Lab\Permintaan;
use App\Models\Lab\PermintaanDetail;
use App\Models\Lab\Spesimen;
use App\Models\Master\Dokter;
use App\Models\Master\Pasien;
use App\Models\Master\PemeriksaanLab;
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
 * @return array{permintaan: Permintaan, detail: array<int, PermintaanDetail>, kunjungan: Kunjungan}
 */
function siapkanLabListener(): array
{
    $pasien = Pasien::factory()->create(['nik' => '3273010101010001']);
    $dokter = Dokter::factory()->create(['nik' => null, 'tarif_konsultasi' => 0]);
    $kunjungan = Kunjungan::factory()->create(['pasien_id' => $pasien->id]);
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
    $details = [];

    foreach (['LAB-1', 'LAB-2'] as $i => $kode) {
        $lab = PemeriksaanLab::create([
            'kode' => $kode,
            'nama' => 'Pemeriksaan '.$kode,
            'kode_loinc' => $i === 0 ? '57743-7' : '11477-7',
            'nama_loinc' => 'LOINC '.$kode,
            'tarif' => 0,
        ]);
        $details[] = PermintaanDetail::create([
            'permintaan_id' => $permintaan->id,
            'pemeriksaan_lab_id' => $lab->id,
            'tarif' => 0,
        ]);
    }

    return compact('permintaan', 'details', 'kunjungan');
}

function barisEncounterLab(string $subKunci): ?Sinkronisasi
{
    return Sinkronisasi::where('jenis_resource', 'Encounter')
        ->where('referensi_tabel', 'reg_kunjungan')
        ->where('sub_kunci', $subKunci)
        ->first();
}

test('LabDiminta membuat satu ServiceRequest per detail dengan induk Encounter', function () {
    $data = siapkanLabListener();

    LabDiminta::dispatch($data['permintaan']);

    $arrived = barisEncounterLab('arrived');
    $serviceRequests = Sinkronisasi::where('jenis_resource', 'ServiceRequest')->orderBy('id')->get();

    expect($arrived)->not->toBeNull()
        ->and($serviceRequests)->toHaveCount(2)
        ->and($serviceRequests->pluck('sub_kunci')->unique()->count())->toBe(2);

    foreach ($serviceRequests as $baris) {
        expect($baris->referensi_tabel)->toBe('lab_permintaan_detail')
            ->and($baris->bergantungPada()->get()->pluck('id')->all())->toBe([$arrived->id]);

        Queue::assertPushed(SatuSehatSyncJob::class, fn (SatuSehatSyncJob $job) => $job->sinkronisasi->id === $baris->id);
    }
});

test('SpesimenDiambil membuat Specimen dengan induk Encounter dan ServiceRequest', function () {
    $data = siapkanLabListener();
    LabDiminta::dispatch($data['permintaan']);

    $spesimen = Spesimen::create([
        'permintaan_id' => $data['permintaan']->id,
        'kode_spesimen' => '119297000',
        'nama_spesimen' => 'Blood specimen',
        'status' => 'diambil',
        'waktu_pengambilan' => now(),
        'diambil_oleh' => null,
    ]);
    $data['details'][0]->update(['spesimen_id' => $spesimen->id]);

    SpesimenDiambil::dispatch($spesimen);

    $arrived = barisEncounterLab('arrived');
    $serviceRequest = Sinkronisasi::where('jenis_resource', 'ServiceRequest')
        ->where('referensi_id', $data['details'][0]->id)
        ->first();
    $baris = Sinkronisasi::where('jenis_resource', 'Specimen')->first();

    expect($baris)->not->toBeNull()
        ->and($baris->referensi_tabel)->toBe('lab_spesimen')
        ->and($baris->bergantungPada()->get()->pluck('id')->sort()->values()->all())
        ->toBe(collect([$arrived->id, $serviceRequest->id])->sort()->values()->all());

    Queue::assertPushed(SatuSehatSyncJob::class, fn (SatuSehatSyncJob $job) => $job->sinkronisasi->id === $baris->id);
});
