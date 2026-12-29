<?php

use App\Models\Billing\TagihanDetail;
use App\Models\Erm\Pemeriksaan;
use App\Models\Erm\RujukanLab;
use App\Models\Lab\Hasil;
use App\Models\Lab\Spesimen;
use App\Models\Master\Dokter;
use App\Models\Master\ParameterLab;
use App\Models\Master\Pasien;
use App\Models\Master\PemeriksaanLab;
use App\Models\Master\Poli;
use App\Models\Master\Radiologi as MasterRadiologi;
use App\Models\Registrasi\Antrean;
use App\Models\Registrasi\Kunjungan;
use App\Models\Sys\HakAkses;
use App\Models\Sys\Peran;
use App\Models\User;
use App\Services\Billing\TagihanService;
use App\Services\Erm\PemeriksaanService;
use App\Services\Erm\RujukanLabService;
use App\Services\Registrasi\AntreanService;
use App\Services\Registrasi\KunjunganService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
});

function setupErmUntukRujukanUi(): array
{
    $poli = Poli::factory()->create(['kode' => 'INT', 'nama' => 'Poli Penyakit Dalam', 'aktif' => true]);
    Poli::factory()->create(['kode' => 'LAB', 'nama' => 'Poli Lab', 'aktif' => true]);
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

    PemeriksaanLab::create(['kode' => 'LAB01', 'nama' => 'Darah Lengkap', 'kategori' => 'lab', 'tarif' => 25000, 'aktif' => true]);
    PemeriksaanLab::create(['kode' => 'RAD01', 'nama' => 'Rontgen Thorax', 'kategori' => 'radiologi', 'tarif' => 100000, 'aktif' => true]);
    MasterRadiologi::create(['kode' => 'RAD01', 'nama' => 'Rontgen Thorax', 'bidang' => 'XRAY', 'harga_umum' => 100000, 'aktif' => true]);

    return [$pemeriksaan, $user, $dokter];
}

test('ERM menampilkan dua modal rujukan tanpa kelas dan ruangan', function () {
    [$pemeriksaan, $user] = setupErmUntukRujukanUi();

    $this->actingAs($user)
        ->get(route('pemeriksaan.edit', $pemeriksaan))
        ->assertOk()
        ->assertSee('id="modal-rujukan-lab"', false)
        ->assertSee('id="modal-rujukan-radiologi"', false)
        ->assertSeeInOrder(['id="modal-rujukan-lab"', 'Darah Lengkap', 'id="modal-rujukan-radiologi"', 'Rontgen Thorax'], false)
        ->assertSee($pemeriksaan->kunjungan->pasien->nama_lengkap)
        ->assertSee($pemeriksaan->dokter->nama)
        ->assertDontSee('Kelas')
        ->assertDontSee('Ruangan');
});

test('store rujukan dari modal menyimpan catatan dan kembali ke ERM', function () {
    [$pemeriksaan, $user] = setupErmUntukRujukanUi();
    $lab = PemeriksaanLab::where('kategori', 'lab')->firstOrFail();

    $this->actingAs($user)->post(route('rujukan-lab.store'), [
        'pemeriksaan_id' => $pemeriksaan->id,
        'pemeriksaan_lab_ids' => [$lab->id],
        'catatan' => 'Cek fungsi hati',
        'asal' => 'erm',
    ])->assertRedirect(route('pemeriksaan.edit', $pemeriksaan));

    expect(RujukanLab::firstOrFail()->catatan_klinis)->toBe('Cek fungsi hati');
});

test('rujukan lab via AJAX membalas JSON 201 dan tanpa item membalas 422', function () {
    [$pemeriksaan, $user] = setupErmUntukRujukanUi();
    $lab = PemeriksaanLab::where('kategori', 'lab')->firstOrFail();

    $this->actingAs($user)
        ->postJson(route('rujukan-lab.store'), [
            'pemeriksaan_id' => $pemeriksaan->id,
            'pemeriksaan_lab_ids' => [$lab->id],
            'asal' => 'erm',
        ])
        ->assertCreated()
        ->assertJsonPath('pesan', 'Rujukan lab dibuat.')
        ->assertJsonStructure(['pesan', 'id'])
        ->assertJsonPath('id', RujukanLab::firstOrFail()->id);

    $this->actingAs($user)
        ->postJson(route('rujukan-lab.store'), [
            'pemeriksaan_id' => $pemeriksaan->id,
            'pemeriksaan_lab_ids' => [],
            'asal' => 'erm',
        ])
        ->assertUnprocessable();
});

