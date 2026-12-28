<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Tests;

use CrazyGoat\ScanMePHP\ErrorCorrectionLevel;
use CrazyGoat\ScanMePHP\Exception\InvalidDataException;
use CrazyGoat\ScanMePHP\FfiEncoder;
use CrazyGoat\ScanMePHP\NativeEncoder;
use PHPUnit\Framework\TestCase;

class NativeEncoderTest extends TestCase
{
    public function testEmptyDataThrowsInvalidDataException(): void
    {
        if (!extension_loaded('scanmeqr') && FfiEncoder::resolveLibraryPath() === null) {
            $this->markTestSkipped('requires the scanmeqr extension or the FFI library');
        }

        $this->expectException(InvalidDataException::class);

        (new NativeEncoder())->encode('', ErrorCorrectionLevel::Medium);
    }
}
