<?php

use App\Models\Master\Dokter;
use App\Models\Master\Lokasi;
use App\Models\Master\Nakes;
use App\Models\Master\Pasien;
use App\Models\Master\Poli;
use App\Services\SatuSehat\FakeSatuSehatClient;
use App\Services\SatuSehat\HasilKirim;
use App\Services\SatuSehat\IhsService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function pathIhsNik(string $resource, string $nik): string
{
    return $resource.'?identifier='.rawurlencode('https://fhir.kemkes.go.id/id/nik|'.$nik);
}

function layananIhs(FakeSatuSehatClient $fake): IhsService
{
    return new IhsService($fake);
}

test('IHS pasien dicari lewat NIK lalu disimpan', function () {
    $pasien = Pasien::factory()->create(['nik' => '3273010101010001']);
    $fake = new FakeSatuSehatClient;
    $fake->atur('get', pathIhsNik('Patient', '3273010101010001'), new HasilKirim(
        true,
        'P123',
        200,
        ['resourceType' => 'Bundle', 'entry' => [['resource' => ['id' => 'P123']]]],
    ));

    $hasil = layananIhs($fake)->pasien($pasien);

    expect($hasil->berhasil)->toBeTrue()
        ->and($hasil->ihsId)->toBe('P123')
        ->and($pasien->refresh()->ihs_number)->toBe('P123')
        ->and($fake->panggilan)->toHaveCount(1)
        ->and($fake->panggilan[0]['path'])->toBe(pathIhsNik('Patient', '3273010101010001'));
});

test('pasien yang sudah punya IHS tidak dicari ulang', function () {
    $pasien = Pasien::factory()->create(['ihs_number' => 'P123']);
    $fake = new FakeSatuSehatClient;

    $hasil = layananIhs($fake)->pasien($pasien);

    expect($hasil->berhasil)->toBeTrue()
        ->and($hasil->ihsId)->toBe('P123')
        ->and($fake->panggilan)->toBe([]);
});

test('NIK pasien yang tidak ditemukan gagal permanen tanpa membocorkan NIK', function () {
    $pasien = Pasien::factory()->create(['nik' => '3273010101010001']);
    $fake = new FakeSatuSehatClient;
    $fake->atur('get', pathIhsNik('Patient', '3273010101010001'), new HasilKirim(
        true,
        null,
        200,
        ['resourceType' => 'Bundle', 'total' => 0, 'entry' => []],
    ));

    $hasil = layananIhs($fake)->pasien($pasien);

    expect($hasil->berhasil)->toBeFalse()
        ->and($hasil->klasifikasi)->toBe(HasilKirim::PERMANEN)
        ->and($hasil->pesan)->toBe('NIK pasien tidak ditemukan di SATUSEHAT.')
        ->and($hasil->pesan)->not->toContain('3273010101010001')
        ->and($pasien->refresh()->ihs_number)->toBeNull();
});

test('hasil pencarian ganda ditolak permanen', function () {
    $pasien = Pasien::factory()->create(['nik' => '3273010101010001']);
    $fake = new FakeSatuSehatClient;
    $fake->atur('get', pathIhsNik('Patient', '3273010101010001'), new HasilKirim(
        true,
        null,
        200,
        ['resourceType' => 'Bundle', 'entry' => [
            ['resource' => ['id' => 'P1']],
            ['resource' => ['id' => 'P2']],
        ]],
    ));

    $hasil = layananIhs($fake)->pasien($pasien);

    expect($hasil->berhasil)->toBeFalse()
        ->and($hasil->klasifikasi)->toBe(HasilKirim::PERMANEN)
        ->and($hasil->pesan)->toBe('NIK pasien mengembalikan lebih dari satu data di SATUSEHAT.');
});

test('kegagalan sementara dari client diteruskan', function () {
    $pasien = Pasien::factory()->create(['nik' => '3273010101010001']);
    $fake = new FakeSatuSehatClient;
    $fake->gagal('get', pathIhsNik('Patient', '3273010101010001'), HasilKirim::SEMENTARA, 'Gateway Timeout');

    $hasil = layananIhs($fake)->pasien($pasien);

    expect($hasil->berhasil)->toBeFalse()
        ->and($hasil->klasifikasi)->toBe(HasilKirim::SEMENTARA)
        ->and($hasil->pesan)->toBe('Gateway Timeout');
});