test('dokter dapat membatalkan rujukan yang masih menunggu lalu membuat rujukan baru', function () {
    [$pemeriksaan, $user] = setupErmUntukRujukanUi();
    $lab = PemeriksaanLab::where('kategori', 'lab')->firstOrFail();
    $rujukan = app(RujukanLabService::class)->buat($pemeriksaan, [$lab->id], null, $user);
    $permintaan = $rujukan->permintaan()->firstOrFail();

    $this->actingAs($user)->postJson(route('rujukan-lab.batalkan', $rujukan), ['alasan' => 'Salah pilih item'])
        ->assertOk()
        ->assertJsonPath('pesan', 'Rujukan dibatalkan.')
        ->assertJsonPath('id', $rujukan->id);

    expect($permintaan->fresh()->status)->toBe('batal')
        ->and($permintaan->antrean_id === null || Antrean::find($permintaan->antrean_id)?->status === 'selesai')->toBeTrue();

    $pengganti = app(RujukanLabService::class)->buat($pemeriksaan, [$lab->id], null, $user);
    expect($pengganti->id)->not->toBe($rujukan->id);
});

test('pembatalan ditolak bila permintaan sudah diproses, ada hasil, ada spesimen, atau sudah batal', function () {
    [$pemeriksaan, $user] = setupErmUntukRujukanUi();
    $lab = PemeriksaanLab::where('kategori', 'lab')->firstOrFail();
    $layanan = app(RujukanLabService::class);

    $diproses = $layanan->buat($pemeriksaan, [$lab->id], null, $user);
    $diproses->permintaan()->firstOrFail()->update(['status' => 'diproses']);
    $this->actingAs($user)->postJson(route('rujukan-lab.batalkan', $diproses), ['alasan' => 'x'])->assertStatus(422);

    $sudahBatal = $layanan->buat($pemeriksaan, [$lab->id], null, $user);
    $layanan->batalkan($sudahBatal, 'Uji batal', $user);
    expect(fn () => $layanan->batalkan($sudahBatal, 'Lagi', $user))->toThrow(InvalidArgumentException::class);

    $denganHasil = $layanan->buat($pemeriksaan, [$lab->id], null, $user);
    $permintaan = $denganHasil->permintaan()->firstOrFail();
    $detail = $permintaan->permintaanDetail()->firstOrFail();
    $parameter = ParameterLab::create(['nama_parameter' => 'Uji Hasil']);
    Hasil::create([
        'permintaan_detail_id' => $detail->id,
        'parameter_lab_id' => $parameter->id,
        'nilai' => '1',
        'diinput_oleh' => $user->id,
    ]);
    expect(fn () => $layanan->batalkan($denganHasil, 'Uji', $user))->toThrow(InvalidArgumentException::class);

    $denganSpesimen = $layanan->buat($pemeriksaan, [$lab->id], null, $user);
    $permintaanSpesimen = $denganSpesimen->permintaan()->firstOrFail();
    Spesimen::create([
        'permintaan_id' => $permintaanSpesimen->id,
        'kode_spesimen' => '119297000',
        'nama_spesimen' => 'Blood specimen',
        'status' => 'diambil',
        'waktu_pengambilan' => now(),
    ]);
    expect(fn () => $layanan->batalkan($denganSpesimen, 'Uji', $user))->toThrow(InvalidArgumentException::class);
});

test('pembatalan oleh dokter lain dan tanpa izin ubah ditolak', function () {
    [$pemeriksaan, $user, $dokter] = setupErmUntukRujukanUi();
    $lab = PemeriksaanLab::where('kategori', 'lab')->firstOrFail();
    $rujukan = app(RujukanLabService::class)->buat($pemeriksaan, [$lab->id], null, $user);

    $dokterLain = Dokter::factory()->create();
    $userLain = penggunaDenganIzin(['dasbor', 'erm.rujukan_lab'], ['dokter_id' => $dokterLain->id]);
    $this->actingAs($userLain)->postJson(route('rujukan-lab.batalkan', $rujukan), ['alasan' => 'Uji'])
        ->assertForbidden();

    $peranLihatTambah = Peran::create(['nama' => 'dokter_lt']);
    HakAkses::create([
        'peran_id' => $peranLihatTambah->id,
        'menu_id' => buatMenu('erm.rujukan_lab', 'rujukan-lab.index', 'Rujukan Lab')->id,
        'bisa_lihat' => true, 'bisa_tambah' => true, 'bisa_ubah' => false, 'bisa_hapus' => false,
    ]);
    $userLt = User::factory()->create(['peran_id' => $peranLihatTambah->id, 'dokter_id' => $dokter->id]);
    $this->actingAs($userLt)->postJson(route('rujukan-lab.batalkan', $rujukan), ['alasan' => 'Uji'])
        ->assertForbidden();

    expect($rujukan->permintaan()->firstOrFail()->fresh()->status)->toBe('menunggu');
});

