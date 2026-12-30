<?php

use App\Events\LabDikunci;
use App\Events\SpesimenDiambil;
use App\Models\Billing\Pembayaran;
use App\Models\Billing\Tagihan;
use App\Models\Lab\Hasil;
use App\Models\Lab\Permintaan;
use App\Models\Lab\PermintaanDetail;
use App\Models\Master\Dokter;
use App\Models\Master\MetodeBayar;
use App\Models\Master\ParameterLab;
use App\Models\Master\Pasien;
use App\Models\Master\PemeriksaanLab;
use App\Models\Master\Poli;
use App\Models\Master\Snomed;
use App\Models\Sys\Pengaturan;
use App\Models\User;
use App\Services\Erm\Exceptions\DataTerkunciException;
use App\Services\Erm\PemeriksaanService;
use App\Services\Erm\RujukanLabService;
use App\Services\Lab\LabService;
use App\Services\Lab\NomorLabService;
use App\Services\Lab\SpesimenService;
use App\Services\Registrasi\AntreanService;
use App\Services\Registrasi\KunjunganService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
});

function setupPermintaanLabSmoke(): array
{
    $poli = Poli::factory()->create(['kode' => 'INT', 'nama' => 'Poli PD', 'aktif' => true]);
    $poliLab = Poli::factory()->create(['kode' => 'LAB', 'nama' => 'Poli Lab', 'aktif' => true]);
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

    $lab = PemeriksaanLab::create(['kode' => 'HMT', 'nama' => 'Hematologi', 'tarif' => 30000, 'aktif' => true]);
    $parameter = ParameterLab::create(['nama_parameter' => 'Hemoglobin', 'satuan' => 'g/dL', 'nilai_rujukan_min' => 12, 'nilai_rujukan_max' => 16]);
    $lab->parameterLab()->attach($parameter->id, ['urutan' => 0]);

    app(RujukanLabService::class)->buat($pemeriksaan, [$lab->id], null, $user);

    $permintaan = Permintaan::first();

    return [$permintaan, $user, $lab];
}

test('NomorLabService berurutan dan reset harian', function () {
    $layanan = app(NomorLabService::class);
    $tanggal = now()->format('Ymd');

    expect($layanan->berikut())->toBe("LP-{$tanggal}-0001")
        ->and($layanan->berikut())->toBe("LP-{$tanggal}-0002");

    Pengaturan::where('kunci', 'no_permintaan_lab_terakhir')
        ->update(['nilai' => now()->subDay()->format('Ymd').':0042']);

    expect($layanan->berikut())->toBe("LP-{$tanggal}-0001");
});

test('tentukanPenanda kasus', function () {
    expect(LabService::tentukanPenanda(14, 12, 16))->toBe('normal')
        ->and(LabService::tentukanPenanda(10, 12, 16))->toBe('rendah')
        ->and(LabService::tentukanPenanda(20, 12, 16))->toBe('tinggi')
        ->and(LabService::tentukanPenanda(12, 12, 16))->toBe('normal')
        ->and(LabService::tentukanPenanda(16, 12, 16))->toBe('normal')
        ->and(LabService::tentukanPenanda('abc', 12, 16))->toBeNull();
});

test('penanda perempuan memakai rentang perempuan dan snapshot rujukannya', function () {
    [$permintaan, $user, $lab] = setupPermintaanLabSmoke();
    $detail = $permintaan->permintaanDetail()->first();
    $param = $lab->parameterLab()->first();
    $param->update([
        'nilai_rujukan_min' => 13.4,
        'nilai_rujukan_max' => 17.7,
        'nilai_rujukan_min_perempuan' => 11.4,
        'nilai_rujukan_max_perempuan' => 15.1,
    ]);
    Pasien::whereKey($permintaan->kunjungan->pasien_id)->update(['jenis_kelamin' => 'P']);

    $spesimen = app(SpesimenService::class)->catatSpesimen($permintaan, ['kode_spesimen' => 'X', 'nama_spesimen' => 'X', 'status' => 'diterima'], $user);
    app(SpesimenService::class)->tautkan($detail, $spesimen);

    $hasil = app(LabService::class)->simpanHasil($detail, [
        'parameter_lab_id' => $param->id,
        'nilai' => '12.0',
    ], $user);

    expect($hasil->penanda)->toBe('normal')
        ->and($hasil->nilai_rujukan)->toContain('11.400');
});

