<?php

use App\Models\Master\Dokter;
use App\Models\Master\Pasien;
use App\Models\Master\PemeriksaanLab;
use App\Models\Master\Poli;
use App\Models\Master\Radiologi as MasterRadiologi;
use App\Models\Registrasi\Kunjungan;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    buatMenu('dasbor', 'dashboard', 'Dasbor');
    buatMenu('pendaftaran.penunjang_mandiri', 'penunjang-mandiri.index', 'Pendaftaran Penunjang Mandiri');
});

function siapkanPenunjangMandiriFlow(): array
{
    $poliLab = Poli::factory()->create(['kode' => 'LAB', 'nama' => 'Poli Lab', 'aktif' => true]);
    $poliRad = Poli::factory()->create(['kode' => 'RAD', 'nama' => 'Radiologi', 'aktif' => true]);
    $dokterLab = Dokter::factory()->create(['poli_id' => $poliLab->id, 'nama' => 'dr. Lab', 'aktif' => true]);
    $dokterRad = Dokter::factory()->create(['poli_id' => $poliRad->id, 'nama' => 'dr. Radiologi', 'aktif' => true]);
    $lab = PemeriksaanLab::create(['kode' => 'LAB01', 'nama' => 'Gula Darah Gabungan', 'tarif' => 15000, 'aktif' => true]);
    $rad = MasterRadiologi::create(['kode' => 'RAD01', 'nama' => 'Thorax PA Gabungan', 'harga_umum' => 85000, 'aktif' => true]);

    return [$dokterLab, $dokterRad, $lab, $rad];
}

test('pencarian NIK menampilkan kedua kelompok pemeriksaan dan dokter', function () {
    siapkanPenunjangMandiriFlow();
    $pasien = Pasien::factory()->create(['nik' => '3201234567890001', 'nama_lengkap' => 'Siti Aminah']);
    $user = penggunaDenganIzin(['dasbor', 'pendaftaran.penunjang_mandiri']);

    $this->actingAs($user)
        ->get(route('penunjang-mandiri.create', ['nik' => '3201234567890001']))
        ->assertOk()
        ->assertSee('Pasien ditemukan')
        ->assertSee('Siti Aminah')
        ->assertSee('Gula Darah Gabungan')
        ->assertSee('Thorax PA Gabungan')
        ->assertSee('name="dokter_lab_id"', false)
        ->assertSee('name="dokter_radiologi_id"', false)
        ->assertDontSee('name="nama_lengkap"', false);
});

test('card lab dan radiologi berbentuk accordion collapse mulai tertutup', function () {
    siapkanPenunjangMandiriFlow();
    $pasien = Pasien::factory()->create(['nik' => '3201234567890001', 'nama_lengkap' => 'Siti Aminah']);
    $user = penggunaDenganIzin(['dasbor', 'pendaftaran.penunjang_mandiri']);

    $this->actingAs($user)
        ->get(route('penunjang-mandiri.create', ['nik' => '3201234567890001']))
        ->assertOk()
        ->assertSee('id="accordion-penunjang"', false)
        ->assertSee('id="collapse-lab"', false)
        ->assertSee('id="collapse-radiologi"', false)
        ->assertSee('data-bs-parent="#accordion-penunjang"', false)
        ->assertSee('data-bs-toggle="collapse"', false);
});

test('store gabungan membuat satu kunjungan dengan dua permintaan lalu tampil di indeks', function () {
    [$dokterLab, $dokterRad, $lab, $rad] = siapkanPenunjangMandiriFlow();
    $pasien = Pasien::factory()->create(['nik' => '3201234567890001']);
    $user = penggunaDenganIzin(['dasbor', 'pendaftaran.penunjang_mandiri']);

    $this->actingAs($user)
        ->post(route('penunjang-mandiri.store'), [
            'pasien_id' => $pasien->id,
            'dokter_lab_id' => $dokterLab->id,
            'dokter_radiologi_id' => $dokterRad->id,
            'pemeriksaan_lab_ids' => [$lab->id],
            'radiologi_ids' => [$rad->id],
        ])
        ->assertRedirect(route('penunjang-mandiri.index'));

    $kunjungan = Kunjungan::where('jenis_kunjungan', 'penunjang_mandiri')->firstOrFail();

    $this->actingAs($user)
        ->get(route('penunjang-mandiri.index'))
        ->assertOk()
        ->assertSee($kunjungan->no_kunjungan)
        ->assertSee($kunjungan->permintaan()->firstOrFail()->no_permintaan)
        ->assertSee($kunjungan->permintaanRadiologi()->firstOrFail()->no_permintaan);
});

test('halaman create penunjang tetap tampil bila poli LAB/RAD belum ada', function () {
    $user = penggunaDenganIzin(['dasbor', 'pendaftaran.penunjang_mandiri']);

    $this->actingAs($user)
        ->get(route('penunjang-mandiri.create'))
        ->assertOk();
});

test('endpoint dokter lab dan radiologi tetap menjawab bila poli belum ada', function () {
    buatMenu('pendaftaran.lab_mandiri', 'lab-mandiri.index', 'Pendaftaran Lab Mandiri');
    buatMenu('pendaftaran.radiologi_mandiri', 'radiologi-mandiri.index', 'Pendaftaran Radiologi Mandiri');
    $user = penggunaDenganIzin(['dasbor', 'pendaftaran.lab_mandiri', 'pendaftaran.radiologi_mandiri']);

    $this->actingAs($user)->get(route('lab-mandiri.dokter'))->assertOk();
    $this->actingAs($user)->get(route('radiologi-mandiri.dokter'))->assertOk();
});

test('store tanpa pemeriksaan apa pun ditolak validasi', function () {
    [$dokterLab, $dokterRad] = siapkanPenunjangMandiriFlow();
    $pasien = Pasien::factory()->create();
    $user = penggunaDenganIzin(['dasbor', 'pendaftaran.penunjang_mandiri']);

    $this->actingAs($user)
        ->post(route('penunjang-mandiri.store'), [
            'pasien_id' => $pasien->id,
            'dokter_lab_id' => $dokterLab->id,
            'dokter_radiologi_id' => $dokterRad->id,
        ])
        ->assertSessionHasErrors();
});
