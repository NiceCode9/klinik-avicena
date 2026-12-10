<?php

use App\Jobs\SatuSehat\CariIhsJob;
use App\Models\Master\Dokter;
use App\Models\Master\Lokasi;
use App\Models\Master\Nakes;
use App\Models\Master\Pasien;
use App\Models\Master\Poli;
use App\Services\SatuSehat\FakeSatuSehatClient;
use App\Services\SatuSehat\HasilKirim;
use App\Services\SatuSehat\IhsService;
use App\Services\SatuSehat\PemetaanService;
use App\Services\SatuSehat\SatuSehatClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    Queue::fake();
    Cache::flush();
    buatMenu('dasbor', 'dashboard', 'Dasbor');
    buatMenu('satusehat.pemetaan', 'satusehat-pemetaan.index', 'Kesiapan Data');
});

function pathIhsNikKesiapan(string $resource, string $nik): string
{
    return $resource.'?identifier='.rawurlencode('https://fhir.kemkes.go.id/id/nik|'.$nik);
}

test('halaman menampilkan tombol cari IHS dan tautan lengkapi NIK', function () {
    Pasien::factory()->create(['nik' => '3273010101010001']);
    Dokter::create(['nama' => 'dr. Tanpa NIK', 'tarif_konsultasi' => 0]);

    $this->actingAs(penggunaDenganIzin(['dasbor', 'satusehat.pemetaan']))
        ->get(route('satusehat-pemetaan.index', ['kategori' => 'pasien']))
        ->assertOk()
        ->assertSee('Kesiapan Data')
        ->assertSee('Cari IHS')
        ->assertDontSee('Lengkapi NIK');

    $this->get(route('satusehat-pemetaan.index', ['kategori' => 'dokter']))
        ->assertOk()
        ->assertSee('Lengkapi NIK')
        ->assertDontSee('Cari IHS');
});

test('aksi cari IHS pasien menjadwalkan job dan menyimpan hasil', function () {
    $pasien = Pasien::factory()->create(['nik' => '3273010101010001']);
    $fake = new FakeSatuSehatClient;
    $fake->atur('get', pathIhsNikKesiapan('Patient', '3273010101010001'), new HasilKirim(
        true,
        'P123',
        200,
        ['resourceType' => 'Bundle', 'entry' => [['resource' => ['id' => 'P123']]]],
    ));
    $this->app->instance(SatuSehatClient::class, $fake);

    $pengguna = penggunaDenganIzin(['dasbor', 'satusehat.pemetaan']);

    $this->actingAs($pengguna)
        ->post(route('satusehat-pemetaan.ihs', ['kategori' => 'pasien', 'id' => $pasien->id]))
        ->assertRedirect(route('satusehat-pemetaan.index', ['kategori' => 'pasien']))
        ->assertSessionHas('sukses', 'Pencarian IHS dijadwalkan. Hasil akan tampil setelah proses selesai.');

    Queue::assertPushed(CariIhsJob::class, fn (CariIhsJob $job) => $job->kategori === 'pasien'
        && $job->id === $pasien->id
        && $job->penggunaId === $pengguna->id);

    expect($pasien->refresh()->ihs_number)->toBeNull();

    (new CariIhsJob('pasien', $pasien->id, $pengguna->id))
        ->handle(app(PemetaanService::class), app(IhsService::class));

    expect($pasien->refresh()->ihs_number)->toBe('P123');

    $this->get(route('satusehat-pemetaan.index', ['kategori' => 'pasien']))
        ->assertOk()
        ->assertSee('IHS berhasil disimpan.');
});

