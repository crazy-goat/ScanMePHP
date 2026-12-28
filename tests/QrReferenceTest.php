<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Tests;

use CrazyGoat\ScanMePHP\Encoder;
use CrazyGoat\ScanMePHP\ErrorCorrectionLevel;
use CrazyGoat\ScanMePHP\Exception\DataTooLargeException;
use CrazyGoat\ScanMePHP\FastEncoder;
use CrazyGoat\ScanMePHP\FfiEncoder;
use CrazyGoat\ScanMePHP\NativeEncoder;
use CrazyGoat\ScanMePHP\Tests\Support\RequiresFfiLibrary;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class QrReferenceTest extends TestCase
{
    use RequiresFfiLibrary;

    private function eclFromString(string $ecl): ErrorCorrectionLevel
    {
        return match ($ecl) {
            'L' => ErrorCorrectionLevel::Low,
            'M' => ErrorCorrectionLevel::Medium,
            'Q' => ErrorCorrectionLevel::Quartile,
            'H' => ErrorCorrectionLevel::High,
            default => throw new \InvalidArgumentException(sprintf('Unknown error correction level: %s', $ecl)),
        };
    }

    /**
     * @param array<array<bool>> $data
     */
    private function matrixToBits(array $data, int $size): string
    {
        $bits = '';
        for ($y = 0; $y < $size; $y++) {
            for ($x = 0; $x < $size; $x++) {
                $bits .= $data[$y][$x] ? '1' : '0';
            }
        }
        return $bits;
    }

    /**
     * The URL rows, then every version and level with digits, alphanumerics,
     * UTF-8 and binary data (base64 in the file): one payload that fills the
     * symbol and one shorter payload that needs padding.
     */
    public static function csvFixtureProvider(): \Generator
    {
        yield from self::urlRows();
        yield from self::versionRows();
    }

    /** FastEncoder stops at its own maximum version. */
    public static function fastEncoderFixtureProvider(): \Generator
    {
        foreach (self::csvFixtureProvider() as $label => $row) {
            if ($row[2] <= FastEncoder::MAX_VERSION) {
                yield $label => $row;
            }
        }
    }

    private static function versionRows(): \Generator
    {
        $handle = fopen(__DIR__ . '/fixtures/qr_reference_versions.csv', 'r');
        self::assertNotFalse($handle);
        fgetcsv($handle, escape: '');
        while (($row = fgetcsv($handle, escape: '')) !== false) {
            self::assertIsString($row[0]);
            $payload = base64_decode($row[0], true);
            self::assertNotFalse($payload);
            $label = sprintf('version %d ECL=%s %d bytes', $row[2], $row[1], strlen($payload));
            yield $label => [$payload, $row[1], (int)$row[2], (int)$row[3], $row[4]];
        }
        fclose($handle);
    }

    private static function urlRows(): \Generator
    {
        $csv = __DIR__ . '/fixtures/qr_reference.csv';
        if (!file_exists($csv)) {
            return;
        }

        $handle = fopen($csv, 'r');
        self::assertNotFalse($handle);
        fgetcsv($handle, escape: '');
        while (($row = fgetcsv($handle, escape: '')) !== false) {
            if (count($row) < 5) {
                continue;
            }
            self::assertIsString($row[0]);
            $label = sprintf('%s ECL=%s', substr($row[0], 0, 60), $row[1]);
            yield $label => [$row[0], $row[1], (int)$row[2], (int)$row[3], $row[4]];
        }
        fclose($handle);
    }

    public static function capacityProvider(): \Generator
    {
        $handle = fopen(__DIR__ . '/fixtures/qr_capacities.csv', 'r');
        self::assertNotFalse($handle);
        fgetcsv($handle, escape: '');
        while (($row = fgetcsv($handle, escape: '')) !== false) {
            yield sprintf('version %d ECL=%s', $row[0], $row[1]) => [(int)$row[0], $row[1], (int)$row[2]];
        }
        fclose($handle);
    }

    #[DataProvider('capacityProvider')]
    public function testMinimumVersionMatchesIsoCapacity(int $version, string $ecl, int $bytes): void
    {
        $encoder = new Encoder();
        $level = $this->eclFromString($ecl);

        $this->assertSame($version, $encoder->getMinimumVersion(str_repeat('a', $bytes), $level));

        if ($version === 40) {
            $this->expectException(DataTooLargeException::class);
        }
        $this->assertSame($version + 1, $encoder->getMinimumVersion(str_repeat('a', $bytes + 1), $level));
    }

    /** FastEncoder has its own capacity table. */
    public static function fastEncoderCapacityProvider(): \Generator
    {
        foreach (self::capacityProvider() as $label => $row) {
            if ($row[0] <= FastEncoder::MAX_VERSION) {
                yield $label => $row;
            }
        }
    }

    #[DataProvider('fastEncoderCapacityProvider')]
    public function testFastEncoderCapacityMatchesIso(int $version, string $ecl, int $bytes): void
    {
        $encoder = new FastEncoder();
        $level = $this->eclFromString($ecl);
        $size = 17 + 4 * $version;

        $this->assertSame($size, $encoder->encode(str_repeat('a', $bytes), $level)->getSize());
        $this->assertSame($size + 4, $encoder->encode(str_repeat('a', $bytes + 1), $level)->getSize());
    }

    /** The C++ core has its own capacity table. */
    #[DataProvider('capacityProvider')]
    public function testFfiEncoderCapacityMatchesIso(int $version, string $ecl, int $bytes): void
    {
        $encoder = new FfiEncoder($this->requireFfiLibrary());
        $level = $this->eclFromString($ecl);
        $size = 17 + 4 * $version;

        $this->assertSame($size, $encoder->encode(str_repeat('a', $bytes), $level)->getSize());

        if ($version === 40) {
            $this->expectException(DataTooLargeException::class);
        }
        $this->assertSame($size + 4, $encoder->encode(str_repeat('a', $bytes + 1), $level)->getSize());
    }

    #[DataProvider('csvFixtureProvider')]
    public function testEncoderMatchesReference(string $url, string $ecl, int $version, int $size, string $expectedBits): void
    {
        $encoder = new Encoder();
        $matrix = $encoder->encode($url, $this->eclFromString($ecl));

        $this->assertSame($size, $matrix->getSize(), 'Size mismatch');
        $bits = $this->matrixToBits($matrix->getData(), $size);
        $this->assertSame($expectedBits, $bits);
    }

    #[DataProvider('fastEncoderFixtureProvider')]
    public function testFastEncoderMatchesReference(string $url, string $ecl, int $version, int $size, string $expectedBits): void
    {
        $encoder = new FastEncoder();
        $matrix = $encoder->encode($url, $this->eclFromString($ecl));

        $this->assertSame($size, $matrix->getSize(), 'Size mismatch');
        $bits = $this->matrixToBits($matrix->getData(), $size);
        $this->assertSame($expectedBits, $bits);
    }

    #[DataProvider('csvFixtureProvider')]
    public function testFfiEncoderMatchesReference(string $url, string $ecl, int $version, int $size, string $expectedBits): void
    {
        $encoder = new FfiEncoder($this->requireFfiLibrary());
        $matrix = $encoder->encode($url, $this->eclFromString($ecl));

        $this->assertSame($size, $matrix->getSize(), 'Size mismatch');
        $bits = $this->matrixToBits($matrix->getData(), $size);
        $this->assertSame($expectedBits, $bits);
    }

    /** The extension is built from the C++ core, but has its own PHP glue (#268). */
    #[DataProvider('csvFixtureProvider')]
    public function testNativeEncoderMatchesReference(string $url, string $ecl, int $version, int $size, string $expectedBits): void
    {
        if (!extension_loaded('scanmeqr')) {
            if (getenv('SCANME_REQUIRE_EXTENSION') === '1') {
                self::fail('The scanmeqr extension is not loaded');
            }

            self::markTestSkipped('The scanmeqr extension is not loaded');
        }

        $matrix = (new NativeEncoder())->encode($url, $this->eclFromString($ecl));

        $this->assertSame($size, $matrix->getSize(), 'Size mismatch');
        $this->assertSame($expectedBits, $this->matrixToBits($matrix->getData(), $size));
    }
}
