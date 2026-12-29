<?php

use App\Models\Master\Dokter;
use App\Models\Master\Pasien;
use App\Models\Master\PemeriksaanLab;
use App\Models\Master\Poli;
use App\Models\Master\Radiologi as MasterRadiologi;
use App\Services\Erm\PemeriksaanService;
use App\Services\Registrasi\AntreanService;
use App\Services\Registrasi\KunjunganService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
});

function setupErmUntukRujukanRadiologiUi(): array
{
    $poli = Poli::factory()->create(['kode' => 'INT', 'nama' => 'Poli Penyakit Dalam', 'aktif' => true]);
    Poli::factory()->create(['kode' => 'RAD', 'nama' => 'Radiologi', 'aktif' => true]);
    $pasien = Pasien::factory()->create();
    $dokter = Dokter::factory()->create(['poli_id' => $poli->id, 'nama' => 'Dr. Uji']);
    $user = penggunaDenganIzin(['dasbor', 'erm.pemeriksaan', 'erm.rujukan_lab', 'erm.rujukan_radiologi'], ['dokter_id' => $dokter->id]);
    $kunjungan = app(KunjunganService::class)->buatKunjunganPoli($pasien, $poli, $dokter, $user);
    $antrean = app(AntreanService::class)->ambilNomor($poli, $kunjungan);
    app(KunjunganService::class)->simpanTtv($kunjungan, [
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
    ], $user);
    $kunjungan->refresh();
    $antrean->refresh();
    app(AntreanService::class)->panggil($antrean);
    $antrean->refresh();
    $pemeriksaan = app(PemeriksaanService::class)->mulai($antrean, $dokter, $user);

    MasterRadiologi::create(['kode' => 'RAD01', 'nama' => 'Thorax PA Baru', 'bidang' => 'XRAY', 'harga_umum' => 85000, 'aktif' => true]);
    PemeriksaanLab::create(['kode' => 'RAD9', 'nama' => 'Rontgen Lama Kategori', 'kategori' => 'radiologi', 'tarif' => 100000, 'aktif' => true]);

    return [$pemeriksaan, $user, $dokter];
}

test('modal radiologi ERM memuat master radiologi bukan kategori lab', function () {
    [$pemeriksaan, $user] = setupErmUntukRujukanRadiologiUi();

    $response = $this->actingAs($user)->get(route('pemeriksaan.edit', $pemeriksaan));

    $response->assertOk()
        ->assertSee('id="modal-rujukan-radiologi"', false)
        ->assertSee('Thorax PA Baru')
        ->assertDontSee('Rontgen Lama Kategori');
});

test('store rujukan radiologi via AJAX membalas 201 dan pratinjau memuat itemnya', function () {
    [$pemeriksaan, $user] = setupErmUntukRujukanRadiologiUi();
    $rad = MasterRadiologi::where('kode', 'RAD01')->firstOrFail();

    $this->actingAs($user)
        ->postJson(route('rujukan-radiologi.store'), [
            'pemeriksaan_id' => $pemeriksaan->id,
            'radiologi_ids' => [$rad->id],
            'catatan' => 'Nyeri dada',
            'asal' => 'erm',
        ])
        ->assertCreated();

    $this->actingAs($user)
        ->getJson(route('rujukan-radiologi.pratinjau', $pemeriksaan))
        ->assertOk()
        ->assertJsonPath('data.0.items.0.kode', 'RAD01')
        ->assertJsonPath('data.0.items.0.nama', 'Thorax PA Baru');
});
