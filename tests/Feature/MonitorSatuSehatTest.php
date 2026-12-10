<?php

use App\Jobs\SatuSehat\SatuSehatSyncJob;
use App\Models\Master\Pasien;
use App\Models\SatuSehat\Sinkronisasi;
use App\Services\SatuSehat\MonitorService;
use App\Services\SatuSehat\SinkronisasiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    Queue::fake();
    buatMenu('dasbor', 'dashboard', 'Dasbor');
    buatMenu('satusehat.sinkronisasi', 'satusehat.index', 'Monitor & Re-sync');
});

function buatBarisMonitor(array $ganti = []): Sinkronisasi
{
    return Sinkronisasi::create($ganti + [
        'jenis_resource' => 'Observation',
        'aksi' => 'POST',
        'referensi_tabel' => 'lab_hasil',
        'referensi_id' => 1,
        'sub_kunci' => '1',
        'status' => 'gagal',
        'pesan_galat' => 'Validasi payload gagal.',
    ]);
}

test('halaman monitor hanya untuk pengguna dengan izin lihat', function () {
    $this->get(route('satusehat.index'))->assertRedirect(route('login'));

    $this->actingAs(penggunaDenganIzin(['dasbor']))
        ->get(route('satusehat.index'))
        ->assertForbidden();

    $this->actingAs(penggunaHanyaLihat('satusehat.sinkronisasi'))
        ->get(route('satusehat.index'))
        ->assertOk()
        ->assertSee('Monitor & Re-sync SATUSEHAT');
});

test('halaman menampilkan pesan gagal tanpa payload pribadi', function () {
    buatBarisMonitor([
        'payload' => ['resourceType' => 'Observation', 'subject' => ['reference' => 'Patient/P123']],
        'pesan_galat' => 'Nilai hasil lab tidak valid.',
    ]);

    $this->actingAs(penggunaDenganIzin(['dasbor', 'satusehat.sinkronisasi']))
        ->get(route('satusehat.index'))
        ->assertOk()
        ->assertSee('Nilai hasil lab tidak valid.')
        ->assertSee('Observation')
        ->assertDontSee('Patient/P123');
});

test('halaman detail menampilkan payload dan respons untuk pengguna dengan izin ubah', function () {
    $baris = buatBarisMonitor([
        'payload' => ['resourceType' => 'Observation', 'subject' => ['reference' => 'Patient/P123']],
        'respons' => ['issue' => [['details' => ['text' => 'Nilai tidak valid']]]],
    ]);

    $this->actingAs(penggunaHanyaLihat('satusehat.sinkronisasi'))
        ->get(route('satusehat.detail', $baris))
        ->assertForbidden();

    $this->actingAs(penggunaDenganIzin(['dasbor', 'satusehat.sinkronisasi']))
        ->get(route('satusehat.detail', $baris))
        ->assertOk()
        ->assertSee('Validasi payload gagal.')
        ->assertSee('Patient/P123')
        ->assertSee('Nilai tidak valid');
});

test('ekspor CSV memuat pesan gagal tanpa payload', function () {
    buatBarisMonitor([
        'payload' => ['resourceType' => 'Observation', 'subject' => ['reference' => 'Patient/P123']],
        'pesan_galat' => 'Nilai hasil lab tidak valid.',
    ]);
    buatBarisMonitor(['referensi_id' => 2, 'pesan_galat' => '=HYPERLINK("x")']);

    $respons = $this->actingAs(penggunaHanyaLihat('satusehat.sinkronisasi'))
        ->get(route('satusehat.ekspor'));

    $respons->assertOk()->assertDownload();

    $isi = $respons->streamedContent();

    expect($isi)->toContain('Nilai hasil lab tidak valid.')
        ->and($isi)->toContain("'=HYPERLINK")
        ->and($isi)->not->toContain('Patient/P123');
});

test('Re-sync satuan mengembalikan baris gagal ke menunggu tanpa menggandakan baris', function () {
    $baris = buatBarisMonitor();
    $pengguna = penggunaDenganIzin(['dasbor', 'satusehat.sinkronisasi']);

    $this->actingAs($pengguna)
        ->post(route('satusehat.resync', $baris))
        ->assertRedirect();

    $baris->refresh();

    expect($baris->status)->toBe('menunggu')
        ->and($baris->pesan_galat)->toBeNull()
        ->and($baris->jumlah_percobaan)->toBe(0)
        ->and(Sinkronisasi::count())->toBe(1);

    Queue::assertPushed(SatuSehatSyncJob::class);
    $this->assertDatabaseHas('sys_log_aktivitas', [
        'pengguna_id' => $pengguna->id,
        'aksi' => 'resync_satusehat',
        'data_id' => $baris->id,
    ]);
});

test('Re-sync baris berhasil mempertahankan ihs_id untuk pembaruan PUT', function () {
    $baris = buatBarisMonitor([
        'status' => 'berhasil',
        'pesan_galat' => null,
        'ihs_id' => 'obs-1',
        'terkirim_pada' => now(),
    ]);

    $this->actingAs(penggunaDenganIzin(['dasbor', 'satusehat.sinkronisasi']))
        ->post(route('satusehat.resync', $baris))
        ->assertRedirect();

    $baris->refresh();

    expect($baris->status)->toBe('menunggu')
        ->and($baris->ihs_id)->toBe('obs-1')
        ->and($baris->aksi)->toBe('POST')
        ->and(Sinkronisasi::count())->toBe(1);
});

