<?php

namespace App\Services\SatuSehat;

final class HasilKirim
{
    public const BERHASIL = 'Berhasil';

    public const SEMENTARA = 'Sementara';

    public const PERMANEN = 'Permanen';

    /**
     * @param  array<string, mixed>  $body
     */
    public function __construct(
        public readonly bool $berhasil,
        public readonly ?string $ihsId = null,
        public readonly ?int $statusHttp = null,
        public readonly array $body = [],
        public readonly ?string $pesan = null,
        public readonly string $klasifikasi = self::BERHASIL,
    ) {}
}
