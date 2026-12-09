<?php

namespace App\Services\SatuSehat;

use RuntimeException;
use Throwable;

class TokenSatuSehatException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $klasifikasi = HasilKirim::SEMENTARA,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