test('mulaiProses set status diproses dan antrean dilayani dengan waktu panggil', function () {
    [$permintaan, $user] = setupPermintaanLabSmoke();
    $p = app(LabService::class)->mulaiProses($permintaan, $user);

    expect($p->status)->toBe('diproses')
        ->and($p->antrean->status)->toBe('dilayani')
        ->and($p->antrean->waktu_panggil)->not->toBeNull();
});

test('ubahDokter mengganti dokter lab dan mencatat aktivitas', function () {
    [$permintaan, $user] = setupPermintaanLabSmoke();
    $dokterBaru = Dokter::factory()->create();

    $hasil = app(LabService::class)->ubahDokter($permintaan, $dokterBaru, $user);

    expect($hasil->dokter_id)->toBe($dokterBaru->id);

    $this->assertDatabaseHas('sys_log_aktivitas', [
        'pengguna_id' => $user->id,
        'aksi' => 'ubah_dokter_lab',
        'nama_tabel' => 'lab_permintaan',
        'data_id' => $permintaan->id,
    ]);
});

test('ubahDokter ditolak bila permintaan sudah dikunci', function () {
    [$permintaan, $user] = setupPermintaanLabSmoke();
    $dokterBaru = Dokter::factory()->create();
    $permintaan->update(['dikunci' => true]);

    expect(fn () => app(LabService::class)->ubahDokter($permintaan, $dokterBaru, $user))
        ->toThrow(DataTerkunciException::class)
        ->and($permintaan->fresh()->dokter_id)->toBeNull();
});

test('simpanHasil snapshot dan penanda; ditolak jika spesimen belum diterima', function () {
    [$permintaan, $user, $lab] = setupPermintaanLabSmoke();
    $detail = $permintaan->permintaanDetail()->first();
    $param = $lab->parameterLab()->first();

    // link specimen not received
    $spesimen = app(SpesimenService::class)->catatSpesimen($permintaan, [
        'kode_spesimen' => 'X',
        'nama_spesimen' => 'X',
        'status' => 'diambil',
    ], $user);
    app(SpesimenService::class)->tautkan($detail, $spesimen);

    expect(fn () => app(LabService::class)->simpanHasil($detail, [
        'parameter_lab_id' => $param->id,
        'nilai' => '14',
    ], $user))->toThrow(InvalidArgumentException::class);

    // set received
    app(SpesimenService::class)->ubahStatus($spesimen, 'diterima', null, $user);

    $hasil = app(LabService::class)->simpanHasil($detail, [
        'parameter_lab_id' => $param->id,
        'nilai' => '14',
    ], $user);

    expect($hasil)->toBeInstanceOf(Hasil::class)
        ->and($hasil->satuan)->toBe('g/dL')
        ->and($hasil->penanda)->toBe('normal');
});

test('simpanHasil ditolak bila detail belum memiliki spesimen', function () {
    [$permintaan, $user, $lab] = setupPermintaanLabSmoke();
    $detail = $permintaan->permintaanDetail()->first();
    $param = $lab->parameterLab()->first();

    expect(fn () => app(LabService::class)->simpanHasil($detail, [
        'parameter_lab_id' => $param->id,
        'nilai' => '14',
    ], $user))->toThrow(InvalidArgumentException::class);

    $this->assertDatabaseMissing('lab_hasil', ['permintaan_detail_id' => $detail->id]);
});

test('spesimen ditolak wajib catatan; event spesimen terpancar', function () {
    [$permintaan, $user] = setupPermintaanLabSmoke();

    Event::fake([SpesimenDiambil::class]);

    $spesimen = app(SpesimenService::class)->catatSpesimen($permintaan, [
        'kode_spesimen' => 'X',
        'nama_spesimen' => 'X',
    ], $user);

    Event::assertDispatched(SpesimenDiambil::class);

    expect(fn () => app(SpesimenService::class)->ubahStatus($spesimen, 'ditolak', null, $user))
        ->toThrow(InvalidArgumentException::class);
});

