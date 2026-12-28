<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Tests;

use CrazyGoat\ScanMePHP\ErrorCorrectionLevel;
use CrazyGoat\ScanMePHP\Exception\InvalidDataException;
use CrazyGoat\ScanMePHP\FastEncoder;
use CrazyGoat\ScanMePHP\NativeEncoder;
use CrazyGoat\ScanMePHP\NativeEncoderCore;
use CrazyGoat\ScanMePHP\QRCode;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * NativeEncoder with the scanmeqr extension. Without the extension it uses FFI, which
 * FfiEncoderTest covers, so these tests are skipped.
 *
 * SCANME_REQUIRE_EXTENSION=1 (CI) turns a missing extension into a failure.
 */
class NativeEncoderTest extends TestCase
{
    protected function setUp(): void
    {
        if (extension_loaded('scanmeqr')) {
            return;
        }

        if (getenv('SCANME_REQUIRE_EXTENSION') === '1') {
            self::fail('The scanmeqr extension is not loaded');
        }

        self::markTestSkipped('The scanmeqr extension is not loaded');
    }

    /** A wrong extension name would select the FFI fallback, with the same output (#39). */
    public function testTheExtensionIsSelected(): void
    {
        $this->assertInstanceOf(NativeEncoderCore::class, new NativeEncoder());

        $method = new \ReflectionMethod(QRCode::class, 'createDefaultEncoder');
        $this->assertInstanceOf(NativeEncoder::class, $method->invoke(new QRCode('https://example.com')));
    }

    public function testEmptyDataThrowsInvalidDataException(): void
    {
        $this->expectException(InvalidDataException::class);

        (new NativeEncoder())->encode('', ErrorCorrectionLevel::Medium);
    }

    /**
     * Every 17th row of the reference fixture: an odd step, so all four levels are in the sample.
     *
     * @return iterable<string, array{string, ErrorCorrectionLevel}>
     */
    public static function fixtureSample(): iterable
    {
        $levels = [
            'L' => ErrorCorrectionLevel::Low,
            'M' => ErrorCorrectionLevel::Medium,
            'Q' => ErrorCorrectionLevel::Quartile,
            'H' => ErrorCorrectionLevel::High,
        ];
        $row = 0;

        foreach (QrReferenceTest::csvFixtureProvider() as $label => [$data, $ecl]) {
            if ($row++ % 17 === 0) {
                yield $label => [$data, $levels[$ecl]];
            }
        }
    }

    #[DataProvider('fixtureSample')]
    public function testMatchesFastEncoder(string $data, ErrorCorrectionLevel $level): void
    {
        $expected = (new FastEncoder())->encode($data, $level);
        $matrix = (new NativeEncoder())->encode($data, $level);

        $this->assertSame($expected->getVersion(), $matrix->getVersion());
        $this->assertSame($expected->getData(), $matrix->getData());
    }
}
