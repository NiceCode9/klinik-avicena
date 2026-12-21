<?php

use App\Models\SatuSehat\Token;
use App\Services\SatuSehat\HasilKirim;
use App\Services\SatuSehat\TokenSatuSehatException;
use App\Services\SatuSehat\TokenSatuSehatService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    config([
        'satusehat.auth_url' => 'https://auth.test/oauth2/v1/accesstoken',
        'satusehat.client_id' => 'client-uji',
        'satusehat.client_secret' => 'secret-uji',
        'satusehat.timeout' => 5,
        'satusehat.token_refresh_buffer' => 60,
    ]);
});

test('token disimpan terenkripsi dan dipakai ulang sebelum kedaluwarsa', function () {
    Http::fake([
        'https://auth.test/oauth2/v1/accesstoken*' => Http::response([
            'access_token' => 'token-uji',
            'expires_in' => '3599',
            'token_type' => 'BearerToken',
        ], 200),
    ]);

    $layanan = app(TokenSatuSehatService::class);

    expect($layanan->token())->toBe('token-uji');

    Http::assertSent(fn ($request) => $request->method() === 'POST'
        && str_contains($request->url(), 'grant_type=client_credentials')
        && $request['client_id'] === 'client-uji'
        && $request['client_secret'] === 'secret-uji');

    $baris = Token::first();

    expect($baris)->not->toBeNull()
        ->and($baris->token)->toBe('token-uji')
        ->and($baris->kedaluwarsa_pada->isFuture())->toBeTrue()
        ->and(DB::table('sts_token')->value('token'))->not->toBe('token-uji');

    expect($layanan->token())->toBe('token-uji');
    Http::assertSentCount(1);
});

test('token lingkungan lain tidak dipakai ulang dan disimpan per lingkungan', function () {
    config(['satusehat.env' => 'sandbox']);
    Token::create(['token' => 'token-production', 'kedaluwarsa_pada' => now()->addHour(), 'lingkungan' => 'production']);

    Http::fake([
        'https://auth.test/oauth2/v1/accesstoken*' => Http::response([
            'access_token' => 'token-sandbox',
            'expires_in' => '3599',
        ], 200),
    ]);

    $layanan = app(TokenSatuSehatService::class);

    expect($layanan->token())->toBe('token-sandbox')
        ->and(Token::where('lingkungan', 'sandbox')->first()->token)->toBe('token-sandbox')
        ->and(Token::where('lingkungan', 'production')->first()->token)->toBe('token-production');

    Http::assertSentCount(1);
});

test('token lama tanpa lingkungan diperlakukan sebagai lingkungan aktif', function () {
    config(['satusehat.env' => 'sandbox']);
    Token::create(['token' => 'token-lama', 'kedaluwarsa_pada' => now()->addHour()]);

    Http::fake();

    expect(app(TokenSatuSehatService::class)->token())->toBe('token-lama');

    Http::assertNothingSent();
});

test('token diperbarui saat kedaluwarsa', function () {
    Token::create(['token' => 'token-lama', 'kedaluwarsa_pada' => now()->subMinute()]);

    Http::fake([
        'https://auth.test/oauth2/v1/accesstoken*' => Http::response([
            'access_token' => 'token-baru',
            'expires_in' => '3599',
        ], 200),
    ]);

    expect(app(TokenSatuSehatService::class)->token())->toBe('token-baru')
        ->and(Token::first()->token)->toBe('token-baru');
});

test('refresh paksa mengambil token baru meski token lama masih berlaku', function () {
    Token::create(['token' => 'token-lama', 'kedaluwarsa_pada' => now()->addHour()]);

    Http::fake([
        'https://auth.test/oauth2/v1/accesstoken*' => Http::response([
            'access_token' => 'token-baru',
            'expires_in' => '3599',
        ], 200),
    ]);

    expect(app(TokenSatuSehatService::class)->refresh(true))->toBe('token-baru')
        ->and(Token::first()->token)->toBe('token-baru');
});

test('refresh paksa memakai token yang sudah diperbarui proses lain', function () {
    Token::create(['token' => 'token-baru', 'kedaluwarsa_pada' => now()->addHour()]);

    Http::fake();

    expect(app(TokenSatuSehatService::class)->refresh(true, 'token-lama'))->toBe('token-baru');

    Http::assertNothingSent();
});

test('kredensial kosong gagal permanen', function () {
    config(['satusehat.client_id' => '', 'satusehat.client_secret' => '']);

    try {
        app(TokenSatuSehatService::class)->token();
        $this->fail('Seharusnya melempar TokenSatuSehatException.');
    } catch (TokenSatuSehatException $e) {
        expect($e->klasifikasi)->toBe(HasilKirim::PERMANEN);
    }
});

test('respons autentikasi 4xx permanen dan 5xx sementara', function () {
    Http::fake([
        'https://auth.test/oauth2/v1/accesstoken*' => Http::sequence()
            ->push(['issue' => [['details' => ['text' => 'client salah']]]], 401)
            ->push('Gateway Timeout', 500),
    ]);

    try {
        app(TokenSatuSehatService::class)->token();
        $this->fail('Seharusnya melempar TokenSatuSehatException.');
    } catch (TokenSatuSehatException $e) {
        expect($e->klasifikasi)->toBe(HasilKirim::PERMANEN);
    }

    try {
        app(TokenSatuSehatService::class)->token();
        $this->fail('Seharusnya melempar TokenSatuSehatException.');
    } catch (TokenSatuSehatException $e) {
        expect($e->klasifikasi)->toBe(HasilKirim::SEMENTARA);
    }
});