test('permintaan batal tidak menyusun baris tagihan lab', function () {
    [$pemeriksaan, $user] = setupErmUntukRujukanUi();
    $lab = PemeriksaanLab::where('kategori', 'lab')->firstOrFail();
    $rujukan = app(RujukanLabService::class)->buat($pemeriksaan, [$lab->id], null, $user);
    app(RujukanLabService::class)->batalkan($rujukan, 'Salah pilih', $user);

    app(TagihanService::class)->susunLab($pemeriksaan->kunjungan);

    expect(TagihanDetail::where('komponen', 'lab')->count())->toBe(0);
});

test('rujukan baru ditolak bila pemeriksaan sudah terkunci', function () {
    [$pemeriksaan, $user] = setupErmUntukRujukanUi();
    $pemeriksaan->update(['dikunci' => true, 'dikunci_pada' => now()]);
    $lab = PemeriksaanLab::where('kategori', 'lab')->firstOrFail();

    expect(fn () => app(RujukanLabService::class)->buat($pemeriksaan, [$lab->id], null, $user))
        ->toThrow(InvalidArgumentException::class, 'Pemeriksaan sudah dikunci');

    $this->actingAs($user)->postJson(route('rujukan-lab.store'), [
        'pemeriksaan_id' => $pemeriksaan->id,
        'pemeriksaan_lab_ids' => [$lab->id],
        'asal' => 'erm',
    ])->assertForbidden();

    expect(RujukanLab::where('pemeriksaan_id', $pemeriksaan->id)->count())->toBe(0);
});

test('pratinjau lab hanya menampilkan rujukan kunjungan ini sesuai kategori', function () {
    [$pemeriksaan, $user] = setupErmUntukRujukanUi();
    $lab = PemeriksaanLab::where('kategori', 'lab')->firstOrFail();
    $rad = PemeriksaanLab::where('kategori', 'radiologi')->firstOrFail();
    app(RujukanLabService::class)->buat($pemeriksaan, [$lab->id], 'Puasa dulu', $user);

    // kunjungan lain dengan lab + radiologi: tidak boleh ikut ter-preview di sini
    $pemeriksaanLain = Pemeriksaan::factory()->create([
        'kunjungan_id' => Kunjungan::factory()->create(['pasien_id' => $pemeriksaan->kunjungan->pasien_id])->id,
        'poli_id' => $pemeriksaan->poli_id,
        'dokter_id' => $pemeriksaan->dokter_id,
    ]);
    app(RujukanLabService::class)->buat($pemeriksaanLain, [$lab->id, $rad->id], 'Kunjungan lain', $user);

    $respons = $this->actingAs($user)->getJson(route('rujukan-lab.pratinjau', $pemeriksaan).'?kategori=lab')
        ->assertOk()
        ->assertJsonPath('data.0.items.0.kode', $lab->kode)
        ->assertJsonPath('data.0.catatan', 'Puasa dulu')
        ->assertDontSee($rad->kode)
        ->assertDontSee('Kunjungan lain');
    expect($respons->json('data'))->toHaveCount(1);

    $this->actingAs($user)->getJson(route('rujukan-lab.pratinjau', $pemeriksaan).'?kategori=radiologi')
        ->assertOk()
        ->assertJsonPath('data', []);

    $this->actingAs($user)->getJson(route('rujukan-lab.pratinjau', $pemeriksaan).'?kategori=aneh')
        ->assertUnprocessable();

    // flag batal: rujukan menunggu bisa dibatalkan, yang diproses tidak, yang batal tidak tampil
    $respons = $this->actingAs($user)->getJson(route('rujukan-lab.pratinjau', $pemeriksaan).'?kategori=lab')->assertOk();
    expect($respons->json('data.0.status'))->toBe('menunggu')
        ->and($respons->json('data.0.bisa_dibatalkan'))->toBeTrue();

    $diproses = app(RujukanLabService::class)->buat($pemeriksaan, [$lab->id], null, $user);
    $diproses->permintaan()->firstOrFail()->update(['status' => 'diproses']);
    $respons = $this->actingAs($user)->getJson(route('rujukan-lab.pratinjau', $pemeriksaan).'?kategori=lab')->assertOk();
    $barisDiproses = collect($respons->json('data'))->firstWhere('id', $diproses->id);
    expect($barisDiproses['status'])->toBe('diproses')
        ->and($barisDiproses['bisa_dibatalkan'])->toBeFalse();

    $dibatalkan = app(RujukanLabService::class)->buat($pemeriksaan, [$lab->id], null, $user);
    app(RujukanLabService::class)->batalkan($dibatalkan, 'Salah pilih', $user);
    $respons = $this->actingAs($user)->getJson(route('rujukan-lab.pratinjau', $pemeriksaan).'?kategori=lab')->assertOk();
    expect(collect($respons->json('data'))->pluck('id'))->not->toContain($dibatalkan->id);
});

