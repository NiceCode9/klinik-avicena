<?php

use App\Models\Erm\Pemeriksaan;
use App\Models\Erm\RujukanLab;
use App\Models\Lab\Hasil;
use App\Models\Lab\Permintaan;
use App\Models\Lab\PermintaanDetail;
use App\Models\Master\Dokter;
use App\Models\Master\Icd10;
use App\Models\Master\KategoriObat;
use App\Models\Master\Obat;
use App\Models\Master\ParameterLab;
use App\Models\Master\Pasien;
use App\Models\Master\PemeriksaanLab;
use App\Models\Master\Poli;
use App\Models\Master\Satuan;
use App\Models\Registrasi\Kunjungan;
use App\Models\Sys\HakAkses;
use App\Models\Sys\Peran;
use App\Models\User;
use App\Services\Erm\PemeriksaanService;
use App\Services\Erm\ResepService;
use App\Services\Erm\RujukanLabService;
use App\Services\Registrasi\AntreanService;
use App\Services\Registrasi\KunjunganService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('halaman pemeriksaan dapat dibuka', function () {
    $poli = Poli::factory()->create(['kode' => 'INT', 'nama' => 'Poli Penyakit Dalam', 'aktif' => true]);
    $pasien = Pasien::factory()->create();
    Kunjungan::factory()->create(['pasien_id' => $pasien->id, 'status' => 'menunggu', 'tanggal_kunjungan' => today()]);

    $this->actingAs(penggunaDenganIzin(['dasbor', 'erm.pemeriksaan']))
        ->get(route('pemeriksaan.index'))
        ->assertOk();
});

beforeEach(function () {
    $this->withoutVite();
    buatMenu('dasbor', 'dashboard', 'Dasbor');
    buatMenu('erm.pemeriksaan', 'pemeriksaan.index', 'Pemeriksaan (SOAP)');
});

function setupKunjunganUntukDokter(): array
{
    $poli = Poli::factory()->create(['kode' => 'INT', 'nama' => 'Poli Penyakit Dalam', 'aktif' => true]);
    $pasien = Pasien::factory()->create();
    $dokter = Dokter::factory()->create(['poli_id' => $poli->id]);
    $peran = Peran::create(['nama' => 'dokter_test']);
    $user = User::factory()->create(['dokter_id' => $dokter->id, 'peran_id' => $peran->id]);
    $user->update(['peran_id' => $peran->id]);
    $menu = buatMenu('erm.pemeriksaan');
    HakAkses::create([
        'peran_id' => $peran->id,
        'menu_id' => $menu->id,
        'bisa_lihat' => true,
        'bisa_tambah' => true,
        'bisa_ubah' => true,
        'bisa_hapus' => false,
    ]);
    $menuDasbor = buatMenu('dasbor', 'dashboard', 'Dasbor');
    HakAkses::firstOrCreate(
        ['peran_id' => $peran->id, 'menu_id' => $menuDasbor->id],
        ['bisa_lihat' => true, 'bisa_tambah' => true, 'bisa_ubah' => true, 'bisa_hapus' => true]
    );
    $menuResep = buatMenu('erm.resep', 'resep.index', 'e-Resep');
    HakAkses::firstOrCreate(
        ['peran_id' => $peran->id, 'menu_id' => $menuResep->id],
        ['bisa_lihat' => true, 'bisa_tambah' => true, 'bisa_ubah' => true, 'bisa_hapus' => false]
    );

    $kunjungan = app(KunjunganService::class)->buatKunjunganPoli($pasien, $poli, $dokter, $user);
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
    $antrean = $kunjungan->antrean()->latest('id')->firstOrFail();
    app(AntreanService::class)->panggil($antrean);
    $antrean->refresh();

    return [$kunjungan, $antrean, $dokter, $user, $pasien];
}