test('Re-sync massal hanya memproses baris gagal pada filter tanggal dan jenis', function () {
    $hariIni = buatBarisMonitor();
    $hariIniLain = buatBarisMonitor(['jenis_resource' => 'Composition', 'referensi_tabel' => 'reg_kunjungan', 'referensi_id' => 2]);
    $kemarin = buatBarisMonitor(['referensi_id' => 2, 'created_at' => now()->subDay()]);
    $berhasil = buatBarisMonitor(['referensi_id' => 3, 'status' => 'berhasil', 'pesan_galat' => null]);

    $this->actingAs(penggunaDenganIzin(['dasbor', 'satusehat.sinkronisasi']))
        ->post(route('satusehat.resync-massal'), [
            'tanggal' => today()->toDateString(),
            'jenis' => 'Observation',
        ])
        ->assertRedirect();

    expect($hariIni->refresh()->status)->toBe('menunggu')
        ->and($hariIniLain->refresh()->status)->toBe('gagal')
        ->and($kemarin->refresh()->status)->toBe('gagal')
        ->and($berhasil->refresh()->status)->toBe('berhasil')
        ->and(Sinkronisasi::count())->toBe(4);

    Queue::assertPushed(SatuSehatSyncJob::class, 1);
    Queue::assertPushed(SatuSehatSyncJob::class, fn (SatuSehatSyncJob $job) => $job->delay !== null);
});

test('pengguna tanpa izin ubah tidak boleh Re-sync', function () {
    $baris = buatBarisMonitor();

    $this->actingAs(penggunaHanyaLihat('satusehat.sinkronisasi'))
        ->post(route('satusehat.resync', $baris))
        ->assertForbidden();

    expect($baris->refresh()->status)->toBe('gagal');
});

test('kegagalan listener muncul di monitor', function () {
    $pasien = Pasien::factory()->create();

    app(SinkronisasiService::class)->catatKegagalanListener(new RuntimeException('db down'), $pasien, 'Encounter');

    $this->actingAs(penggunaDenganIzin(['dasbor', 'satusehat.sinkronisasi']))
        ->get(route('satusehat.index'))
        ->assertOk()
        ->assertSee('1 kegagalan listener SATUSEHAT hari ini.');
});

test('rasio Composition dibanding Encounter finished dihitung per hari', function () {
    foreach (range(1, 2) as $i) {
        Sinkronisasi::create([
            'jenis_resource' => 'Encounter',
            'aksi' => 'PUT',
            'referensi_tabel' => 'reg_kunjungan',
            'referensi_id' => $i,
            'sub_kunci' => 'finished',
            'status' => 'berhasil',
            'ihs_id' => 'enc-'.$i,
            'terkirim_pada' => now(),
        ]);
    }

    Sinkronisasi::create([
        'jenis_resource' => 'Composition',
        'aksi' => 'POST',
        'referensi_tabel' => 'reg_kunjungan',
        'referensi_id' => 1,
        'sub_kunci' => '',
        'status' => 'berhasil',
        'ihs_id' => 'comp-1',
        'terkirim_pada' => now(),
    ]);

    Sinkronisasi::create([
        'jenis_resource' => 'Composition',
        'aksi' => 'POST',
        'referensi_tabel' => 'reg_kunjungan',
        'referensi_id' => 2,
        'sub_kunci' => '',
        'status' => 'berhasil',
        'ihs_id' => 'comp-2',
        'terkirim_pada' => now()->subDay(),
    ]);

    expect(app(MonitorService::class)->rasioHariIni())
        ->toBe(['encounter' => 2, 'composition' => 1, 'persen' => 50.0]);
});

test('tombol Re-sync dan Detail hanya tampil untuk pengguna berizin ubah', function () {
    buatBarisMonitor();
    buatBarisMonitor(['referensi_id' => 3, 'status' => 'berhasil', 'pesan_galat' => null]);

    $this->actingAs(penggunaHanyaLihat('satusehat.sinkronisasi'))
        ->get(route('satusehat.index'))
        ->assertOk()
        ->assertDontSee('Re-sync semua gagal')
        ->assertDontSee('Detail')
        ->assertDontSee('Perbarui (PUT)');

    $this->actingAs(penggunaDenganIzin(['dasbor', 'satusehat.sinkronisasi']))
        ->get(route('satusehat.index'))
        ->assertSee('Re-sync semua gagal')
        ->assertSee('Detail')
        ->assertSee('Perbarui (PUT)');
});

test('Re-sync membersihkan pesan galat lama pada baris menunggu', function () {
    $baris = buatBarisMonitor(['status' => 'menunggu', 'pesan_galat' => 'galat lama']);

    $this->actingAs(penggunaDenganIzin(['dasbor', 'satusehat.sinkronisasi']))
        ->post(route('satusehat.resync', $baris))
        ->assertRedirect();

    expect($baris->refresh()->pesan_galat)->toBeNull();
});
