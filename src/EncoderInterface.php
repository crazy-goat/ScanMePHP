<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP;

/**
 * The interface has no mode parameter. An implementation encodes in Byte mode unless it offers
 * more, as Encoder does with its own `$forcedMode` argument. FastEncoder and NativeEncoder have
 * no such argument. FfiEncoder has one and throws InvalidConfigurationException for any mode
 * but Byte.
 */
interface EncoderInterface
{
    public function encode(
        string $url,
        ErrorCorrectionLevel $errorCorrectionLevel,
    ): Matrix;
}
