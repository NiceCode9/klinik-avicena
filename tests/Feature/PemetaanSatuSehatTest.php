<?php

use App\Models\Master\Dokter;
use App\Models\Master\Lokasi;
use App\Models\Master\Nakes;
use App\Models\Master\ParameterLab;
use App\Models\Master\Pasien;
use App\Models\Master\PemeriksaanLab;
use App\Models\Master\Poli;
use App\Services\SatuSehat\PemetaanService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    buatMenu('dasbor', 'dashboard', 'Dasbor');
    buatMenu('satusehat.pemetaan', 'satusehat-pemetaan.index', 'Pemetaan Terminologi');
});

/**
 * @return array<string, Model>
 */
function buatMasterBelumLengkap(): array
{
    $pasien = Pasien::factory()->create();
    $lab = PemeriksaanLab::create(['kode' => 'LAB-1', 'nama' => 'Darah Lengkap', 'tarif' => 0]);
    $parameter = ParameterLab::create(['nama_parameter' => 'Hemoglobin']);
    $lab->parameterLab()->attach($parameter->id, ['urutan' => 1]);
    $poli = Poli::create(['kode' => 'INT', 'nama' => 'Poli Umum']);
    $dokter = Dokter::create(['nama' => 'dr. Budi', 'tarif_konsultasi' => 0]);
    $nakes = Nakes::create(['nama' => 'Ns. Rina', 'jenis' => 'perawat']);
    $lokasi = Lokasi::create(['kode' => 'APT', 'nama' => 'Apotek']);

    return compact('pasien', 'lab', 'parameter', 'poli', 'dokter', 'nakes', 'lokasi');
}

test('setiap kategori mendeteksi item yang belum lengkap', function () {
    buatMasterBelumLengkap();

    $hasil = app(PemetaanService::class)->belumTerpetakan();

    foreach (['pasien', 'pemeriksaan_lab', 'parameter_lab', 'poli', 'dokter', 'nakes', 'lokasi'] as $kategori) {
        expect($hasil['kategori'][$kategori]['jumlah'])->toBe(1);
    }
});

test('item yang sudah lengkap tidak muncul', function () {
    Pasien::factory()->create(['ihs_number' => 'P123']);

    $lab = PemeriksaanLab::create([
        'kode' => 'LAB-1',
        'nama' => 'Darah Lengkap',
        'tarif' => 0,
        'kode_loinc' => '58410-2',
        'kode_spesimen' => '119297000',
    ]);

    $parameter = ParameterLab::create([
        'nama_parameter' => 'Hemoglobin',
        'kode_loinc' => '718-7',
        'satuan_ucum' => 'g/dL',
    ]);
    $lab->parameterLab()->attach($parameter->id, ['urutan' => 1]);

    Poli::create([
        'kode' => 'INT',
        'nama' => 'Poli Umum',
        'kode_tipe_pelayanan' => '124',
        'ihs_location_id' => 'loc-1',
    ]);

    Dokter::create([
        'nama' => 'dr. Budi',
        'tarif_konsultasi' => 0,
        'ihs_practitioner_id' => 'prac-1',
    ]);

    Nakes::create([
        'nama' => 'Ns. Rina',
        'jenis' => 'perawat',
        'ihs_practitioner_id' => 'prac-2',
    ]);

    Lokasi::create([
        'kode' => 'APT',
        'nama' => 'Apotek',
        'ihs_location_id' => 'loc-2',
    ]);

    $hasil = app(PemetaanService::class)->belumTerpetakan();

    foreach ($hasil['kategori'] as $kategori) {
        expect($kategori['jumlah'])->toBe(0);
    }
});

test('item yang baru sebagian lengkap tetap muncul dengan kekurangan yang tepat', function () {
    PemeriksaanLab::create([
        'kode' => 'LAB-1',
        'nama' => 'Darah Lengkap',
        'tarif' => 0,
        'kode_loinc' => '58410-2',
    ]);

    $hasil = app(PemetaanService::class)->belumTerpetakan('pemeriksaan_lab');
    $baris = $hasil['kategori']['pemeriksaan_lab']['daftar']->first();

    expect($hasil['kategori']['pemeriksaan_lab']['jumlah'])->toBe(1)
        ->and($baris['kurang'])->toBe(['Kode Spesimen']);
});