test('non-dokter (tanpa dokter_id) mendapat 403 pada mulai pemeriksaan', function () {
    $poli = Poli::factory()->create(['kode' => 'INT', 'nama' => 'Poli Penyakit Dalam', 'aktif' => true]);
    $pasien = Pasien::factory()->create();
    $peran = Peran::create(['nama' => 'resepsionis_test']);
    $user = User::factory()->create(['peran_id' => $peran->id]);
    $user->update(['peran_id' => $peran->id]);
    $menu = buatMenu('erm.pemeriksaan');
    HakAkses::create([
        'peran_id' => $peran->id,
        'menu_id' => $menu->id,
        'bisa_lihat' => true,
        'bisa_tambah' => true,
        'bisa_ubah' => true,
        'bisa_hapus' => false,
    ]);
    $dokter = Dokter::factory()->create(['poli_id' => $poli->id]);
    $kunjungan = app(KunjunganService::class)->buatKunjunganPoli($pasien, $poli, $dokter, $user);

    $this->actingAs($user)
        ->post(route('pemeriksaan.mulai', $kunjungan))
        ->assertForbidden();
});

test('dokter lain tidak bisa mengubah pemeriksaan', function () {
    [$kunjungan, $antrean, $dokter, $user, $pasien] = setupKunjunganUntukDokter();
    $pemeriksaan = app(PemeriksaanService::class)->mulai($antrean, $dokter, $user);

    // dokter lain
    $poli2 = Poli::factory()->create(['kode' => 'GIG', 'nama' => 'Poli Gigi', 'aktif' => true]);
    $dokter2 = Dokter::factory()->create(['poli_id' => $poli2->id]);
    $peran2 = Peran::create(['nama' => 'dokter_lain']);
    $user2 = User::factory()->create(['dokter_id' => $dokter2->id, 'peran_id' => $peran2->id]);
    $user2->update(['peran_id' => $peran2->id]);
    $menu = buatMenu('erm.pemeriksaan');
    HakAkses::create([
        'peran_id' => $peran2->id,
        'menu_id' => $menu->id,
        'bisa_lihat' => true,
        'bisa_tambah' => true,
        'bisa_ubah' => true,
        'bisa_hapus' => false,
    ]);
    $menuDasbor = buatMenu('dasbor', 'dashboard', 'Dasbor');
    HakAkses::firstOrCreate(
        ['peran_id' => $peran2->id, 'menu_id' => $menuDasbor->id],
        ['bisa_lihat' => true, 'bisa_tambah' => true, 'bisa_ubah' => true, 'bisa_hapus' => true]
    );

    $this->actingAs($user2)
        ->get(route('pemeriksaan.edit', $pemeriksaan))
        ->assertOk()
        ->assertDontSee('Simpan Final')
        ->assertDontSee('Simpan Draf'); // can view, cannot save

    $this->actingAs($user2)
        ->put(route('pemeriksaan.update', $pemeriksaan), ['subjektif' => 'hack', 'aksi' => 'draf'])
        ->assertForbidden();
});

test('autocomplete ICD-10 membatasi hasil maksimal 20', function () {
    for ($i = 0; $i < 25; $i++) {
        Icd10::create(['kode' => 'Z'.str_pad((string) $i, 3, '0', STR_PAD_LEFT), 'nama_diagnosis' => 'Diagnosis '.$i]);
    }

    $user = penggunaDenganIzin(['dasbor', 'erm.pemeriksaan']);
    $respons = $this->actingAs($user)
        ->getJson(route('pemeriksaan.icd10', ['q' => 'Diagnosis']))
        ->assertOk();

    expect(count($respons->json()))->toBeLessThanOrEqual(20);
});

function dataTtvPeriksa(array $ganti = []): array
{
    return $ganti + [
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
    ];
}

test('form ERM memuat TTV, planning, cara pulang, dan tarif tanpa form khusus', function () {
    [$kunjungan, $antrean, $dokter, $user] = setupKunjunganUntukDokter();
    $pemeriksaan = app(PemeriksaanService::class)->mulai($antrean, $dokter, $user);

    $this->actingAs($user)
        ->get(route('pemeriksaan.edit', $pemeriksaan))
        ->assertOk()
        ->assertSee('RR')
        ->assertSee('Gula Darah')
        ->assertSee('Skala Nyeri')
        ->assertSee('Riwayat Lab')
        ->assertSee('Riwayat Radiologi')
        ->assertSee('Riwayat Kesehatan')
        ->assertSee('Cara Pulang')
        ->assertSee('Kontrol Lagi')
        ->assertSee('Tarif Konsultasi')
        ->assertSee('No. Resep Elektronik')
        ->assertDontSee('Detail Penyakit Dalam')
        ->assertDontSee('Odontogram')
        ->assertDontSee('Tindakan Medis');
});

