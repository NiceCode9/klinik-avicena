<?php

use App\Models\Billing\Pembayaran;
use App\Models\Billing\Tagihan;
use App\Models\Master\Dokter;
use App\Models\Master\MetodeBayar;
use App\Models\Master\Pasien;
use App\Models\Master\PemeriksaanLab;
use App\Models\Master\Poli;
use App\Models\Master\Radiologi as MasterRadiologi;
use App\Models\Rad\Permintaan;
use App\Models\User;
use App\Services\Erm\PemeriksaanService;
use App\Services\Erm\RujukanLabService;
use App\Services\Erm\RujukanRadiologiService;
use App\Services\Rad\RadiologiService;
use App\Services\Registrasi\AntreanService;
use App\Services\Registrasi\KunjunganService;
use App\Services\Registrasi\StatusKunjunganService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
});

/**
 * @return array{Permintaan, User, Dokter, MasterRadiologi}
 */
function setupKunjunganRadiologiPoli(): array
{
    $poli = Poli::factory()->create(['kode' => 'INT', 'nama' => 'Poli Penyakit Dalam', 'aktif' => true]);
    $poliRad = Poli::factory()->create(['kode' => 'RAD', 'nama' => 'Radiologi', 'aktif' => true]);
    Poli::factory()->create(['kode' => 'LAB', 'nama' => 'Poli Lab', 'aktif' => true]);
    $pasien = Pasien::factory()->create();
    $dokter = Dokter::factory()->create(['poli_id' => $poli->id]);
    $dokterRad = Dokter::factory()->create(['poli_id' => $poliRad->id, 'nama' => 'Dr. Radiologi']);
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

    $rad = MasterRadiologi::create(['kode' => 'RAD01', 'nama' => 'Thorax PA', 'bidang' => 'XRAY', 'harga_umum' => 85000, 'aktif' => true]);
    app(RujukanRadiologiService::class)->buat($pemeriksaan, [$rad->id], null, $user);

    return [Permintaan::firstOrFail(), $user, $dokterRad, $rad];
}

function kunciRadiologiSampaiTagihan(Permintaan $permintaan, User $user, Dokter $dokterRad): Tagihan
{
    app(RadiologiService::class)->mulaiProses($permintaan, $user);
    foreach ($permintaan->permintaanDetail()->get() as $detail) {
        app(RadiologiService::class)->simpanHasil($detail, ['temuan' => 'Ada temuan', 'kesimpulan' => 'Ada kesimpulan'], $user);
    }
    app(RadiologiService::class)->kunci($permintaan, $user, $dokterRad);

    return Tagihan::where('kunjungan_id', $permintaan->kunjungan_id)->where('jenis', 'radiologi')->firstOrFail();
}

test('kunjungan poli masuk status radiologi selama permintaan belum terkunci', function () {
    [$permintaan, $user] = setupKunjunganRadiologiPoli();

    $kunjungan = app(StatusKunjunganService::class)->sinkron($permintaan->kunjungan, $user);

    expect($kunjungan->status)->toBe('radiologi');

    // Prioritas radiologi di atas lab bila keduanya belum terkunci.
    $pemeriksaanLab = PemeriksaanLab::create(['kode' => 'LAB01', 'nama' => 'Darah Lengkap', 'kategori' => 'lab', 'tarif' => 25000, 'aktif' => true]);
    $pemeriksaan = $kunjungan->pemeriksaan()->firstOrFail();
    app(RujukanLabService::class)->buat($pemeriksaan, [$pemeriksaanLab->id], null, $user);

    expect($kunjungan->fresh()->status)->toBe('radiologi');
});

test('kunjungan tertahan di radiologi selama tagihan radiologi belum lunas', function () {
    [$permintaan, $user, $dokterRad] = setupKunjunganRadiologiPoli();
    kunciRadiologiSampaiTagihan($permintaan, $user, $dokterRad);

    expect($permintaan->kunjungan->fresh()->status)->toBe('radiologi');
});

test('kunjungan selesai setelah tagihan radiologi dan farmasi lunas', function () {
    [$permintaan, $user, $dokterRad] = setupKunjunganRadiologiPoli();
    $tagihanRad = kunciRadiologiSampaiTagihan($permintaan, $user, $dokterRad);

    Tagihan::create([
        'no_tagihan' => 'TG-FARMASI-LUNAS',
        'kunjungan_id' => $permintaan->kunjungan_id,
        'jenis' => 'farmasi',
        'subtotal' => '0',
        'diskon' => '0',
        'total' => '0',
        'status' => 'lunas',
    ]);

    $metode = MetodeBayar::firstOrCreate(['nama' => 'Tunai'], ['aktif' => true]);
    Pembayaran::create([
        'tagihan_id' => $tagihanRad->id,
        'metode_bayar_id' => $metode->id,
        'shift_id' => null,
        'kasir_id' => $user->id,
        'jumlah_bayar' => $tagihanRad->total,
        'kembalian' => '0',
        'dibayar_pada' => now(),
    ]);

    $kunjungan = app(StatusKunjunganService::class)->sinkron($permintaan->kunjungan, $user);

    expect($kunjungan->status)->toBe('selesai');
});
