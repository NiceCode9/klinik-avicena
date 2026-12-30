<?php

use App\Models\Erm\RujukanRadiologi;
use App\Models\Master\Dokter;
use App\Models\Master\Pasien;
use App\Models\Master\Poli;
use App\Models\Master\Radiologi as MasterRadiologi;
use App\Models\Rad\Hasil;
use App\Models\Rad\Lampiran;
use App\Models\Rad\Permintaan;
use App\Models\Registrasi\Antrean;
use App\Models\User;
use App\Services\Erm\PemeriksaanService;
use App\Services\Erm\RujukanRadiologiService;
use App\Services\Registrasi\AntreanService;
use App\Services\Registrasi\KunjunganService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
});

function setupPemeriksaanForRujukanRadiologi(): array
{
    $poli = Poli::factory()->create(['kode' => 'INT', 'nama' => 'Poli Penyakit Dalam', 'aktif' => true]);
    Poli::factory()->create(['kode' => 'RAD', 'nama' => 'Radiologi', 'aktif' => true]);
    $pasien = Pasien::factory()->create();
    $dokter = Dokter::factory()->create(['poli_id' => $poli->id]);
    $user = User::factory()->create();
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

    return [$pemeriksaan, $user];
}

test('buat rujukan radiologi membuat rujukan, permintaan, detail, antrean RAD, dan snapshot tarif', function () {
    [$pemeriksaan, $user] = setupPemeriksaanForRujukanRadiologi();
    $rad1 = MasterRadiologi::create(['kode' => 'RAD01', 'nama' => 'Thorax PA', 'bidang' => 'XRAY', 'harga_umum' => 85000, 'aktif' => true]);
    $rad2 = MasterRadiologi::create(['kode' => 'RAD02', 'nama' => 'USG Abdomen', 'bidang' => 'USG', 'harga_umum' => 150000, 'aktif' => true]);

    $rujukan = app(RujukanRadiologiService::class)->buat($pemeriksaan, [$rad1->id, $rad2->id], 'Nyeri dada', $user);

    expect($rujukan)->toBeInstanceOf(RujukanRadiologi::class)
        ->and($rujukan->catatan_klinis)->toBe('Nyeri dada')
        ->and($rujukan->rujukanRadiologiDetail()->count())->toBe(2);

    $permintaan = Permintaan::where('rujukan_radiologi_id', $rujukan->id)->firstOrFail();
    expect($permintaan->sumber)->toBe('rujukan')
        ->and($permintaan->no_permintaan)->toMatch('/^RD-\d{8}-\d{4}$/')
        ->and($permintaan->permintaanDetail()->count())->toBe(2);

    $tarifs = $permintaan->permintaanDetail()->pluck('tarif')->map(fn ($v) => (float) $v)->all();
    expect($tarifs)->toContain(85000.0)->toContain(150000.0);

    $antreanRad = Antrean::where('kunjungan_id', $pemeriksaan->kunjungan_id)
        ->whereHas('poli', fn ($q) => $q->where('kode', 'RAD'))->first();
    expect($antreanRad)->not->toBeNull()
        ->and($antreanRad->nomor_antrean)->toMatch('/^RAD-\d{3}$/');
});

test('rujukan tidak dapat dibuat bila pemeriksaan terkunci', function () {
    [$pemeriksaan, $user] = setupPemeriksaanForRujukanRadiologi();
    $rad = MasterRadiologi::create(['kode' => 'RAD01', 'nama' => 'Thorax PA', 'harga_umum' => 85000, 'aktif' => true]);
    $pemeriksaan->update(['dikunci' => true]);

    expect(fn () => app(RujukanRadiologiService::class)->buat($pemeriksaan, [$rad->id], null, $user))
        ->toThrow(InvalidArgumentException::class)
        ->and(RujukanRadiologi::count())->toBe(0);
});

test('buat dengan radiologi nonaktif ditolak tanpa tersimpan', function () {
    [$pemeriksaan, $user] = setupPemeriksaanForRujukanRadiologi();
    $radNonaktif = MasterRadiologi::create(['kode' => 'RAD99', 'nama' => 'Nonaktif', 'harga_umum' => 10000, 'aktif' => false]);

    expect(fn () => app(RujukanRadiologiService::class)->buat($pemeriksaan, [$radNonaktif->id], null, $user))
        ->toThrow(InvalidArgumentException::class)
        ->and(RujukanRadiologi::count())->toBe(0)
        ->and(Permintaan::count())->toBe(0);
});

test('batalkan sukses lalu ditolak bila diulang', function () {
    [$pemeriksaan, $user] = setupPemeriksaanForRujukanRadiologi();
    $rad = MasterRadiologi::create(['kode' => 'RAD01', 'nama' => 'Thorax PA', 'harga_umum' => 85000, 'aktif' => true]);
    $rujukan = app(RujukanRadiologiService::class)->buat($pemeriksaan, [$rad->id], null, $user);

    $hasil = app(RujukanRadiologiService::class)->batalkan($rujukan, 'Salah pesan', $user);

    $permintaan = Permintaan::where('rujukan_radiologi_id', $rujukan->id)->firstOrFail();
    expect($permintaan->status)->toBe('batal')
        ->and($permintaan->antrean->status)->toBe('selesai');

    expect(fn () => app(RujukanRadiologiService::class)->batalkan($hasil, 'Lagi', $user))
        ->toThrow(InvalidArgumentException::class, 'sudah dibatalkan');
});

test('batalkan ditolak bila sudah ada hasil atau lampiran', function () {
    [$pemeriksaan, $user] = setupPemeriksaanForRujukanRadiologi();
    $rad = MasterRadiologi::create(['kode' => 'RAD01', 'nama' => 'Thorax PA', 'harga_umum' => 85000, 'aktif' => true]);
    $rujukan = app(RujukanRadiologiService::class)->buat($pemeriksaan, [$rad->id], null, $user);
    $detail = Permintaan::where('rujukan_radiologi_id', $rujukan->id)->firstOrFail()->permintaanDetail()->first();
    Hasil::create(['permintaan_detail_id' => $detail->id, 'temuan' => 'Ada', 'kesimpulan' => 'Ada', 'diinput_oleh' => $user->id]);

    expect(fn () => app(RujukanRadiologiService::class)->batalkan($rujukan, 'Batal', $user))
        ->toThrow(InvalidArgumentException::class, 'sudah memiliki hasil');

    // Kasus lampiran pada rujukan kedua
    $pemeriksaan->refresh();
    $rad2 = MasterRadiologi::create(['kode' => 'RAD02', 'nama' => 'USG Abdomen', 'harga_umum' => 150000, 'aktif' => true]);
    $rujukan2 = app(RujukanRadiologiService::class)->buat($pemeriksaan, [$rad2->id], null, $user);
    $detail2 = Permintaan::where('rujukan_radiologi_id', $rujukan2->id)->firstOrFail()->permintaanDetail()->first();
    Lampiran::create(['permintaan_detail_id' => $detail2->id, 'path' => 'seed.pdf', 'nama_asli' => 'seed.pdf', 'mime' => 'application/pdf', 'ukuran' => 10, 'diunggah_oleh' => $user->id]);

    expect(fn () => app(RujukanRadiologiService::class)->batalkan($rujukan2, 'Batal', $user))
        ->toThrow(InvalidArgumentException::class);
});