test('pratinjau lab tanpa izin lihat ditolak', function () {
    [$pemeriksaan] = setupErmUntukRujukanUi();
    $user = penggunaDenganIzin(['dasbor', 'erm.pemeriksaan']);

    $this->actingAs($user)->getJson(route('rujukan-lab.pratinjau', $pemeriksaan))
        ->assertForbidden();
});

test('pengguna tanpa izin rujukan lab tidak melihat tombol modal', function () {
    [$pemeriksaan, , $dokter] = setupErmUntukRujukanUi();
    $user = penggunaDenganIzin(['dasbor', 'erm.pemeriksaan'], ['dokter_id' => $dokter->id]);

    $this->actingAs($user)
        ->get(route('pemeriksaan.edit', $pemeriksaan))
        ->assertOk()
        ->assertDontSee('id="modal-rujukan-lab"', false)
        ->assertDontSee('id="modal-rujukan-radiologi"', false);
});

test('dokter lain tidak dapat mengirim rujukan pemeriksaan orang lain', function () {
    [$pemeriksaan] = setupErmUntukRujukanUi();
    $lab = PemeriksaanLab::where('kategori', 'lab')->firstOrFail();
    $dokterLain = Dokter::factory()->create();
    $userLain = penggunaDenganIzin(['dasbor', 'erm.rujukan_lab'], ['dokter_id' => $dokterLain->id]);

    $this->actingAs($userLain)->post(route('rujukan-lab.store'), [
        'pemeriksaan_id' => $pemeriksaan->id,
        'pemeriksaan_lab_ids' => [$lab->id],
        'asal' => 'erm',
    ])->assertForbidden();

    expect(RujukanLab::count())->toBe(0);
});

test('rujukan ditolak pada pemeriksaan terkunci', function () {
    [$pemeriksaan, $user] = setupErmUntukRujukanUi();
    $lab = PemeriksaanLab::where('kategori', 'lab')->firstOrFail();
    $pemeriksaan->update(['dikunci' => true]);

    $this->actingAs($user)->post(route('rujukan-lab.store'), [
        'pemeriksaan_id' => $pemeriksaan->id,
        'pemeriksaan_lab_ids' => [$lab->id],
        'asal' => 'erm',
    ])->assertForbidden();

    expect(RujukanLab::count())->toBe(0);
});

test('modal rujukan memulihkan input setelah validasi gagal', function () {
    [$pemeriksaan, $user] = setupErmUntukRujukanUi();

    $this->followingRedirects()->from(route('pemeriksaan.edit', $pemeriksaan))->actingAs($user)->post(route('rujukan-lab.store'), [
        'pemeriksaan_id' => $pemeriksaan->id,
        'pemeriksaan_lab_ids' => [],
        'catatan' => 'Cek fungsi hati',
        'asal' => 'erm',
        'modal' => 'modal-rujukan-lab',
    ])->assertOk()
        ->assertSee('id="modal-rujukan-lab"', false)
        ->assertSee('Cek fungsi hati');
});