test('penolakan permanen tidak meneruskan detail yang mungkin memuat NIK', function () {
    $pasien = Pasien::factory()->create(['nik' => '3273010101010001']);
    $fake = new FakeSatuSehatClient;
    $fake->atur('get', pathIhsNik('Patient', '3273010101010001'), new HasilKirim(
        false,
        null,
        400,
        ['issue' => [['details' => ['text' => 'identifier 3273010101010001 tidak valid']]]],
        'identifier 3273010101010001 tidak valid',
        HasilKirim::PERMANEN,
    ));

    $hasil = layananIhs($fake)->pasien($pasien);

    expect($hasil->berhasil)->toBeFalse()
        ->and($hasil->klasifikasi)->toBe(HasilKirim::PERMANEN)
        ->and($hasil->pesan)->toBe('Pencarian NIK pasien ditolak SATUSEHAT.')
        ->and($hasil->body)->toBe([]);
});

test('IHS dokter dicari lewat NIK lalu disimpan', function () {
    $dokter = Dokter::create([
        'nama' => 'dr. Yoga',
        'tarif_konsultasi' => 0,
        'nik' => '3322071302900002',
    ]);
    $fake = new FakeSatuSehatClient;
    $fake->atur('get', pathIhsNik('Practitioner', '3322071302900002'), new HasilKirim(
        true,
        'N100',
        200,
        ['resourceType' => 'Bundle', 'entry' => [['resource' => ['id' => 'N100']]]],
    ));

    $hasil = layananIhs($fake)->dokter($dokter);

    expect($hasil->berhasil)->toBeTrue()
        ->and($hasil->ihsId)->toBe('N100')
        ->and($dokter->refresh()->ihs_practitioner_id)->toBe('N100')
        ->and($fake->panggilan[0]['path'])->toBe(pathIhsNik('Practitioner', '3322071302900002'));
});

test('IHS tenaga kesehatan dicari lewat NIK lalu disimpan', function () {
    $nakes = Nakes::create([
        'nama' => 'Ns. Rina',
        'jenis' => 'perawat',
        'nik' => '3201234567890001',
    ]);
    $fake = new FakeSatuSehatClient;
    $fake->atur('get', pathIhsNik('Practitioner', '3201234567890001'), new HasilKirim(
        true,
        'N200',
        200,
        ['resourceType' => 'Bundle', 'entry' => [['resource' => ['id' => 'N200']]]],
    ));

    $hasil = layananIhs($fake)->nakes($nakes);

    expect($hasil->berhasil)->toBeTrue()
        ->and($hasil->ihsId)->toBe('N200')
        ->and($nakes->refresh()->ihs_practitioner_id)->toBe('N200');
});

test('dokter tanpa NIK gagal dengan pesan jelas tanpa panggilan jaringan', function () {
    $dokter = Dokter::create(['nama' => 'dr. Tanpa NIK', 'tarif_konsultasi' => 0]);
    $fake = new FakeSatuSehatClient;

    $hasil = layananIhs($fake)->dokter($dokter);

    expect($hasil->berhasil)->toBeFalse()
        ->and($hasil->klasifikasi)->toBe(HasilKirim::PERMANEN)
        ->and($hasil->pesan)->toBe('NIK dokter belum diisi; IHS Practitioner tidak dapat dicari.')
        ->and($fake->panggilan)->toBe([]);
});

test('IHS Location poli diverifikasi lewat ID', function () {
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

    $hasil = layananIhs($fake)->lokasi($poli);

    expect($hasil->berhasil)->toBeTrue()
        ->and($hasil->ihsId)->toBe('loc-1')
        ->and($fake->panggilan[0]['path'])->toBe('Location/loc-1');
});

test('IHS Location yang tidak ditemukan gagal permanen dengan pesan jelas', function () {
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

    $hasil = layananIhs($fake)->lokasi($poli);

    expect($hasil->berhasil)->toBeFalse()
        ->and($hasil->klasifikasi)->toBe(HasilKirim::PERMANEN)
        ->and($hasil->pesan)->toBe('IHS Location poli INT tidak ditemukan di SATUSEHAT.');
});

test('lokasi tanpa IHS Location gagal tanpa panggilan jaringan', function () {
    $lokasi = Lokasi::create(['kode' => 'APT', 'nama' => 'Apotek']);
    $fake = new FakeSatuSehatClient;

    $hasil = layananIhs($fake)->lokasi($lokasi);

    expect($hasil->berhasil)->toBeFalse()
        ->and($hasil->klasifikasi)->toBe(HasilKirim::PERMANEN)
        ->and($hasil->pesan)->toBe('IHS Location lokasi belum diisi.')
        ->and($fake->panggilan)->toBe([]);
});