test('service dapat memeriksa kekurangan satu item', function () {
    $data = buatMasterBelumLengkap();
    $service = app(PemetaanService::class);

    expect($service->kekurangan('pasien', $data['pasien']))->toBe(['IHS Number'])
        ->and($service->kekurangan('lokasi', $data['lokasi']))->toBe(['IHS Location'])
        ->and($service->kekurangan('tidak-ada', $data['pasien']))->toBe([]);
});

test('parameter kualitatif tidak diwajibkan UCUM', function () {
    $lab = PemeriksaanLab::create(['kode' => 'LAB-K', 'nama' => 'Kualitatif', 'tarif' => 0]);
    $parameter = ParameterLab::create([
        'nama_parameter' => 'Warna',
        'kode_loinc' => '5778-6',
        'jenis_nilai' => 'kualitatif',
    ]);
    $lab->parameterLab()->attach($parameter->id, ['urutan' => 1]);

    $service = app(PemetaanService::class);

    expect($service->belumTerpetakan('parameter_lab')['kategori']['parameter_lab']['jumlah'])->toBe(0)
        ->and($service->kekurangan('parameter_lab', $parameter))->toBe([]);
});

test('parameter numerik tanpa UCUM tetap muncul', function () {
    $lab = PemeriksaanLab::create(['kode' => 'LAB-N', 'nama' => 'Numerik', 'tarif' => 0]);
    $parameter = ParameterLab::create([
        'nama_parameter' => 'Hemoglobin',
        'kode_loinc' => '718-7',
        'jenis_nilai' => 'numerik',
    ]);
    $lab->parameterLab()->attach($parameter->id, ['urutan' => 1]);

    $service = app(PemetaanService::class);

    expect($service->belumTerpetakan('parameter_lab')['kategori']['parameter_lab']['jumlah'])->toBe(1)
        ->and($service->kekurangan('parameter_lab', $parameter))->toBe(['Satuan UCUM']);
});

test('parameter lab tertaut ke form edit pemeriksaan induk', function () {
    $data = buatMasterBelumLengkap();

    $hasil = app(PemetaanService::class)->belumTerpetakan('parameter_lab');
    $baris = $hasil['kategori']['parameter_lab']['daftar']->first();

    expect($baris['judul'])->toBe('Hemoglobin')
        ->and($baris['kode'])->toBe('LAB-1')
        ->and($baris['catatan'])->toBe('Darah Lengkap')
        ->and($baris['rute_edit'])->toBe(route('pemeriksaan-lab.edit', $data['lab']));
});

test('daftar dipaginasi per sepuluh baris', function () {
    foreach (range(1, 12) as $i) {
        Pasien::factory()->create();
    }

    $hasil = app(PemetaanService::class)->belumTerpetakan('pasien', 10);

    expect($hasil['kategori']['pasien']['jumlah'])->toBe(12)
        ->and($hasil['kategori']['pasien']['daftar']->count())->toBe(10)
        ->and($hasil['kategori']['pasien']['daftar']->total())->toBe(12);
});

test('halaman menampilkan ringkasan dan tautan edit', function () {
    $data = buatMasterBelumLengkap();

    $this->actingAs(penggunaDenganIzin(['dasbor', 'satusehat.pemetaan']))
        ->get(route('satusehat-pemetaan.index', ['kategori' => 'pasien']))
        ->assertOk()
        ->assertSee('Kesiapan Data')
        ->assertSee($data['pasien']->nama_lengkap)
        ->assertSee(route('pasien.edit', $data['pasien']));
});

test('tamu dialihkan ke login', function () {
    $this->get(route('satusehat-pemetaan.index'))->assertRedirect(route('login'));
});

test('pengguna tanpa hak ditolak', function () {
    $this->actingAs(penggunaDenganIzin(['dasbor']))
        ->get(route('satusehat-pemetaan.index'))
        ->assertForbidden();
});