test('catat spesimen dengan detail_ids menautkan detail sebelum event', function () {
    [$permintaan, $user] = setupPermintaanLabSmoke();
    $detail = $permintaan->permintaanDetail()->first();

    Event::fake([SpesimenDiambil::class]);

    $spesimen = app(SpesimenService::class)->catatSpesimen($permintaan, [
        'kode_spesimen' => 'X',
        'nama_spesimen' => 'X',
        'detail_ids' => [$detail->id],
    ], $user);

    expect($spesimen->permintaanDetail()->count())->toBe(1)
        ->and($detail->fresh()->spesimen_id)->toBe($spesimen->id);

    Event::assertDispatched(SpesimenDiambil::class);
});

test('catat spesimen tanpa kode dan nama memakai spesimen dari panel pertama', function () {
    [$permintaan, $user, $lab] = setupPermintaanLabSmoke();
    $lab->update(['kode_spesimen' => '119297000', 'nama_spesimen' => 'Blood specimen']);

    $spesimen = app(SpesimenService::class)->catatSpesimen($permintaan, ['status' => 'diambil'], $user);

    expect($spesimen->kode_spesimen)->toBe('119297000')
        ->and($spesimen->nama_spesimen)->toBe('Blood specimen');
});

test('catat spesimen tanpa nama memakai term SNOMED dari kode terpilih', function () {
    [$permintaan, $user, $lab] = setupPermintaanLabSmoke();
    $lab->update(['kode_spesimen' => '119297000', 'nama_spesimen' => 'Blood specimen']);
    Snomed::create(['concept_id' => '122575003', 'term' => 'Urine specimen']);

    $spesimen = app(SpesimenService::class)->catatSpesimen($permintaan, [
        'kode_spesimen' => '122575003',
        'status' => 'diambil',
    ], $user);

    expect($spesimen->kode_spesimen)->toBe('122575003')
        ->and($spesimen->nama_spesimen)->toBe('Urine specimen');
});

test('kunci tanpa hasil ditolak; setelah kunci terkunci; event lab dikunci', function () {
    [$permintaan, $user, $lab] = setupPermintaanLabSmoke();
    $detail = $permintaan->permintaanDetail()->first();
    $param = $lab->parameterLab()->first();

    $permintaan->update(['dokter_id' => Dokter::first()->id]);
    app(LabService::class)->mulaiProses($permintaan, $user);

    // create specimen received
    $spesimen = app(SpesimenService::class)->catatSpesimen($permintaan, ['kode_spesimen' => 'X', 'nama_spesimen' => 'X', 'status' => 'diterima'], $user);
    app(SpesimenService::class)->tautkan($detail, $spesimen);

    // no hasil yet
    expect(fn () => app(LabService::class)->kunci($permintaan, $user))
        ->toThrow(InvalidArgumentException::class);

    // save result
    app(LabService::class)->simpanHasil($detail, ['parameter_lab_id' => $param->id, 'nilai' => '14'], $user);

    Event::fake([LabDikunci::class]);

    $locked = app(LabService::class)->kunci($permintaan, $user);

    $tagihan = Tagihan::where('kunjungan_id', $permintaan->kunjungan_id)->where('jenis', 'lab')->first();

    expect($locked->dikunci)->toBeTrue()
        ->and($permintaan->fresh()->status)->toBe('selesai')
        ->and($tagihan)->not->toBeNull()
        ->and($tagihan->tagihanDetail()->count())->toBe(1)
        ->and((string) $tagihan->tagihanDetail()->first()->harga_satuan)->toBe('30000.00')
        ->and($permintaan->kunjungan->fresh()->status)->toBe('lab');

    $this->assertDatabaseHas('sts_sinkronisasi', [
        'jenis_resource' => 'ServiceRequest',
        'aksi' => 'PUT',
        'referensi_tabel' => 'lab_permintaan_detail',
        'referensi_id' => $detail->id,
    ]);

    // attempt change rejected
    expect(fn () => app(LabService::class)->simpanHasil($detail, ['parameter_lab_id' => $param->id, 'nilai' => '15'], $user))
        ->toThrow(DataTerkunciException::class);

    Event::assertDispatched(LabDikunci::class);
});

