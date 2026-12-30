<?php

use App\Models\Billing\Pembayaran;
use App\Models\Billing\Tagihan;
use App\Models\Master\Dokter;
use App\Models\Master\MetodeBayar;
use App\Models\Master\Pasien;
use App\Models\Master\Poli;
use App\Models\Master\Radiologi as MasterRadiologi;
use App\Models\Rad\Hasil;
use App\Models\Rad\Permintaan;
use App\Models\User;
use App\Services\Erm\Exceptions\DataTerkunciException;
use App\Services\Erm\PemeriksaanService;
use App\Services\Erm\RujukanRadiologiService;
use App\Services\Rad\RadiologiService;
use App\Services\Registrasi\AntreanService;
use App\Services\Registrasi\KunjunganService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    buatMenu('rad.hasil', 'radiologi-hasil.index', 'Hasil Radiologi');
});

/**
 * @return array{Permintaan, User, MasterRadiologi, MasterRadiologi, Dokter}
 */
function setupPermintaanRadiologiSmoke(): array
{
    $poli = Poli::factory()->create(['kode' => 'INT', 'nama' => 'Poli Penyakit Dalam', 'aktif' => true]);
    $poliRad = Poli::factory()->create(['kode' => 'RAD', 'nama' => 'Radiologi', 'aktif' => true]);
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

    $rad1 = MasterRadiologi::create(['kode' => 'RAD01', 'nama' => 'Thorax PA', 'bidang' => 'XRAY', 'harga_umum' => 85000, 'aktif' => true]);
    $rad2 = MasterRadiologi::create(['kode' => 'RAD02', 'nama' => 'USG Abdomen', 'bidang' => 'USG', 'harga_umum' => 150000, 'aktif' => true]);

    app(RujukanRadiologiService::class)->buat($pemeriksaan, [$rad1->id, $rad2->id], 'Nyeri dada', $user);

    return [Permintaan::firstOrFail(), $user, $rad1, $rad2, $dokterRad];
}

function isiHasilLengkapRadiologi(Permintaan $permintaan, User $user): void
{
    foreach ($permintaan->permintaanDetail()->get() as $detail) {
        app(RadiologiService::class)->simpanHasil(
            $detail,
            ['temuan' => 'Temuan untuk '.$detail->radiologi->nama, 'kesimpulan' => 'Kesimpulan untuk '.$detail->radiologi->nama],
            $user,
        );
    }
}

test('mulaiProses set diproses dan antrean dilayani dengan waktu panggil', function () {
    [$permintaan, $user] = setupPermintaanRadiologiSmoke();

    $p = app(RadiologiService::class)->mulaiProses($permintaan, $user);

    expect($p->status)->toBe('diproses')
        ->and($p->petugas_id)->toBe($user->id)
        ->and($p->antrean->status)->toBe('dilayani')
        ->and($p->antrean->waktu_panggil)->not->toBeNull();
});

test('mulaiProses ditolak untuk permintaan batal', function () {
    [$permintaan, $user] = setupPermintaanRadiologiSmoke();
    $permintaan->update(['status' => 'batal']);

    expect(fn () => app(RadiologiService::class)->mulaiProses($permintaan, $user))
        ->toThrow(InvalidArgumentException::class)
        ->and($permintaan->fresh()->status)->toBe('batal');
});

test('simpanHasil upsert satu baris per detail', function () {
    [$permintaan, $user] = setupPermintaanRadiologiSmoke();
    $detail = $permintaan->permintaanDetail()->first();

    $pertama = app(RadiologiService::class)->simpanHasil($detail, ['temuan' => 'Awal', 'kesimpulan' => 'Awal'], $user);
    $kedua = app(RadiologiService::class)->simpanHasil($detail, ['temuan' => 'Revisi', 'kesimpulan' => 'Final'], $user);

    expect($kedua->id)->toBe($pertama->id)
        ->and($kedua->temuan)->toBe('Revisi')
        ->and($kedua->kesimpulan)->toBe('Final')
        ->and(Hasil::where('permintaan_detail_id', $detail->id)->count())->toBe(1);
});

test('kunci ditolak bila status masih menunggu', function () {
    [$permintaan, $user, , , $dokterRad] = setupPermintaanRadiologiSmoke();
    isiHasilLengkapRadiologi($permintaan, $user);

    expect(fn () => app(RadiologiService::class)->kunci($permintaan, $user, $dokterRad))
        ->toThrow(InvalidArgumentException::class)
        ->and($permintaan->fresh()->dikunci)->toBeFalse();
});

test('kunci ditolak bila satu detail belum ada kesimpulan dan tidak ada tagihan', function () {
    [$permintaan, $user, , , $dokterRad] = setupPermintaanRadiologiSmoke();
    app(RadiologiService::class)->mulaiProses($permintaan, $user);

    $details = $permintaan->permintaanDetail()->get();
    app(RadiologiService::class)->simpanHasil($details[0], ['temuan' => 'Ada temuan', 'kesimpulan' => 'Ada kesimpulan'], $user);
    app(RadiologiService::class)->simpanHasil($details[1], ['temuan' => 'Hanya temuan'], $user);

    expect(fn () => app(RadiologiService::class)->kunci($permintaan, $user, $dokterRad))
        ->toThrow(InvalidArgumentException::class)
        ->and($permintaan->fresh()->dikunci)->toBeFalse()
        ->and(Tagihan::where('kunjungan_id', $permintaan->kunjungan_id)->where('jenis', 'radiologi')->first())->toBeNull();
});

