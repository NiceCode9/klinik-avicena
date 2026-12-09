<?php

namespace App\Services\SatuSehat;

interface SatuSehatClient
{
    public function get(string $path): HasilKirim;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function post(string $path, array $payload): HasilKirim;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function put(string $path, array $payload): HasilKirim;
}