test('aksi cari IHS dokter menjadwalkan job dan menyimpan hasil', function () {
    $dokter = Dokter::create([
        'nama' => 'dr. Yoga',
        'tarif_konsultasi' => 0,
        'nik' => '3322071302900002',
    ]);
    $fake = new FakeSatuSehatClient;
    $fake->atur('get', pathIhsNikKesiapan('Practitioner', '3322071302900002'), new HasilKirim(
        true,
        'N100',
        200,
        ['resourceType' => 'Bundle', 'entry' => [['resource' => ['id' => 'N100']]]],
    ));
    $this->app->instance(SatuSehatClient::class, $fake);

    $pengguna = penggunaDenganIzin(['dasbor', 'satusehat.pemetaan']);

    $this->actingAs($pengguna)
        ->post(route('satusehat-pemetaan.ihs', ['kategori' => 'dokter', 'id' => $dokter->id]))
        ->assertSessionHas('sukses', 'Pencarian IHS dijadwalkan. Hasil akan tampil setelah proses selesai.');

    Queue::assertPushed(CariIhsJob::class, fn (CariIhsJob $job) => $job->kategori === 'dokter' && $job->id === $dokter->id);

    (new CariIhsJob('dokter', $dokter->id, $pengguna->id))
        ->handle(app(PemetaanService::class), app(IhsService::class));

    expect($dokter->refresh()->ihs_practitioner_id)->toBe('N100');
});

test('aksi cari IHS tenaga kesehatan menjadwalkan job dan menyimpan hasil', function () {
    $nakes = Nakes::create([
        'nama' => 'Ns. Rina',
        'jenis' => 'perawat',
        'nik' => '3201234567890001',
    ]);
    $fake = new FakeSatuSehatClient;
    $fake->atur('get', pathIhsNikKesiapan('Practitioner', '3201234567890001'), new HasilKirim(
        true,
        'N200',
        200,
        ['resourceType' => 'Bundle', 'entry' => [['resource' => ['id' => 'N200']]]],
    ));
    $this->app->instance(SatuSehatClient::class, $fake);

    $pengguna = penggunaDenganIzin(['dasbor', 'satusehat.pemetaan']);

    $this->actingAs($pengguna)
        ->post(route('satusehat-pemetaan.ihs', ['kategori' => 'nakes', 'id' => $nakes->id]))
        ->assertSessionHas('sukses', 'Pencarian IHS dijadwalkan. Hasil akan tampil setelah proses selesai.');

    Queue::assertPushed(CariIhsJob::class, fn (CariIhsJob $job) => $job->kategori === 'nakes' && $job->id === $nakes->id);

    (new CariIhsJob('nakes', $nakes->id, $pengguna->id))
        ->handle(app(PemetaanService::class), app(IhsService::class));

    expect($nakes->refresh()->ihs_practitioner_id)->toBe('N200');
});

test('NIK kosong menghasilkan pesan galat yang jelas setelah job diproses', function () {
    $dokter = Dokter::create(['nama' => 'dr. Tanpa NIK', 'tarif_konsultasi' => 0]);
    $fake = new FakeSatuSehatClient;
    $this->app->instance(SatuSehatClient::class, $fake);

    $pengguna = penggunaDenganIzin(['dasbor', 'satusehat.pemetaan']);

    $this->actingAs($pengguna)
        ->post(route('satusehat-pemetaan.ihs', ['kategori' => 'dokter', 'id' => $dokter->id]))
        ->assertSessionHas('sukses', 'Pencarian IHS dijadwalkan. Hasil akan tampil setelah proses selesai.');

    Queue::assertPushed(CariIhsJob::class, fn (CariIhsJob $job) => $job->kategori === 'dokter' && $job->id === $dokter->id);

    (new CariIhsJob('dokter', $dokter->id, $pengguna->id))
        ->handle(app(PemetaanService::class), app(IhsService::class));

    $this->get(route('satusehat-pemetaan.index', ['kategori' => 'dokter']))
        ->assertOk()
        ->assertSee('NIK dokter belum diisi; IHS Practitioner tidak dapat dicari.');

    expect($fake->panggilan)->toBe([]);
});

