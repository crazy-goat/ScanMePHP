<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Tests;

use CrazyGoat\ScanMePHP\Encoder;
use CrazyGoat\ScanMePHP\EncoderInterface;
use CrazyGoat\ScanMePHP\ErrorCorrectionLevel;
use CrazyGoat\ScanMePHP\FastEncoder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The PHP encoders return matrices that hold one byte per module, not one array
 * element (16 bytes) per module (#109).
 */
final class EncoderMemoryTest extends TestCase
{
    /** @return iterable<string, array{EncoderInterface, int}> */
    public static function encoders(): iterable
    {
        yield 'Encoder v10' => [new Encoder(), 213];
        yield 'Encoder v40' => [new Encoder(), 2331];
        yield 'FastEncoder v27' => [new FastEncoder(), 1125];
    }

    #[DataProvider('encoders')]
    public function testEncodedMatrixKeepsOneBytePerModule(EncoderInterface $encoder, int $length): void
    {
        $data = str_repeat('a', $length);
        // Warm up the static tables and caches first.
        $encoder->encode($data, ErrorCorrectionLevel::Medium);

        $before = memory_get_usage();
        $matrix = $encoder->encode($data, ErrorCorrectionLevel::Medium);
        $retained = memory_get_usage() - $before;

        $this->assertLessThan(2 * $matrix->getSize() ** 2 + 1024, $retained);
    }
}
