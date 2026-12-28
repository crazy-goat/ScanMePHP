<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP;

/**
 * @internal Contract between the QR generator and its backends.
 *
 * The interface has no mode parameter. An implementation encodes in Byte mode unless it offers
 * more, as Encoder does with its own `$forcedMode` argument. FastEncoder and NativeEncoder have
 * no such argument. FfiEncoder has one and throws InvalidConfigurationException for any mode
 * but Byte.
 *
 * The interface has no version parameter either. Encoder and FfiEncoder honour their
 * `$requestedVersion` argument; FfiEncoder uses Encoder for it. PHP accepts extra arguments
 * without an error, so another implementation ignores a requested version silently.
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
