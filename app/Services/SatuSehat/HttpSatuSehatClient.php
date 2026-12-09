<?php

namespace App\Services\SatuSehat;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class HttpSatuSehatClient implements SatuSehatClient
{
    public function __construct(private TokenSatuSehatService $token) {}

    public function get(string $path): HasilKirim
    {
        return $this->kirim('get', $path);
    }

    public function post(string $path, array $payload): HasilKirim
    {
        return $this->kirim('post', $path, $payload);
    }

    public function put(string $path, array $payload): HasilKirim
    {
        return $this->kirim('put', $path, $payload);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function kirim(string $method, string $path, array $payload = []): HasilKirim
    {
        try {
            $token = $this->token->token();
        } catch (TokenSatuSehatException $e) {
            return new HasilKirim(false, null, null, [], $e->getMessage(), $e->klasifikasi);
        }

        $hasil = $this->kirimSekali($method, $path, $payload, $token);

        if ($hasil->statusHttp === 401) {
            try {
                $token = $this->token->refresh(true);
            } catch (TokenSatuSehatException $e) {
                return new HasilKirim(false, null, 401, $hasil->body, $e->getMessage(), $e->klasifikasi);
            }

            $hasil = $this->kirimSekali($method, $path, $payload, $token);
        }

        return $hasil;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function kirimSekali(string $method, string $path, array $payload, string $token): HasilKirim
    {
        $base = rtrim((string) config('satusehat.fhir_base_url'), '/');

        if ($base === '') {
            return new HasilKirim(
                false,
                null,
                null,
                [],
                'FHIR base URL SATUSEHAT belum diisi.',
                HasilKirim::PERMANEN,
            );
        }

        $url = $base.'/'.ltrim($path, '/');
        $permintaan = Http::withToken($token)
            ->timeout((int) config('satusehat.timeout', 30))
            ->acceptJson();

        if ($method !== 'get') {
            $permintaan = $permintaan->asJson();
        }

        try {
            $respons = match ($method) {
                'get' => $permintaan->get($url),
                'post' => $permintaan->post($url, $payload),
                'put' => $permintaan->put($url, $payload),
            };
        } catch (ConnectionException $e) {
            return new HasilKirim(
                false,
                null,
                null,
                [],
                'Koneksi ke SATUSEHAT gagal: '.$e->getMessage(),
                HasilKirim::SEMENTARA,
            );
        }

        $body = $respons->json();

        if (! is_array($body)) {
            $body = ['raw' => $respons->body()];
        }

        $status = $respons->status();

        if ($respons->successful()) {
            $id = $body['id'] ?? null;

            return new HasilKirim(
                true,
                is_string($id) ? $id : null,
                $status,
                $body,
                null,
                HasilKirim::BERHASIL,
            );
        }

        $sementara = $status >= 500 || in_array($status, [408, 409, 425, 429], true);
        $pesan = data_get($body, 'issue.0.details.text');

        if (! is_string($pesan) || $pesan === '') {
            $pesan = is_string($body['raw'] ?? null) ? $body['raw'] : $respons->reason();
        }

        return new HasilKirim(
            false,
            null,
            $status,
            $body,
            $pesan,
            $sementara ? HasilKirim::SEMENTARA : HasilKirim::PERMANEN,
        );
    }
}