test('riwayat lab pasien tampil di modal ERM', function () {
    [$kunjungan, $antrean, $dokter, $user, $pasien] = setupKunjunganUntukDokter();
    $pemeriksaan = app(PemeriksaanService::class)->mulai($antrean, $dokter, $user);

    $lab = PemeriksaanLab::create(['kode' => 'HGB', 'nama' => 'Hemoglobin', 'tarif' => 50000, 'aktif' => true, 'kategori' => 'lab']);
    $parameter = ParameterLab::create(['nama_parameter' => 'Hemoglobin', 'satuan' => 'g/dL']);
    $lab->parameterLab()->attach($parameter->id, ['urutan' => 1]);
    $kunjunganLama = Kunjungan::factory()->create(['pasien_id' => $pasien->id, 'tanggal_kunjungan' => today()->subDay()]);
    $permintaan = Permintaan::create([
        'no_permintaan' => 'LP-20261101-0001',
        'kunjungan_id' => $kunjunganLama->id,
        'sumber' => 'rujukan',
        'status' => 'selesai',
        'dikunci' => true,
    ]);
    $detail = PermintaanDetail::create(['permintaan_id' => $permintaan->id, 'pemeriksaan_lab_id' => $lab->id, 'tarif' => 50000]);
    Hasil::create([
        'permintaan_detail_id' => $detail->id,
        'parameter_lab_id' => $parameter->id,
        'nilai' => '11.2',
        'satuan' => 'g/dL',
        'nilai_rujukan' => '12 - 16',
        'penanda' => 'rendah',
    ]);

    $this->actingAs($user)
        ->get(route('pemeriksaan.edit', $pemeriksaan))
        ->assertOk()
        ->assertSee('Hemoglobin')
        ->assertSee('11.2');
});

