<?php

use App\Models\Billing\Pembayaran;
use App\Models\Billing\Tagihan;
use App\Models\Lab\Permintaan;
use App\Models\Master\Dokter;
use App\Models\Master\MetodeBayar;
use App\Models\Master\ParameterLab;
use App\Models\Master\Pasien;
use App\Models\Master\PemeriksaanLab;
use App\Models\Master\Poli;
use App\Models\Master\Radiologi as MasterRadiologi;
use App\Models\Registrasi\Antrean;
use App\Models\Registrasi\Kunjungan;
use App\Models\User;
use App\Services\Lab\LabService;
use App\Services\Lab\SpesimenService;
use App\Services\Rad\RadiologiService;
use App\Services\Registrasi\PenunjangMandiriService;
use App\Services\Registrasi\StatusKunjunganService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
});

function siapkanPenunjangMandiri(): array
{
    $poliLab = Poli::factory()->create(['kode' => 'LAB', 'nama' => 'Poli Lab', 'aktif' => true]);
    $poliRad = Poli::factory()->create(['kode' => 'RAD', 'nama' => 'Radiologi', 'aktif' => true]);
    $dokterLab = Dokter::factory()->create(['poli_id' => $poliLab->id, 'aktif' => true]);
    $dokterRad = Dokter::factory()->create(['poli_id' => $poliRad->id, 'aktif' => true]);
    $lab = PemeriksaanLab::create(['kode' => 'LAB01', 'nama' => 'Gula Darah', 'tarif' => 15000, 'aktif' => true]);
    $rad = MasterRadiologi::create(['kode' => 'RAD01', 'nama' => 'Thorax PA', 'harga_umum' => 85000, 'aktif' => true]);

    return [$dokterLab, $dokterRad, $lab, $rad];
}

test('kedua modalitas dalam satu kunjungan penunjang_mandiri dengan dua antrean', function () {
    [$dokterLab, $dokterRad, $lab, $rad] = siapkanPenunjangMandiri();
    $pasien = Pasien::factory()->create();
    $user = User::factory()->create();

    $kunjungan = app(PenunjangMandiriService::class)->daftarkan($user, [
        'pasien_id' => $pasien->id,
        'dokter_lab_id' => $dokterLab->id,
        'dokter_radiologi_id' => $dokterRad->id,
        'pemeriksaan_lab_ids' => [$lab->id],
        'radiologi_ids' => [$rad->id],
    ]);

    expect($kunjungan->jenis_kunjungan)->toBe('penunjang_mandiri')
        ->and($kunjungan->status)->toBe('radiologi')
        ->and($kunjungan->permintaan()->count())->toBe(1)
        ->and($kunjungan->permintaanRadiologi()->count())->toBe(1)
        ->and($kunjungan->permintaan()->first()->dokter_id)->toBe($dokterLab->id)
        ->and($kunjungan->permintaanRadiologi()->first()->dokter_id)->toBe($dokterRad->id)
        ->and(Antrean::where('kunjungan_id', $kunjungan->id)->count())->toBe(2);
});

test('hanya lab menghasilkan status lab dan tanpa permintaan radiologi', function () {
    [$dokterLab, , $lab] = siapkanPenunjangMandiri();
    $pasien = Pasien::factory()->create();
    $user = User::factory()->create();

    $kunjungan = app(PenunjangMandiriService::class)->daftarkan($user, [
        'pasien_id' => $pasien->id,
        'dokter_lab_id' => $dokterLab->id,
        'pemeriksaan_lab_ids' => [$lab->id],
    ]);

    expect($kunjungan->status)->toBe('lab')
        ->and($kunjungan->permintaanRadiologi()->count())->toBe(0);
});

test('hanya radiologi menghasilkan status radiologi dan tanpa permintaan lab', function () {
    [, $dokterRad, , $rad] = siapkanPenunjangMandiri();
    $pasien = Pasien::factory()->create();
    $user = User::factory()->create();

    $kunjungan = app(PenunjangMandiriService::class)->daftarkan($user, [
        'pasien_id' => $pasien->id,
        'dokter_radiologi_id' => $dokterRad->id,
        'radiologi_ids' => [$rad->id],
    ]);

    expect($kunjungan->status)->toBe('radiologi')
        ->and($kunjungan->permintaan()->count())->toBe(0);
});

test('kedua modalitas kosong ditolak tanpa kunjungan', function () {
    siapkanPenunjangMandiri();
    $pasien = Pasien::factory()->create();
    $user = User::factory()->create();

    expect(fn () => app(PenunjangMandiriService::class)->daftarkan($user, [
        'pasien_id' => $pasien->id,
    ]))->toThrow(InvalidArgumentException::class)
        ->and(Kunjungan::where('jenis_kunjungan', 'penunjang_mandiri')->count())->toBe(0);
});

test('dokter radiologi hilang saat radiologi dipilih ditolak tanpa kunjungan', function () {
    [$dokterLab, , $lab, $rad] = siapkanPenunjangMandiri();
    $pasien = Pasien::factory()->create();
    $user = User::factory()->create();

    expect(fn () => app(PenunjangMandiriService::class)->daftarkan($user, [
        'pasien_id' => $pasien->id,
        'dokter_lab_id' => $dokterLab->id,
        'pemeriksaan_lab_ids' => [$lab->id],
        'radiologi_ids' => [$rad->id],
    ]))->toThrow(InvalidArgumentException::class)
        ->and(Kunjungan::where('jenis_kunjungan', 'penunjang_mandiri')->count())->toBe(0);
});

