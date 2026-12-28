<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP;

/**
 * The contract is encode($url, $errorCorrectionLevel): an implementation chooses the smallest
 * QR version that holds the data.
 *
 * Extra optional parameters are not part of the contract. Only Encoder honours a requested
 * version, so QRCode uses Encoder when QRCodeConfig has a fixed version. PHP accepts extra
 * arguments without an error, so another implementation ignores a requested version silently.
 */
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
