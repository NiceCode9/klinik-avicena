<?php

use App\Models\Master\Lokasi;
use App\Models\Master\Organization;
use App\Services\SatuSehat\FakeSatuSehatClient;
use App\Services\SatuSehat\HasilKirim;
use App\Services\SatuSehat\SatuSehatClient;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    config(['satusehat.organization_id' => 'org-1']);
    buatMenu('dasbor', 'dashboard', 'Dasbor');
    buatMenu('satusehat.pemetaan', 'satusehat-pemetaan.index', 'Kesiapan Data');
});

function organizationPayload(): array
{
    return [
        'resourceType' => 'Organization',
        'id' => 'org-1',
        'name' => 'Klinik Avicena',
        'active' => true,
        'telecom' => [
            ['system' => 'phone', 'value' => '081200000000'],
            ['system' => 'email', 'value' => 'klinik@example.test'],
        ],
        'address' => [
            'line' => ['Jl. Contoh No. 1'],
            'city' => 'Bandung',
            'postalCode' => '40123',
            'country' => 'ID',
        ],
    ];
}

test('Sync Organization menyimpan data dari SATUSEHAT', function () {
    $fake = new FakeSatuSehatClient;
    $fake->atur('get', 'Organization/org-1', new HasilKirim(true, 'org-1', 200, organizationPayload()));
    $this->app->instance(SatuSehatClient::class, $fake);

    $this->actingAs(penggunaDenganIzin(['dasbor', 'satusehat.pemetaan']))
        ->post(route('satusehat-pemetaan.organization.sync'))
        ->assertRedirect()
        ->assertSessionHas('sukses');

    $organization = Organization::first();

    expect($organization)->not->toBeNull()
        ->and($organization->ihs_id)->toBe('org-1')
        ->and($organization->nama)->toBe('Klinik Avicena')
        ->and($organization->telepon)->toBe('081200000000')
        ->and($organization->email)->toBe('klinik@example.test')
        ->and($organization->alamat)->toContain('Jl. Contoh No. 1')
        ->and($organization->aktif)->toBeTrue();
});

test('Sync Location membuat dan menautkan lokasi lokal', function () {
    Lokasi::create(['kode' => 'INT', 'nama' => 'Poli Umum', 'aktif' => true]);

    $bundle = [
        'resourceType' => 'Bundle',
        'type' => 'searchset',
        'entry' => [
            ['resource' => [
                'resourceType' => 'Location',
                'id' => 'loc-int',
                'name' => 'Poli Umum',
                'status' => 'active',
                'identifier' => [[
                    'system' => 'http://sys-ids.kemkes.go.id/location/org-1',
                    'value' => 'INT',
                ]],
            ]],
            ['resource' => [
                'resourceType' => 'Location',
                'id' => 'loc-apt',
                'name' => 'Apotek',
                'status' => 'active',
                'identifier' => [[
                    'system' => 'http://sys-ids.kemkes.go.id/location/org-1',
                    'value' => 'APT',
                ]],
            ]],
            ['resource' => [
                'resourceType' => 'Location',
                'id' => 'loc-lab',
                'name' => 'Laboratorium',
                'status' => 'inactive',
                'identifier' => [[
                    'system' => 'http://sys-ids.kemkes.go.id/location/org-1',
                    'value' => 'LAB',
                ]],
            ]],
        ],
    ];

    $fake = new FakeSatuSehatClient;
    $fake->atur('get', 'Location?organization=org-1', new HasilKirim(true, null, 200, $bundle));
    $this->app->instance(SatuSehatClient::class, $fake);

    $this->actingAs(penggunaDenganIzin(['dasbor', 'satusehat.pemetaan']))
        ->post(route('satusehat-pemetaan.location.sync'))
        ->assertRedirect()
        ->assertSessionHas('sukses');

    expect(Lokasi::count())->toBe(3)
        ->and(Lokasi::where('kode', 'INT')->value('ihs_location_id'))->toBe('loc-int')
        ->and(Lokasi::where('kode', 'APT')->value('ihs_location_id'))->toBe('loc-apt')
        ->and(Lokasi::where('kode', 'LAB')->value('ihs_location_id'))->toBe('loc-lab')
        ->and(Lokasi::where('kode', 'LAB')->first()->aktif)->toBeFalse();
});

test('Sync ditolak bila Organization ID belum diisi', function () {
    config(['satusehat.organization_id' => '']);
    $fake = new FakeSatuSehatClient;
    $this->app->instance(SatuSehatClient::class, $fake);

    $this->actingAs(penggunaDenganIzin(['dasbor', 'satusehat.pemetaan']))
        ->post(route('satusehat-pemetaan.organization.sync'))
        ->assertRedirect()
        ->assertSessionHas('galat');

    expect(Organization::count())->toBe(0)
        ->and($fake->panggilan)->toBe([]);
});

test('kegagalan API tidak mengubah data lokal', function () {
    $fake = new FakeSatuSehatClient;
    $fake->atur('get', 'Organization/org-1', new HasilKirim(
        false,
        null,
        500,
        [],
        'Gateway Timeout',
        HasilKirim::SEMENTARA,
    ));
    $this->app->instance(SatuSehatClient::class, $fake);

    $this->actingAs(penggunaDenganIzin(['dasbor', 'satusehat.pemetaan']))
        ->post(route('satusehat-pemetaan.organization.sync'))
        ->assertSessionHas('galat');

    expect(Organization::count())->toBe(0);
});

test('pengguna hanya lihat tidak boleh Sync', function () {
    $fake = new FakeSatuSehatClient;
    $this->app->instance(SatuSehatClient::class, $fake);

    $this->actingAs(penggunaHanyaLihat('satusehat.pemetaan'))
        ->post(route('satusehat-pemetaan.organization.sync'))
        ->assertForbidden();

    expect($fake->panggilan)->toBe([]);
});

test('halaman Kesiapan Data menampilkan kartu Organization dan Location', function () {
    $this->actingAs(penggunaDenganIzin(['dasbor', 'satusehat.pemetaan']))
        ->get(route('satusehat-pemetaan.index'))
        ->assertOk()
        ->assertSee('Organization')
        ->assertSee('Location')
        ->assertSee('Sync');
});
