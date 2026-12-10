<?php

use App\Events\LabDikunci;
use App\Jobs\SatuSehat\SatuSehatSyncJob;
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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    Queue::fake();
    config(['satusehat.organization_id' => 'org-1']);
});

function siapkanObservationListener(): array
{
    $pasien = Pasien::factory()->create(['nik' => '3273010101010001']);
    $dokter = Dokter::factory()->create(['nik' => null, 'tarif_konsultasi' => 0]);
    $kunjungan = Kunjungan::factory()->create(['pasien_id' => $pasien->id]);
    $lab = PemeriksaanLab::create(['kode' => 'LAB-1', 'nama' => 'Hematologi', 'tarif' => 0]);
    $parameters = collect(['Hemoglobin', 'Leukosit'])->map(function (string $nama, int $i) use ($lab) {
        $parameter = ParameterLab::create([
            'nama_parameter' => $nama,
            'kode_loinc' => $i === 0 ? '718-7' : '6690-2',
            'nama_loinc' => $nama,
            'satuan' => 'g/dL',
            'satuan_ucum' => 'g/dL',
            'jenis_nilai' => 'numerik',
        ]);
        $lab->parameterLab()->attach($parameter->id, ['urutan' => $i]);

        return $parameter;
    });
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
        'pemeriksaan_lab_id' => $lab->id,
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

    foreach ($parameters as $i => $parameter) {
        Hasil::create([
            'permintaan_detail_id' => $detail->id,
            'parameter_lab_id' => $parameter->id,
            'nilai' => $i === 0 ? '14' : '8000',
            'satuan' => 'g/dL',
            'nilai_rujukan' => '12 - 16',
            'penanda' => 'normal',
            'diinput_oleh' => null,
        ]);
    }

    return compact('permintaan', 'detail', 'kunjungan', 'spesimen');
}

test('LabDikunci membuat satu Observation per hasil dengan induk ServiceRequest dan Specimen', function () {
    $data = siapkanObservationListener();

    LabDikunci::dispatch($data['permintaan']);

    $arrived = Sinkronisasi::where('jenis_resource', 'Encounter')->where('sub_kunci', 'arrived')->first();
    $serviceRequest = Sinkronisasi::where('jenis_resource', 'ServiceRequest')->where('referensi_id', $data['detail']->id)->first();
    $specimen = Sinkronisasi::where('jenis_resource', 'Specimen')->where('referensi_id', $data['spesimen']->id)->first();
    $observations = Sinkronisasi::where('jenis_resource', 'Observation')->orderBy('id')->get();

    expect($arrived)->not->toBeNull()
        ->and($serviceRequest)->not->toBeNull()
        ->and($specimen)->not->toBeNull()
        ->and($observations)->toHaveCount(2);

    foreach ($observations as $baris) {
        expect($baris->referensi_tabel)->toBe('lab_hasil')
            ->and($baris->sub_kunci)->toBe((string) $baris->referensi_id)
            ->and($baris->bergantungPada()->get()->pluck('id')->sort()->values()->all())
            ->toBe(collect([$serviceRequest->id, $specimen->id])->sort()->values()->all());

        Queue::assertPushed(SatuSehatSyncJob::class, fn (SatuSehatSyncJob $job) => $job->sinkronisasi->id === $baris->id);
    }
});
