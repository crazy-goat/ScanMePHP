<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP;

interface EncoderInterface
{
    /**
     * @throws Exception\InvalidDataException when $url is empty
     * @throws Exception\DataTooLargeException when $url does not fit in version 40
     */
    public function encode(
        string $url,
        ErrorCorrectionLevel $errorCorrectionLevel,
    ): Matrix;
}