test('radiologi nonaktif dalam gabungan membatalkan lab juga (atomik)', function () {
    [$dokterLab, $dokterRad, $lab] = siapkanPenunjangMandiri();
    $pasien = Pasien::factory()->create();
    $user = User::factory()->create();
    $radNonaktif = MasterRadiologi::create(['kode' => 'RAD99', 'nama' => 'Nonaktif', 'harga_umum' => 10000, 'aktif' => false]);

    expect(fn () => app(PenunjangMandiriService::class)->daftarkan($user, [
        'pasien_id' => $pasien->id,
        'dokter_lab_id' => $dokterLab->id,
        'dokter_radiologi_id' => $dokterRad->id,
        'pemeriksaan_lab_ids' => [$lab->id],
        'radiologi_ids' => [$radNonaktif->id],
    ]))->toThrow(InvalidArgumentException::class);

    expect(Kunjungan::where('jenis_kunjungan', 'penunjang_mandiri')->count())->toBe(0)
        ->and(Permintaan::count())->toBe(0);
});

test('kunjungan penunjang selesai setelah radiologi lalu lab terkunci dan lunas', function () {
    [$dokterLab, $dokterRad, $lab, $rad] = siapkanPenunjangMandiri();
    $paramLab = ParameterLab::create(['nama_parameter' => 'Glukosa', 'satuan' => 'mg/dL', 'nilai_rujukan_min' => 70, 'nilai_rujukan_max' => 100]);
    $lab->parameterLab()->attach($paramLab->id, ['urutan' => 0]);
    $pasien = Pasien::factory()->create();
    $user = User::factory()->create();

    $kunjungan = app(PenunjangMandiriService::class)->daftarkan($user, [
        'pasien_id' => $pasien->id,
        'dokter_lab_id' => $dokterLab->id,
        'dokter_radiologi_id' => $dokterRad->id,
        'pemeriksaan_lab_ids' => [$lab->id],
        'radiologi_ids' => [$rad->id],
    ]);

    $metode = MetodeBayar::firstOrCreate(['nama' => 'Tunai'], ['aktif' => true]);

    // Radiologi dikunci + lunas -> status pindah ke lab (masih tertunda).
    $permintaanRad = $kunjungan->permintaanRadiologi()->firstOrFail();
    app(RadiologiService::class)->mulaiProses($permintaanRad, $user);
    foreach ($permintaanRad->permintaanDetail()->get() as $detail) {
        app(RadiologiService::class)->simpanHasil($detail, ['temuan' => 'Ada temuan', 'kesimpulan' => 'Ada kesimpulan'], $user);
    }
    app(RadiologiService::class)->kunci($permintaanRad, $user, $dokterRad);

    $tagihanRad = Tagihan::where('kunjungan_id', $kunjungan->id)->where('jenis', 'radiologi')->firstOrFail();
    Pembayaran::create([
        'tagihan_id' => $tagihanRad->id,
        'metode_bayar_id' => $metode->id,
        'shift_id' => null,
        'kasir_id' => $user->id,
        'jumlah_bayar' => $tagihanRad->total,
        'kembalian' => '0',
        'dibayar_pada' => now(),
    ]);
    app(StatusKunjunganService::class)->sinkron($kunjungan->fresh(), $user);

    expect($kunjungan->fresh()->status)->toBe('lab');

    // Lab dikunci + lunas -> selesai.
    $permintaanLab = $kunjungan->permintaan()->firstOrFail();
    $paramLab = $lab->parameterLab()->firstOrFail();
    app(LabService::class)->mulaiProses($permintaanLab, $user);
    $spesimen = app(SpesimenService::class)->catatSpesimen($permintaanLab, ['kode_spesimen' => 'X', 'nama_spesimen' => 'X', 'status' => 'diterima'], $user);
    $detailLab = $permintaanLab->permintaanDetail()->firstOrFail();
    app(SpesimenService::class)->tautkan($detailLab, $spesimen);
    app(LabService::class)->simpanHasil($detailLab, ['parameter_lab_id' => $paramLab->id, 'nilai' => '14'], $user);
    app(LabService::class)->kunci($permintaanLab, $user, $dokterLab);

    $tagihanLab = Tagihan::where('kunjungan_id', $kunjungan->id)->where('jenis', 'lab')->firstOrFail();
    Pembayaran::create([
        'tagihan_id' => $tagihanLab->id,
        'metode_bayar_id' => $metode->id,
        'shift_id' => null,
        'kasir_id' => $user->id,
        'jumlah_bayar' => $tagihanLab->total,
        'kembalian' => '0',
        'dibayar_pada' => now(),
    ]);
    $kunjunganTerakhir = app(StatusKunjunganService::class)->sinkron($kunjungan->fresh(), $user);

    expect($kunjunganTerakhir->status)->toBe('selesai');
});

test('pasien baru via NIK terdaftar sekali untuk kedua permintaan', function () {
    [$dokterLab, $dokterRad, $lab, $rad] = siapkanPenunjangMandiri();
    $user = User::factory()->create();
    $nik = '3201234567890007';

    $kunjungan = app(PenunjangMandiriService::class)->daftarkan($user, [
        'nik' => $nik,
        'nama_lengkap' => 'Budi',
        'tanggal_lahir' => '1990-01-01',
        'jenis_kelamin' => 'L',
        'dokter_lab_id' => $dokterLab->id,
        'dokter_radiologi_id' => $dokterRad->id,
        'pemeriksaan_lab_ids' => [$lab->id],
        'radiologi_ids' => [$rad->id],
    ]);

    expect(Pasien::count())->toBe(1)
        ->and($kunjungan->permintaan()->count())->toBe(1)
        ->and($kunjungan->permintaanRadiologi()->count())->toBe(1);
});
