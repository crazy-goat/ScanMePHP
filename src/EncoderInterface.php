<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP;

/**
 * The interface has no mode parameter. An implementation encodes in Byte mode unless it offers
 * more, as Encoder does with its own `$forcedMode` argument. FastEncoder and NativeEncoder have
 * no such argument. FfiEncoder has one and throws InvalidConfigurationException for any mode
 * but Byte.
 *
 * The interface has no version parameter either. Encoder and FfiEncoder honour their
 * `$requestedVersion` argument; FfiEncoder uses Encoder for it.
 */
interface EncoderInterface
{
    public function encode(
        string $url,
        ErrorCorrectionLevel $errorCorrectionLevel,
    ): Matrix;
}