test('riwayat lab menampilkan daftar dan hasil dengan dokter pengirim dan penanda abnormal', function () {
    [$kunjungan, $antrean, $dokter, $user, $pasien] = setupKunjunganUntukDokter();
    $pemeriksaan = app(PemeriksaanService::class)->mulai($antrean, $dokter, $user);

    $lab = PemeriksaanLab::create(['kode' => 'HGB', 'nama' => 'Hemoglobin', 'tarif' => 50000, 'aktif' => true, 'kategori' => 'lab']);
    $paramRendah = ParameterLab::create([
        'nama_parameter' => 'Hematologi Rendah', 'bidang' => 'HEMATOLOGI', 'satuan' => 'g/dL',
        'nilai_rujukan_min' => 12, 'nilai_rujukan_max' => 16,
    ]);
    $paramNormal = ParameterLab::create([
        'nama_parameter' => 'Hematologi Normal', 'bidang' => 'HEMATOLOGI', 'satuan' => 'g/dL',
        'nilai_rujukan_min' => 12, 'nilai_rujukan_max' => 16,
    ]);
    $lab->parameterLab()->attach($paramRendah->id, ['urutan' => 1]);
    $lab->parameterLab()->attach($paramNormal->id, ['urutan' => 2]);
    $paramTanpaHasil = ParameterLab::create([
        'nama_parameter' => 'Tanpa Hasil', 'bidang' => 'HEMATOLOGI', 'satuan' => 'g/dL',
        'nilai_rujukan_min' => 0.5, 'nilai_rujukan_max' => 1.5,
    ]);
    $lab->parameterLab()->attach($paramTanpaHasil->id, ['urutan' => 3]);

    $dokterLab = Dokter::factory()->create(['nama' => 'Dr. Lab Pengunci']);
    $kunjunganLama = Kunjungan::factory()->create(['pasien_id' => $pasien->id, 'tanggal_kunjungan' => today()->subDay()]);
    $pemeriksaanLama = Pemeriksaan::factory()->create([
        'kunjungan_id' => $kunjunganLama->id, 'poli_id' => $pemeriksaan->poli_id, 'dokter_id' => $dokter->id,
    ]);
    $rujukan = RujukanLab::create([
        'pemeriksaan_id' => $pemeriksaanLama->id, 'dokter_id' => $dokter->id, 'catatan_klinis' => null,
    ]);
    $permintaan = Permintaan::create([
        'no_permintaan' => 'LP-PRV-0001',
        'kunjungan_id' => $kunjunganLama->id,
        'sumber' => 'rujukan',
        'rujukan_lab_id' => $rujukan->id,
        'dokter_id' => $dokterLab->id,
        'status' => 'selesai',
        'dikunci' => true,
    ]);
    $detail = PermintaanDetail::create(['permintaan_id' => $permintaan->id, 'pemeriksaan_lab_id' => $lab->id, 'tarif' => 50000]);
    Hasil::create([
        'permintaan_detail_id' => $detail->id, 'parameter_lab_id' => $paramRendah->id,
        'nilai' => '39', 'satuan' => 'g/dL', 'nilai_rujukan' => '12 - 16', 'penanda' => 'tinggi',
    ]);
    Hasil::create([
        'permintaan_detail_id' => $detail->id, 'parameter_lab_id' => $paramNormal->id,
        'nilai' => '13.5', 'satuan' => 'g/dL', 'nilai_rujukan' => '12 - 16', 'penanda' => 'normal',
    ]);

    $respons = $this->actingAs($user)->get(route('pemeriksaan.edit', $pemeriksaan))->assertOk();
    $respons->assertSee('Tgl. Pemeriksaan')
        ->assertSee('LP-PRV-0001')
        ->assertSee($dokter->nama)
        ->assertDontSee('Dr. Lab Pengunci')
        ->assertSee('HEMATOLOGI')
        ->assertSee('id="panel-hasil-lab-'.$permintaan->id.'"', false)
        ->assertSee('data-hasil-target="panel-hasil-lab-'.$permintaan->id.'"', false)
        ->assertSee('data-panel-kembali', false);

    $konten = $respons->getContent();
    expect($konten)->toMatch('/text-danger[^>]*>\s*39/')
        ->and($konten)->toContain('13.5')
        ->and($konten)->not->toMatch('/text-danger[^>]*>\s*13\.5/')
        // parameter tanpa hasil tetap ada barisnya dengan '-'
        ->and($konten)->toMatch('/Tanpa Hasil<\/td>\s*<td class="text-center ?">-<\/td>/')
        // fallback nilai rujukan memakai pembersih nol yang aman (0.5 bukan .5)
        ->and($konten)->toContain('0.5 - 1.5 g/dL');
});

test('simpan final dari form ERM menyimpan cara pulang, TTV, tarif, dan diagnosis', function () {
    [$kunjungan, $antrean, $dokter, $user] = setupKunjunganUntukDokter();
    $dokter->update(['tarif_konsultasi' => 90000]);
    $pemeriksaan = app(PemeriksaanService::class)->mulai($antrean, $dokter, $user);
    $icd10 = Icd10::create(['kode' => 'A00', 'nama_diagnosis' => 'Kolera']);
    $sekunder = Icd10::create(['kode' => 'B00', 'nama_diagnosis' => 'Herpes']);

    $this->actingAs($user)
        ->put(route('pemeriksaan.update', $pemeriksaan), [
            'aksi' => 'final',
            'subjektif' => 'Demam tiga hari',
            'objektif' => 'Faring hiperemis',
            'riwayat_kesehatan' => 'Hipertensi',
            'kode_cara_keluar' => 'dirujuk',
            'diagnosis_icd10' => [$icd10->id, $sekunder->id],
            'diagnosis_primer' => '0',
            'tarif_konsultasi' => '125000',
            'ttv' => dataTtvPeriksa(['nadi' => 95]),
        ])
        ->assertRedirect(route('pemeriksaan.edit', $pemeriksaan));

    $kunjungan->refresh();

    expect($kunjungan->kode_cara_keluar)->toBe('dirujuk')
        ->and($kunjungan->nama_cara_keluar)->toBe('Dirujuk')
        ->and($kunjungan->ttv->nadi)->toBe(95)
        ->and($pemeriksaan->fresh()->riwayat_kesehatan)->toBe('Hipertensi')
        ->and((string) $pemeriksaan->fresh()->tarif_konsultasi)->toBe('125000.00')
        ->and($pemeriksaan->fresh()->diagnosis()->where('jenis', 'primer')->count())->toBe(1)
        ->and($pemeriksaan->fresh()->diagnosis()->where('jenis', 'sekunder')->count())->toBe(1);
});