test('kunci sukses membuat tagihan radiologi dari tarif snapshot dan menolak ubah sesudahnya', function () {
    [$permintaan, $user, $rad1, , $dokterRad] = setupPermintaanRadiologiSmoke();
    app(RadiologiService::class)->mulaiProses($permintaan, $user);
    isiHasilLengkapRadiologi($permintaan, $user);

    $locked = app(RadiologiService::class)->kunci($permintaan, $user, $dokterRad);

    $tagihan = Tagihan::where('kunjungan_id', $permintaan->kunjungan_id)->where('jenis', 'radiologi')->first();

    expect($locked->dikunci)->toBeTrue()
        ->and($locked->status)->toBe('selesai')
        ->and($locked->dokter_id)->toBe($dokterRad->id)
        ->and($tagihan)->not->toBeNull()
        ->and($tagihan->tagihanDetail()->count())->toBe(2);

    $detailRad1 = $permintaan->permintaanDetail()->where('radiologi_id', $rad1->id)->firstOrFail();
    $barisRad1 = $tagihan->tagihanDetail()->where('referensi_id', $detailRad1->id)->first();
    expect($barisRad1)->not->toBeNull()
        ->and($barisRad1->komponen)->toBe('radiologi')
        ->and((string) $barisRad1->harga_satuan)->toBe('85000.00');

    $detail = $permintaan->permintaanDetail()->first();
    expect(fn () => app(RadiologiService::class)->simpanHasil($detail, ['temuan' => 'X', 'kesimpulan' => 'Y'], $user))
        ->toThrow(DataTerkunciException::class);
});

test('kunci ditolak bila permintaan tidak punya detail', function () {
    [, $user, , , $dokterRad] = setupPermintaanRadiologiSmoke();
    $kosong = Permintaan::factory()->create(['status' => 'diproses', 'dokter_id' => $dokterRad->id]);

    expect(fn () => app(RadiologiService::class)->kunci($kosong, $user, $dokterRad))
        ->toThrow(InvalidArgumentException::class)
        ->and($kosong->fresh()->dikunci)->toBeFalse();
});

test('kunci kedua tetap bisa setelah pembayaran parsial tagihan pertama', function () {
    [$permintaan, $user, $rad1, , $dokterRad] = setupPermintaanRadiologiSmoke();
    app(RadiologiService::class)->mulaiProses($permintaan, $user);
    isiHasilLengkapRadiologi($permintaan, $user);
    app(RadiologiService::class)->kunci($permintaan, $user, $dokterRad);
    $tagihan = Tagihan::where('kunjungan_id', $permintaan->kunjungan_id)->where('jenis', 'radiologi')->firstOrFail();

    $metode = MetodeBayar::firstOrCreate(['nama' => 'Tunai'], ['aktif' => true]);
    Pembayaran::create([
        'tagihan_id' => $tagihan->id,
        'metode_bayar_id' => $metode->id,
        'shift_id' => null,
        'kasir_id' => $user->id,
        'jumlah_bayar' => '50000',
        'kembalian' => '0',
        'dibayar_pada' => now(),
    ]);

    $pemeriksaan = $permintaan->kunjungan->pemeriksaan()->firstOrFail();
    app(RujukanRadiologiService::class)->buat($pemeriksaan, [$rad1->id], null, $user);
    $permintaan2 = Permintaan::where('kunjungan_id', $permintaan->kunjungan_id)->latest('id')->firstOrFail();

    app(RadiologiService::class)->mulaiProses($permintaan2, $user);
    isiHasilLengkapRadiologi($permintaan2, $user);
    $locked2 = app(RadiologiService::class)->kunci($permintaan2, $user, $dokterRad);

    expect($locked2->dikunci)->toBeTrue()
        ->and($tagihan->fresh()->tagihanDetail()->count())->toBe(3)
        ->and((string) $tagihan->fresh()->total)->toBe('320000.00');
});

test('cetak sebelum kunci 403 dan sesudah kunci 200 berisi kesimpulan', function () {
    [$permintaan, $user, , , $dokterRad] = setupPermintaanRadiologiSmoke();
    $pengguna = penggunaDenganIzin(['rad.hasil']);

    $this->actingAs($pengguna)->get(route('radiologi-hasil.cetak', $permintaan))->assertForbidden();

    app(RadiologiService::class)->mulaiProses($permintaan, $user);
    isiHasilLengkapRadiologi($permintaan, $user);
    app(RadiologiService::class)->kunci($permintaan, $user, $dokterRad);

    $this->actingAs($pengguna)
        ->get(route('radiologi-hasil.cetak', $permintaan->fresh()))
        ->assertOk()
        ->assertSee('Kesimpulan untuk Thorax PA')
        ->assertSee('Dr. Radiologi');
});