function tautkanSpesimenDiterimaSmoke(Permintaan $permintaan, PermintaanDetail $detail, User $user): void
{
    $spesimen = app(SpesimenService::class)->catatSpesimen($permintaan, ['kode_spesimen' => 'X', 'nama_spesimen' => 'X', 'status' => 'diterima'], $user);
    app(SpesimenService::class)->tautkan($detail, $spesimen);
}

test('kunci ditolak bila status masih menunggu', function () {
    [$permintaan, $user, $lab] = setupPermintaanLabSmoke();
    $detail = $permintaan->permintaanDetail()->first();
    $param = $lab->parameterLab()->first();

    $permintaan->update(['dokter_id' => Dokter::first()->id]);
    tautkanSpesimenDiterimaSmoke($permintaan, $detail, $user);
    app(LabService::class)->simpanHasil($detail, ['parameter_lab_id' => $param->id, 'nilai' => '14'], $user);

    expect(fn () => app(LabService::class)->kunci($permintaan, $user))
        ->toThrow(InvalidArgumentException::class)
        ->and($permintaan->fresh()->dikunci)->toBeFalse();
});

test('kunci ditolak bila ada parameter panel yang belum ada hasilnya', function () {
    [$permintaan, $user, $lab] = setupPermintaanLabSmoke();
    $detail = $permintaan->permintaanDetail()->first();
    $param = $lab->parameterLab()->first();

    $paramKedua = ParameterLab::create(['nama_parameter' => 'Leukosit', 'satuan' => 'rb/µL', 'nilai_rujukan_min' => 4000, 'nilai_rujukan_max' => 10000]);
    $lab->parameterLab()->attach($paramKedua->id, ['urutan' => 1]);

    $permintaan->update(['dokter_id' => Dokter::first()->id]);
    app(LabService::class)->mulaiProses($permintaan, $user);
    tautkanSpesimenDiterimaSmoke($permintaan, $detail, $user);
    app(LabService::class)->simpanHasil($detail, ['parameter_lab_id' => $param->id, 'nilai' => '14'], $user);

    expect(fn () => app(LabService::class)->kunci($permintaan, $user))
        ->toThrow(InvalidArgumentException::class)
        ->and($permintaan->fresh()->dikunci)->toBeFalse()
        ->and($permintaan->fresh()->status)->toBe('diproses');
});

test('kunci tanpa pengguna ditolak dan tagihan tidak terbentuk', function () {
    [$permintaan, $user, $lab] = setupPermintaanLabSmoke();
    $detail = $permintaan->permintaanDetail()->first();
    $param = $lab->parameterLab()->first();

    $permintaan->update(['dokter_id' => Dokter::first()->id]);
    app(LabService::class)->mulaiProses($permintaan, $user);
    tautkanSpesimenDiterimaSmoke($permintaan, $detail, $user);
    app(LabService::class)->simpanHasil($detail, ['parameter_lab_id' => $param->id, 'nilai' => '14'], $user);

    expect(fn () => app(LabService::class)->kunci($permintaan))
        ->toThrow(InvalidArgumentException::class)
        ->and($permintaan->fresh()->dikunci)->toBeFalse()
        ->and(Tagihan::where('kunjungan_id', $permintaan->kunjungan_id)->where('jenis', 'lab')->first())->toBeNull();
});

test('mulaiProses ditolak untuk permintaan batal', function () {
    [$permintaan, $user] = setupPermintaanLabSmoke();
    $permintaan->update(['status' => 'batal']);

    expect(fn () => app(LabService::class)->mulaiProses($permintaan, $user))
        ->toThrow(InvalidArgumentException::class)
        ->and($permintaan->fresh()->status)->toBe('batal');
});