test('dokter lain tidak bisa memulai pemeriksaan milik dokter terdaftar', function () {
    [$kunjungan, , $dokter, $user] = setupKunjunganUntukDokter();
    $user->update(['dokter_id' => Dokter::factory()->create()->id]);

    $this->actingAs($user)
        ->post(route('pemeriksaan.mulai', $kunjungan))
        ->assertForbidden();

    expect($kunjungan->fresh()->status)->toBe('menunggu')
        ->and(Pemeriksaan::where('kunjungan_id', $kunjungan->id)->count())->toBe(1);
});

test('index hanya menampilkan kunjungan milik dokter login semua status urut terbaru', function () {
    [$kunjunganA, , $dokterA, $userA] = setupKunjunganUntukDokter();
    $userA->peran->update(['nama' => 'dokter']);
    $kunjunganA->update(['status' => 'farmasi', 'no_kunjungan' => 'KJ-AKTIF']);
    // kunjungan dokter lain pada poli yang sama (setup helper membuat poli INT unik per test)
    $dokterB = Dokter::factory()->create(['poli_id' => $kunjunganA->pemeriksaan->first()->poli_id]);
    $userB = penggunaDenganIzin(['dasbor', 'erm.pemeriksaan'], ['dokter_id' => $dokterB->id]);
    $kunjunganB = app(KunjunganService::class)->buatKunjunganPoli(
        Pasien::factory()->create(), Poli::where('kode', 'INT')->firstOrFail(), $dokterB, $userB
    );
    $kunjunganB->update(['no_kunjungan' => 'KJ-MILIK-B']);

    $respons = $this->actingAs($userA)->get(route('pemeriksaan.index'))->assertOk();
    $respons->assertSee('KJ-AKTIF')->assertDontSee('KJ-MILIK-B');

    $kemarin = today()->subDay()->toDateString();
    $this->actingAs($userA)->get(route('pemeriksaan.index', ['tanggal' => $kemarin]))
        ->assertOk()->assertDontSee('KJ-AKTIF');

    $nama = $kunjunganA->pasien->nama_lengkap;
    $responsCari = $this->actingAs($userA)->get(route('pemeriksaan.index', ['cari' => $nama]))->assertOk();
    $responsCari->assertSee('KJ-AKTIF');

    // kombinasi cari + tanggal yang tidak cocok tetap kosong (pencarian dalam batas tanggal)
    $this->actingAs($userA)->get(route('pemeriksaan.index', ['cari' => $nama, 'tanggal' => $kemarin]))
        ->assertOk()->assertDontSee('KJ-AKTIF');

    // pencarian noreg parsial dan NRM parsial
    $this->actingAs($userA)->get(route('pemeriksaan.index', ['cari' => 'KJ-AKTIF']))
        ->assertOk()->assertSee('KJ-AKTIF');
    $nrm = $kunjunganA->pasien->no_rekam_medis;
    if ($nrm) {
        $this->actingAs($userA)->get(route('pemeriksaan.index', ['cari' => $nrm]))
            ->assertOk()->assertSee('KJ-AKTIF');
    }

    // tanggal mustahil jatuh ke hari ini, bukan daftar kosong
    $this->actingAs($userA)->get(route('pemeriksaan.index', ['tanggal' => '2026-02-30']))
        ->assertOk()->assertSee('KJ-AKTIF');
});

