<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP;

/**
 * Declaration of the class that the scanmeqr extension registers (php-ext/native_encoder.c).
 * Only PHPStan reads this file (scanFiles in phpstan.neon). PHP never loads it.
 */
class NativeEncoderCore
{
    /** @return array{version: int, size: int, data: list<bool>} */
    public function encodeRaw(string $url, ErrorCorrectionLevel $errorCorrectionLevel): array
    {
    }

    public function encodeMatrix(string $url, ErrorCorrectionLevel $errorCorrectionLevel): Matrix
    {
    }
}
