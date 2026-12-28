<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Tests;

use CrazyGoat\ScanMePHP\Encoder;
use CrazyGoat\ScanMePHP\Encoding\Mode;
use CrazyGoat\ScanMePHP\ErrorCorrectionLevel;
use CrazyGoat\ScanMePHP\Exception\InvalidDataException;
use PHPUnit\Framework\TestCase;

final class InvalidDataExceptionTest extends TestCase
{
    public function testIncompatibleModeDoesNotShowTheData(): void
    {
        $this->expectException(InvalidDataException::class);
        $this->expectExceptionMessageMatches('/\AData of 27 bytes is incompatible with forced encoding mode: Numeric\z/');

        (new Encoder())->encode('WIFI:T:WPA;S:MyNet;P:secret', ErrorCorrectionLevel::Low, forcedMode: Mode::Numeric);
    }
}