test('index mengurutkan dari yang terbaru di paling atas', function () {
    [$kunjunganLama, , $dokter, $user] = setupKunjunganUntukDokter();
    $user->peran->update(['nama' => 'dokter']);
    $kunjunganLama->update(['no_kunjungan' => 'KJ-LAMA', 'waktu_datang' => today()->setTime(8, 0)]);
    $kunjunganBaru = Kunjungan::factory()->create([
        'pasien_id' => $kunjunganLama->pasien_id,
        'no_kunjungan' => 'KJ-BARU',
        'tanggal_kunjungan' => today(),
        'waktu_datang' => today()->setTime(15, 30),
        'status' => 'menunggu',
    ]);
    Pemeriksaan::factory()->create([
        'kunjungan_id' => $kunjunganBaru->id,
        'poli_id' => $kunjunganLama->pemeriksaan->first()->poli_id,
        'dokter_id' => $dokter->id,
    ]);

    $this->actingAs($user)->get(route('pemeriksaan.index'))
        ->assertOk()
        ->assertSeeInOrder(['KJ-BARU', 'KJ-LAMA']);
});

test('index untuk dokter tanpa dokter_id kosong dan admin melihat semua', function () {
    [$kunjungan, , $dokter, $user] = setupKunjunganUntukDokter();
    $kunjungan->update(['no_kunjungan' => 'KJ-ADMINLIHAT']);

    $peranDokterRusak = Peran::create(['nama' => 'dokter']);
    $userRusak = User::factory()->create(['peran_id' => $peranDokterRusak->id, 'dokter_id' => null]);
    HakAkses::create([
        'peran_id' => $peranDokterRusak->id,
        'menu_id' => buatMenu('erm.pemeriksaan')->id,
        'bisa_lihat' => true, 'bisa_tambah' => true, 'bisa_ubah' => true, 'bisa_hapus' => false,
    ]);
    $this->actingAs($userRusak)->get(route('pemeriksaan.index'))->assertOk()
        ->assertSee('tidak tertaut')
        ->assertDontSee('KJ-ADMINLIHAT');

    $peranAdmin = Peran::firstOrCreate(['nama' => 'admin']);
    HakAkses::create([
        'peran_id' => $peranAdmin->id,
        'menu_id' => buatMenu('erm.pemeriksaan')->id,
        'bisa_lihat' => true, 'bisa_tambah' => true, 'bisa_ubah' => true, 'bisa_hapus' => false,
    ]);
    $admin = User::factory()->create(['peran_id' => $peranAdmin->id]);
    $this->actingAs($admin)->get(route('pemeriksaan.index'))->assertOk()
        ->assertSee('KJ-ADMINLIHAT');
});

test('daftar pemeriksaan menampilkan Mulai sebelum dimulai dan Lanjut setelahnya', function () {
    [$kunjungan, $antrean, $dokter, $user] = setupKunjunganUntukDokter();

    $this->actingAs($user)
        ->get(route('pemeriksaan.index'))
        ->assertOk()
        ->assertSee('Mulai');

    app(PemeriksaanService::class)->mulai($antrean, $dokter, $user);

    $this->actingAs($user)
        ->get(route('pemeriksaan.index'))
        ->assertOk()
        ->assertSee('Lanjut');
});

test('form SOAP menampilkan kop, judul poli, dan header kolom tabel', function () {
    [$kunjungan, , $dokter, $user] = setupKunjunganUntukDokter();
    $pemeriksaan = app(PemeriksaanService::class)->mulai($kunjungan->antrean()->latest('id')->firstOrFail(), $dokter, $user);
    HakAkses::create([
        'peran_id' => $user->peran_id,
        'menu_id' => buatMenu('erm.rujukan_lab', 'rujukan-lab.index', 'Rujukan Lab')->id,
        'bisa_lihat' => true,
        'bisa_tambah' => true,
        'bisa_ubah' => false,
        'bisa_hapus' => false,
    ]);

    $this->actingAs($user)->get(route('pemeriksaan.edit', $pemeriksaan))
        ->assertOk()
        ->assertSee('POLI PENYAKIT DALAM')
        ->assertSee('data-logo-placeholder', false)
        ->assertSee('SUBYEKTIF DAN OBYEKTIF')
        ->assertSee('ASESMEN')
        ->assertSee('PLANNING')
        ->assertSee('>+ Laboratorium</button>', false)
        ->assertSee('>+ Radiologi</button>', false)
        ->assertSee('>+ No. Resep Elektronik</button>', false)
        ->assertSee('name="ttv[nadi]"', false)
        ->assertSee('name="ttv[tekanan_darah_sistolik]"', false)
        ->assertSee('name="ttv[tekanan_darah_diastolik]"', false)
        ->assertSee('name="tarif_konsultasi"', false)
        ->assertSee('name="kode_cara_keluar"', false)
        ->assertSee('id="toast-simpan"', false)
        ->assertSee('modal-rujukan-lab form', false)
        ->assertSee('form-resep-modal', false)
        ->assertSee('data-preview="lab"', false)
        ->assertSee('data-preview="resep"', false)
        ->assertSee('id="modal-preview-kunjungan"', false)
        ->assertSee('data-batal-pratinjau', false)
        ->assertSee("addEventListener('reset'", false)
        ->assertSee('cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css', false)
        ->assertSee('cdnjs.cloudflare.com/ajax/libs/jquery/3.7.1/jquery.min.js', false)
        ->assertDontSee('app-wrapper')
        ->assertDontSee('Riwayat Kunjungan Pasien');
});