test('kunci lab kedua tetap bisa setelah pembayaran parsial tagihan pertama', function () {
    [$permintaan, $user, $lab] = setupPermintaanLabSmoke();
    $dokter = Dokter::firstOrFail();
    $permintaan->update(['dokter_id' => $dokter->id]);
    app(LabService::class)->mulaiProses($permintaan, $user);
    $detail = $permintaan->permintaanDetail()->first();
    $param = $lab->parameterLab()->first();
    $spesimen = app(SpesimenService::class)->catatSpesimen($permintaan, ['kode_spesimen' => 'X', 'nama_spesimen' => 'X', 'status' => 'diterima'], $user);
    app(SpesimenService::class)->tautkan($detail, $spesimen);
    app(LabService::class)->simpanHasil($detail, ['parameter_lab_id' => $param->id, 'nilai' => '14'], $user);
    app(LabService::class)->kunci($permintaan, $user);

    $tagihan = Tagihan::where('kunjungan_id', $permintaan->kunjungan_id)->where('jenis', 'lab')->firstOrFail();
    $metode = MetodeBayar::firstOrCreate(['nama' => 'Tunai'], ['aktif' => true]);
    Pembayaran::create([
        'tagihan_id' => $tagihan->id,
        'metode_bayar_id' => $metode->id,
        'shift_id' => null,
        'kasir_id' => $user->id,
        'jumlah_bayar' => '10000',
        'kembalian' => '0',
        'dibayar_pada' => now(),
    ]);

    $pemeriksaan = $permintaan->kunjungan->pemeriksaan()->firstOrFail();
    app(RujukanLabService::class)->buat($pemeriksaan, [$lab->id], null, $user);
    $permintaan2 = Permintaan::where('kunjungan_id', $permintaan->kunjungan_id)->latest('id')->firstOrFail();
    $permintaan2->update(['dokter_id' => $dokter->id]);
    app(LabService::class)->mulaiProses($permintaan2, $user);
    $detail2 = $permintaan2->permintaanDetail()->first();
    $spesimen2 = app(SpesimenService::class)->catatSpesimen($permintaan2, ['kode_spesimen' => 'X', 'nama_spesimen' => 'X', 'status' => 'diterima'], $user);
    app(SpesimenService::class)->tautkan($detail2, $spesimen2);
    app(LabService::class)->simpanHasil($detail2, ['parameter_lab_id' => $param->id, 'nilai' => '14'], $user);

    $locked2 = app(LabService::class)->kunci($permintaan2, $user);

    expect($locked2->dikunci)->toBeTrue()
        ->and($tagihan->fresh()->tagihanDetail()->count())->toBe(2);
});

test('SpesimenDiambil terpancar saat status berubah menjadi diambil', function () {
    [$permintaan, $user] = setupPermintaanLabSmoke();

    Event::fake([SpesimenDiambil::class]);

    $spesimen = app(SpesimenService::class)->catatSpesimen($permintaan, [
        'kode_spesimen' => '119297000',
        'nama_spesimen' => 'Blood specimen',
        'status' => 'menunggu_diambil',
    ], $user);

    app(SpesimenService::class)->ubahStatus($spesimen, 'diambil', null, $user);

    Event::assertDispatchedTimes(SpesimenDiambil::class, 2);
});

test('status dan tautan spesimen ditolak setelah hasil lab dikunci', function () {
    [$permintaan, $user] = setupPermintaanLabSmoke();
    $detail = $permintaan->permintaanDetail()->first();

    $spesimen = app(SpesimenService::class)->catatSpesimen($permintaan, [
        'kode_spesimen' => '119297000',
        'nama_spesimen' => 'Blood specimen',
    ], $user);

    $permintaan->update(['dikunci' => true]);

    expect(fn () => app(SpesimenService::class)->ubahStatus($spesimen, 'diambil', null, $user))
        ->toThrow(DataTerkunciException::class)
        ->and(fn () => app(SpesimenService::class)->tautkan($detail, $spesimen))
        ->toThrow(DataTerkunciException::class);

    expect($spesimen->refresh()->status)->toBe('diambil');
});
