<?php

namespace App\Services\SatuSehat;

use App\Models\SatuSehat\Token;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class TokenSatuSehatService
{
    public function token(): string
    {
        return $this->ambil(false);
    }

    /** Paksa token baru; dipakai setelah respons 401. */
    public function refresh(bool $paksa = false, ?string $tokenLama = null): string
    {
        return $this->ambil($paksa, $tokenLama);
    }

    private function lingkungan(): string
    {
        $env = strtolower(trim((string) config('satusehat.env', 'sandbox')));

        return $env === '' ? 'sandbox' : $env;
    }

    private function ambil(bool $paksa, ?string $tokenLama = null): string
    {
        $lingkungan = $this->lingkungan();
        $baris = Token::query()
            ->where(fn ($q) => $q->where('lingkungan', $lingkungan)->orWhereNull('lingkungan'))
            ->first();

        if (! $paksa && $baris && $baris->kedaluwarsa_pada?->isFuture()) {
            return $baris->token;
        }

        try {
            return Cache::lock('satusehat-token-refresh-'.$lingkungan, 15)->block(10, function () use ($paksa, $tokenLama, $lingkungan) {
                $baris = Token::query()
                    ->where(fn ($q) => $q->where('lingkungan', $lingkungan)->orWhereNull('lingkungan'))
                    ->first();

                if (! $paksa && $baris && $baris->kedaluwarsa_pada?->isFuture()) {
                    return $baris->token;
                }

                // Proses lain sudah mengganti token yang gagal; pakai token itu
                // agar 401 bersamaan tidak memicu banyak permintaan token.
                if ($paksa && $tokenLama !== null && $baris
                    && $baris->token !== $tokenLama
                    && $baris->kedaluwarsa_pada?->isFuture()) {
                    return $baris->token;
                }

                return $this->mintaToken($lingkungan);
            });
        } catch (LockTimeoutException $e) {
            throw new TokenSatuSehatException(
                'Token SATUSEHAT sedang diperbarui proses lain.',
                HasilKirim::SEMENTARA,
                $e,
            );
        }
    }

    private function mintaToken(string $lingkungan): string
    {
        $clientId = (string) config('satusehat.client_id');
        $clientSecret = (string) config('satusehat.client_secret');
        $authUrl = (string) config('satusehat.auth_url');

        if ($clientId === '' || $clientSecret === '' || $authUrl === '') {
            throw new TokenSatuSehatException(
                'Kredensial SATUSEHAT belum diisi di .env.',
                HasilKirim::PERMANEN,
            );
        }

        try {
            $respons = Http::asForm()
                ->timeout((int) config('satusehat.timeout', 30))
                ->post($authUrl.'?grant_type=client_credentials', [
                    'client_id' => $clientId,
                    'client_secret' => $clientSecret,
                ]);
        } catch (ConnectionException $e) {
            throw new TokenSatuSehatException(
                'Koneksi ke SATUSEHAT gagal saat meminta token.',
                HasilKirim::SEMENTARA,
                $e,
            );
        }

        if (! $respons->successful()) {
            $klasifikasi = $respons->status() >= 500
                ? HasilKirim::SEMENTARA
                : HasilKirim::PERMANEN;
            $pesan = $respons->json('issue.0.details.text') ?? $respons->reason();

            throw new TokenSatuSehatException(
                'Gagal mendapatkan token SATUSEHAT: '.$pesan,
                $klasifikasi,
            );
        }

        $data = $respons->json();
        $accessToken = $data['access_token'] ?? null;
        $expiresIn = (int) ($data['expires_in'] ?? 0);

        if (! is_string($accessToken) || $accessToken === '' || $expiresIn <= 0) {
            throw new TokenSatuSehatException(
                'Respons token SATUSEHAT tidak valid.',
                HasilKirim::PERMANEN,
            );
        }

        $buffer = (int) config('satusehat.token_refresh_buffer', 60);
        $kedaluwarsa = now()->addSeconds(max(1, $expiresIn - $buffer));

        $baris = Token::query()
            ->where(fn ($q) => $q->where('lingkungan', $lingkungan)->orWhereNull('lingkungan'))
            ->first() ?? new Token;
        $baris->token = $accessToken;
        $baris->lingkungan = $lingkungan;
        $baris->kedaluwarsa_pada = $kedaluwarsa;
        $baris->save();

        return $accessToken;
    }
}