test('tombol preview lab tampil bila kunjungan sudah punya rujukan lab', function () {
    [$kunjungan, $antrean, $dokter, $user] = setupKunjunganUntukDokter();
    $pemeriksaan = app(PemeriksaanService::class)->mulai($antrean, $dokter, $user);
    Poli::factory()->create(['kode' => 'LAB', 'nama' => 'Poli Lab', 'aktif' => true]);
    // izin rujukan diperlukan agar tombol + dan preview dirender
    HakAkses::create([
        'peran_id' => $user->peran_id,
        'menu_id' => buatMenu('erm.rujukan_lab', 'rujukan-lab.index', 'Rujukan Lab')->id,
        'bisa_lihat' => true, 'bisa_tambah' => true, 'bisa_ubah' => false, 'bisa_hapus' => false,
    ]);
    $lab = PemeriksaanLab::create(['kode' => 'PRV01', 'nama' => 'Darah Lengkap', 'kategori' => 'lab', 'tarif' => 25000, 'aktif' => true]);
    app(RujukanLabService::class)->buat($pemeriksaan, [$lab->id], null, $user);

    $respons = $this->actingAs($user)->get(route('pemeriksaan.edit', $pemeriksaan))->assertOk();
    $konten = $respons->getContent();
    expect($konten)->toContain('data-preview="lab"')
        ->and($konten)->not->toMatch('/d-none[^>]*data-preview="lab"/')
        ->and($konten)->toMatch('/d-none[^>]*data-preview="radiologi"/')
        ->and($konten)->toMatch('/d-none[^>]*data-preview="resep"/');

    // beri juga rujukan radiologi + resep non-batal pada kunjungan ini
    Poli::factory()->create(['kode' => 'RAD', 'nama' => 'Poli Radiologi', 'aktif' => true]);
    $rad = PemeriksaanLab::create(['kode' => 'PRV02', 'nama' => 'Rontgen Thorax', 'kategori' => 'radiologi', 'tarif' => 100000, 'aktif' => true]);
    app(RujukanLabService::class)->buat($pemeriksaan, [$rad->id], null, $user);
    HakAkses::firstOrCreate([
        'peran_id' => $user->peran_id,
        'menu_id' => buatMenu('erm.resep', 'resep.index', 'E-Resep')->id,
    ], [
        'bisa_lihat' => true, 'bisa_tambah' => true, 'bisa_ubah' => false, 'bisa_hapus' => false,
    ]);
    $kategori = KategoriObat::firstOrCreate(['nama' => 'Umum']);
    $satuan = Satuan::firstOrCreate(['nama' => 'tablet']);
    $obat = Obat::create([
        'kode' => 'PRV03', 'nama' => 'Paracetamol', 'kategori_obat_id' => $kategori->id,
        'satuan_id' => $satuan->id, 'golongan' => 'bebas', 'aktif' => true,
    ]);
    app(ResepService::class)->buatDenganItem($pemeriksaan, [[
        'jenis' => 'reguler', 'obat_id' => $obat->id, 'jumlah' => 10,
        'dosis' => 1, 'satuan_dosis' => 'tablet', 'frekuensi' => 3,
        'periode' => 1, 'satuan_periode' => 'hari', 'kode_rute' => 'PO', 'lama_hari' => 5,
    ]], $user);

    $konten2 = $this->actingAs($user)->get(route('pemeriksaan.edit', $pemeriksaan))->assertOk()->getContent();
    expect($konten2)->not->toMatch('/d-none[^>]*data-preview="radiologi"/')
        ->and($konten2)->not->toMatch('/d-none[^>]*data-preview="resep"/');
});