test('verifikasi IHS Location poli berhasil setelah job diproses', function () {
    $poli = Poli::create([
        'kode' => 'INT',
        'nama' => 'Poli Umum',
        'ihs_location_id' => 'loc-1',
    ]);
    $fake = new FakeSatuSehatClient;
    $fake->atur('get', 'Location/loc-1', new HasilKirim(
        true,
        'loc-1',
        200,
        ['resourceType' => 'Location', 'id' => 'loc-1'],
    ));
    $this->app->instance(SatuSehatClient::class, $fake);

    $pengguna = penggunaDenganIzin(['dasbor', 'satusehat.pemetaan']);

    $this->actingAs($pengguna)
        ->post(route('satusehat-pemetaan.ihs', ['kategori' => 'poli', 'id' => $poli->id]))
        ->assertSessionHas('sukses', 'Pencarian IHS dijadwalkan. Hasil akan tampil setelah proses selesai.');

    (new CariIhsJob('poli', $poli->id, $pengguna->id))
        ->handle(app(PemetaanService::class), app(IhsService::class));

    $this->get(route('satusehat-pemetaan.index', ['kategori' => 'poli']))
        ->assertOk()
        ->assertSee('IHS Location berhasil diverifikasi.');
});

test('verifikasi IHS Location yang tidak ditemukan menampilkan pesan galat', function () {
    $poli = Poli::create([
        'kode' => 'INT',
        'nama' => 'Poli Umum',
        'ihs_location_id' => 'loc-1',
    ]);
    $fake = new FakeSatuSehatClient;
    $fake->atur('get', 'Location/loc-1', new HasilKirim(
        false,
        null,
        404,
        [],
        'Not Found',
        HasilKirim::PERMANEN,
    ));
    $this->app->instance(SatuSehatClient::class, $fake);

    $pengguna = penggunaDenganIzin(['dasbor', 'satusehat.pemetaan']);

    $this->actingAs($pengguna)
        ->post(route('satusehat-pemetaan.ihs', ['kategori' => 'poli', 'id' => $poli->id]))
        ->assertSessionHas('sukses', 'Pencarian IHS dijadwalkan. Hasil akan tampil setelah proses selesai.');

    (new CariIhsJob('poli', $poli->id, $pengguna->id))
        ->handle(app(PemetaanService::class), app(IhsService::class));

    $this->get(route('satusehat-pemetaan.index', ['kategori' => 'poli']))
        ->assertOk()
        ->assertSee('IHS Location poli INT tidak ditemukan di SATUSEHAT.');
});

test('daftar verifikasi menampilkan poli dan lokasi yang sudah punya IHS Location', function () {
    Poli::create(['kode' => 'INT', 'nama' => 'Poli Umum', 'ihs_location_id' => 'loc-1']);
    Lokasi::create(['kode' => 'APT', 'nama' => 'Apotek', 'ihs_location_id' => 'loc-2']);

    $this->actingAs(penggunaDenganIzin(['dasbor', 'satusehat.pemetaan']))
        ->get(route('satusehat-pemetaan.index', ['kategori' => 'lokasi']))
        ->assertOk()
        ->assertSee('Verifikasi IHS Location')
        ->assertSee('loc-1')
        ->assertSee('loc-2');
});

test('pengguna tanpa hak ubah ditolak', function () {
    $pasien = Pasien::factory()->create();

    $this->actingAs(penggunaHanyaLihat('satusehat.pemetaan'))
        ->post(route('satusehat-pemetaan.ihs', ['kategori' => 'pasien', 'id' => $pasien->id]))
        ->assertForbidden();

    Queue::assertNotPushed(CariIhsJob::class);
});

test('kategori atau data yang tidak dikenal menghasilkan 404', function () {
    $pengguna = penggunaDenganIzin(['dasbor', 'satusehat.pemetaan']);

    $this->actingAs($pengguna)
        ->post('/satusehat/pemetaan/pemeriksaan_lab/1/ihs')
        ->assertNotFound();

    $this->actingAs($pengguna)
        ->post(route('satusehat-pemetaan.ihs', ['kategori' => 'pasien', 'id' => 999999]))
        ->assertNotFound();

    Queue::assertNotPushed(CariIhsJob::class);
});
