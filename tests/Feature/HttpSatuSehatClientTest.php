<?php

use App\Models\SatuSehat\Token;
use App\Services\SatuSehat\FakeSatuSehatClient;
use App\Services\SatuSehat\HasilKirim;
use App\Services\SatuSehat\SatuSehatClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    config([
        'satusehat.fhir_base_url' => 'https://fhir.test/fhir-r4/v1',
        'satusehat.auth_url' => 'https://auth.test/oauth2/v1/accesstoken',
        'satusehat.client_id' => 'client-uji',
        'satusehat.client_secret' => 'secret-uji',
        'satusehat.timeout' => 5,
        'satusehat.token_refresh_buffer' => 60,
    ]);

    Token::create(['token' => 'token-uji', 'kedaluwarsa_pada' => now()->addHour()]);
});

test('post mengirim bearer token dan menyimpan id respons', function () {
    Http::fake([
        'https://fhir.test/fhir-r4/v1/Encounter' => Http::response([
            'resourceType' => 'Encounter',
            'id' => 'enc-1',
        ], 201),
    ]);

    $hasil = app(SatuSehatClient::class)->post('Encounter', ['resourceType' => 'Encounter']);

    expect($hasil->berhasil)->toBeTrue()
        ->and($hasil->ihsId)->toBe('enc-1')
        ->and($hasil->statusHttp)->toBe(201)
        ->and($hasil->klasifikasi)->toBe(HasilKirim::BERHASIL);

    Http::assertSent(fn ($request) => $request->method() === 'POST'
        && $request->hasHeader('Authorization', 'Bearer token-uji')
        && $request['resourceType'] === 'Encounter');
});

test('get dan put memakai path dan token yang sama', function () {
    Http::fake([
        'https://fhir.test/fhir-r4/v1/Encounter/enc-1' => Http::sequence()
            ->push(['resourceType' => 'Encounter', 'id' => 'enc-1'], 200)
            ->push(['resourceType' => 'Encounter', 'id' => 'enc-1', 'status' => 'finished'], 200),
    ]);

    $client = app(SatuSehatClient::class);

    expect($client->get('Encounter/enc-1')->berhasil)->toBeTrue();
    expect($client->put('Encounter/enc-1', ['status' => 'finished'])->berhasil)->toBeTrue();

    Http::assertSentCount(2);
});

test('galat 4xx permanen dan 5xx sementara', function () {
    Http::fake([
        'https://fhir.test/fhir-r4/v1/Encounter' => Http::sequence()
            ->push(['issue' => [['details' => ['text' => 'validasi gagal']]]], 422)
            ->push('Gateway Timeout', 500),
    ]);

    $client = app(SatuSehatClient::class);
    $satu = $client->post('Encounter', []);
    $dua = $client->post('Encounter', []);

    expect($satu->klasifikasi)->toBe(HasilKirim::PERMANEN)
        ->and($satu->pesan)->toBe('validasi gagal')
        ->and($dua->klasifikasi)->toBe(HasilKirim::SEMENTARA);
});

test('401 memaksa refresh token lalu mengulang sekali', function () {
    $token = Token::first();
    $token->token = 'token-lama';
    $token->kedaluwarsa_pada = now()->addHour();
    $token->save();

    Http::fake([
        'https://fhir.test/fhir-r4/v1/Encounter/enc-1' => Http::sequence()
            ->push(['issue' => [['details' => ['text' => 'expired']]]], 401)
            ->push(['resourceType' => 'Encounter', 'id' => 'enc-1'], 200),
        'https://auth.test/oauth2/v1/accesstoken*' => Http::response([
            'access_token' => 'token-baru',
            'expires_in' => '3599',
        ], 200),
    ]);

    $hasil = app(SatuSehatClient::class)->get('Encounter/enc-1');

    expect($hasil->berhasil)->toBeTrue()
        ->and(Token::first()->token)->toBe('token-baru');

    Http::assertSentCount(3);
});

test('base url kosong gagal permanen tanpa panggilan jaringan', function () {
    config(['satusehat.fhir_base_url' => '']);
    Http::fake();

    $hasil = app(SatuSehatClient::class)->get('Encounter');

    expect($hasil->berhasil)->toBeFalse()
        ->and($hasil->klasifikasi)->toBe(HasilKirim::PERMANEN);

    Http::assertNothingSent();
});

test('fake client mencatat panggilan dan mengembalikan respons', function () {
    $fake = new FakeSatuSehatClient;
    $fake->atur('post', 'Encounter', new HasilKirim(true, 'enc-9', 201));

    $hasil = $fake->post('Encounter', ['resourceType' => 'Encounter']);

    expect($hasil->ihsId)->toBe('enc-9')
        ->and($fake->panggilan)->toHaveCount(1)
        ->and($fake->panggilan[0]['method'])->toBe('POST')
        ->and($fake->panggilan[0]['path'])->toBe('Encounter');
});