test('tombol tambah resep hilang setelah divalidasi dan modal terisi saat masih diterbitkan', function () {
    [$kunjungan, $antrean, $dokter, $user] = setupKunjunganUntukDokter();
    $pemeriksaan = app(PemeriksaanService::class)->mulai($antrean, $dokter, $user);
    HakAkses::firstOrCreate(
        ['peran_id' => $user->peran_id, 'menu_id' => buatMenu('erm.resep', 'resep.index', 'E-Resep')->id],
        ['bisa_lihat' => true, 'bisa_tambah' => true, 'bisa_ubah' => false, 'bisa_hapus' => false],
    );
    $kategori = KategoriObat::firstOrCreate(['nama' => 'Umum']);
    $satuan = Satuan::firstOrCreate(['nama' => 'tablet']);
    $obat = Obat::create([
        'kode' => 'SATU01', 'nama' => 'Amoxicillin', 'kategori_obat_id' => $kategori->id,
        'satuan_id' => $satuan->id, 'golongan' => 'keras', 'aktif' => true,
    ]);
    $resep = app(ResepService::class)->buatDenganItem($pemeriksaan, [[
        'jenis' => 'reguler', 'obat_id' => $obat->id, 'jumlah' => 10,
        'dosis' => 1, 'satuan_dosis' => 'tablet', 'frekuensi' => 3,
        'periode' => 1, 'satuan_periode' => 'hari', 'kode_rute' => 'PO', 'lama_hari' => 5,
    ]], $user);

    // masih diterbitkan: tombol + tampil dan baris obat resep ada sebagai hidden input items[0]
    $konten = $this->actingAs($user)->get(route('pemeriksaan.edit', $pemeriksaan))->assertOk()->getContent();
    expect($konten)->toContain('+ No. Resep Elektronik')
        ->and($konten)->toContain('name="items[0][obat_id]" value="'.$obat->id.'"')
        ->and($konten)->toContain('name="items[0][jumlah]" value="10"');

    // sudah divalidasi: tombol + hilang, preview tetap terlihat (bukan d-none)
    $resep->update(['status' => 'divalidasi']);
    $konten2 = $this->actingAs($user)->get(route('pemeriksaan.edit', $pemeriksaan))->assertOk()->getContent();
    expect($konten2)->not->toContain('+ No. Resep Elektronik')
        ->and($konten2)->not->toMatch('/d-none[^>]*data-preview="resep"/');
});

test('blok tanda tangan dokter menampilkan barcode setelah simpan final', function () {
    [$kunjungan, $antrean, $dokter, $user] = setupKunjunganUntukDokter();
    $pemeriksaan = app(PemeriksaanService::class)->mulai($antrean, $dokter, $user);
    $icd10 = Icd10::create(['kode' => 'A00', 'nama_diagnosis' => 'Kolera']);

    $this->actingAs($user)->get(route('pemeriksaan.edit', $pemeriksaan))
        ->assertOk()
        ->assertSee('Dokter Penanggung Jawab Pelayanan,')
        ->assertDontSee('data-barcode', false);

    $this->actingAs($user)->followingRedirects()
        ->put(route('pemeriksaan.update', $pemeriksaan), [
            'aksi' => 'final',
            'kode_cara_keluar' => 'pulang',
            'diagnosis_icd10' => [$icd10->id],
            'diagnosis_primer' => '0',
        ])
        ->assertOk()
        ->assertSee('Pemeriksaan berhasil disimpan final.');

    $this->actingAs($user)->get(route('pemeriksaan.edit', $pemeriksaan))
        ->assertOk()
        ->assertSee('data-barcode', false)
        ->assertSee('PRM-'.$pemeriksaan->id)
        ->assertSee($dokter->nama);
});
