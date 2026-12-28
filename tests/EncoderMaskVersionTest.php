<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Tests;

use CrazyGoat\ScanMePHP\Encoder;
use CrazyGoat\ScanMePHP\ErrorCorrectionLevel;
use CrazyGoat\ScanMePHP\Exception\InvalidConfigurationException;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/** The entry points that take a mask check the version like encode() does (#76). */
final class EncoderMaskVersionTest extends TestCase
{
    #[TestWith(['encodeAtMask', 0])]
    #[TestWith(['encodeAtMask', 41])]
    #[TestWith(['encodeGs1AtMask', 0])]
    #[TestWith(['encodeGs1AtMask', 41])]
    public function testVersionOutOfRangeIsRefused(string $method, int $version): void
    {
        $this->expectException(InvalidConfigurationException::class);

        (new Encoder())->{$method}('0109501101020917', ErrorCorrectionLevel::Medium, $version, 0);
    }
}
