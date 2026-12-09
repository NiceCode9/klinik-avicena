<?php

namespace App\Services\SatuSehat;

class FakeSatuSehatClient implements SatuSehatClient
{
    /** @var array<int, array{method: string, path: string, payload: array<string, mixed>}> */
    public array $panggilan = [];

    /** @var array<string, HasilKirim> */
    private array $respons = [];

    public function atur(string $method, string $path, HasilKirim $hasil): void
    {
        $this->respons[strtoupper($method).' '.$path] = $hasil;
    }

    public function gagal(string $method, string $path, string $klasifikasi = HasilKirim::PERMANEN, string $pesan = 'Gagal'): void
    {
        $this->atur($method, $path, new HasilKirim(false, null, null, [], $pesan, $klasifikasi));
    }

    public function get(string $path): HasilKirim
    {
        return $this->catat('GET', $path, []);
    }

    public function post(string $path, array $payload): HasilKirim
    {
        return $this->catat('POST', $path, $payload);
    }

    public function put(string $path, array $payload): HasilKirim
    {
        return $this->catat('PUT', $path, $payload);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function catat(string $method, string $path, array $payload): HasilKirim
    {
        $this->panggilan[] = ['method' => $method, 'path' => $path, 'payload' => $payload];

        return $this->respons[$method.' '.$path] ?? new HasilKirim(
            true,
            'fake-'.count($this->panggilan),
            200,
            ['resourceType' => 'OperationOutcome'],
            null,
            HasilKirim::BERHASIL,
        );
    }
}
