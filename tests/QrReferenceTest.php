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

/**
 * QR against Nayuki's qrcodegen, module for module.
 *
 * 443 URLs at all four error correction levels. The mask comes out of the
 * fixture rather than being asserted, for the reason tools/qr_reference.py
 * sets out: it is the one step where conforming encoders legitimately
 * disagree. Held fixed, the comparison covers everything the encoder actually
 * decides — the version, the mode and character count, the codewords, the
 * error correction, the block interleaving and the placement.
 *
 * Two things this deliberately does not answer, both covered elsewhere rather
 * than left silent: whether our automatic mask choice is sane
 * (QrMaskOptionTest, plus a decoder round trip at all eight), and whether the
 * other three backends agree with this one (QrBackendAgreementTest, which is
 * what carries this oracle through to the C++ core).
 */
final class QrReferenceTest extends TestCase
{
    use RequiresFfiLibrary;

    /** @return \Generator<string, array{string, string, int, int, int, string}> */
    public static function csvFixtureProvider(): \Generator
    {
        $handle = fopen(__DIR__ . '/fixtures/qr_reference.csv', 'r');
        self::assertIsResource($handle);

        fgetcsv($handle, 0, ',', '"', '');
        while (($row = fgetcsv($handle, 0, ',', '"', '')) !== false) {
            if (\count($row) < 6) {
                continue;
            }

            yield sprintf('%s ECL=%s', substr((string) $row[0], 0, 60), $row[1]) => [
                (string) $row[0],
                (string) $row[1],
                (int) $row[2],
                (int) $row[3],
                (int) $row[4],
                (string) $row[5],
            ];
        }

        fclose($handle);
    }

    #[DataProvider('csvFixtureProvider')]
    public function testTheModulesMatchAnIndependentEncoder(
        string $url,
        string $ecl,
        int $version,
        int $size,
        int $mask,
        string $expectedBits
    ): void {
        $encoder = new Encoder();
        $level = $this->level($ecl);

        $this->assertSame(
            $version,
            $encoder->getMinimumVersion($url, $level),
            'The two encoders disagree about the smallest symbol that fits'
        );

        $matrix = $encoder->encodeAtMask($url, $level, $version, $mask);

        $this->assertSame($size, $matrix->getSize());
        $this->assertSame($expectedBits, $matrix->toModuleString());
    }

    /**
     * The symbol we actually ship is the same one, at our own mask.
     *
     * A mask changes which modules are dark but not which version, so this is
     * what says the fixture is checking the symbol callers get rather than a
     * shape only the test can produce.
     */
    #[DataProvider('csvFixtureProvider')]
    public function testTheSymbolWeShipHasTheSameVersion(
        string $url,
        string $ecl,
        int $version,
        int $size,
        int $mask,
        string $expectedBits
    ): void {
        $matrix = (new Encoder())->encode($url, $this->level($ecl));

        $this->assertSame($version, $matrix->getVersion());
        $this->assertSame($size, $matrix->getSize());
    }

    /** The URL fixture without its mask, and the generated payloads: compared at our own mask. */
    public static function referenceProvider(): \Generator
    {
        yield from self::urlRows();
        yield from self::versionRows();
    }

    /** FastEncoder stops at its own maximum version. */
    public static function fastEncoderFixtureProvider(): \Generator
    {
        foreach (self::referenceProvider() as $label => $row) {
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
            if (count($row) < 6) {
                continue;
            }
            self::assertIsString($row[0]);
            $label = sprintf('%s ECL=%s', substr($row[0], 0, 60), $row[1]);
            yield $label => [$row[0], $row[1], (int)$row[2], (int)$row[3], $row[5]];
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
        $level = $this->level($ecl);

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
        $level = $this->level($ecl);
        $size = 17 + 4 * $version;

        $this->assertSame($size, $encoder->encode(str_repeat('a', $bytes), $level)->getSize());
        $this->assertSame($size + 4, $encoder->encode(str_repeat('a', $bytes + 1), $level)->getSize());
    }

    /** The C++ core has its own capacity table. */
    #[DataProvider('capacityProvider')]
    public function testFfiEncoderCapacityMatchesIso(int $version, string $ecl, int $bytes): void
    {
        $encoder = new FfiEncoder($this->requireFfiLibrary());
        $level = $this->level($ecl);
        $size = 17 + 4 * $version;

        $this->assertSame($size, $encoder->encode(str_repeat('a', $bytes), $level)->getSize());

        if ($version === 40) {
            $this->expectException(DataTooLargeException::class);
        }
        $this->assertSame($size + 4, $encoder->encode(str_repeat('a', $bytes + 1), $level)->getSize());
    }

    #[DataProvider('referenceProvider')]
    public function testEncoderMatchesReference(string $url, string $ecl, int $version, int $size, string $expectedBits): void
    {
        $encoder = new Encoder();
        $matrix = $encoder->encode($url, $this->level($ecl));

        $this->assertSame($size, $matrix->getSize(), 'Size mismatch');
        $this->assertSame($expectedBits, $matrix->toModuleString());
    }

    #[DataProvider('fastEncoderFixtureProvider')]
    public function testFastEncoderMatchesReference(string $url, string $ecl, int $version, int $size, string $expectedBits): void
    {
        $encoder = new FastEncoder();
        $matrix = $encoder->encode($url, $this->level($ecl));

        $this->assertSame($size, $matrix->getSize(), 'Size mismatch');
        $this->assertSame($expectedBits, $matrix->toModuleString());
    }

    #[DataProvider('referenceProvider')]
    public function testFfiEncoderMatchesReference(string $url, string $ecl, int $version, int $size, string $expectedBits): void
    {
        $encoder = new FfiEncoder($this->requireFfiLibrary());
        $matrix = $encoder->encode($url, $this->level($ecl));

        $this->assertSame($size, $matrix->getSize(), 'Size mismatch');
        $this->assertSame($expectedBits, $matrix->toModuleString());
    }

    /** The extension is built from the C++ core, but has its own PHP glue (#268). */
    #[DataProvider('referenceProvider')]
    public function testNativeEncoderMatchesReference(string $url, string $ecl, int $version, int $size, string $expectedBits): void
    {
        if (!extension_loaded('scanmeqr')) {
            if (getenv('SCANME_REQUIRE_EXTENSION') === '1') {
                self::fail('The scanmeqr extension is not loaded');
            }

            self::markTestSkipped('The scanmeqr extension is not loaded');
        }

        $matrix = (new NativeEncoder())->encode($url, $this->level($ecl));

        $this->assertSame($size, $matrix->getSize(), 'Size mismatch');
        $this->assertSame($expectedBits, $matrix->toModuleString());
    }

    private function level(string $ecl): ErrorCorrectionLevel
    {
        return match ($ecl) {
            'L' => ErrorCorrectionLevel::Low,
            'M' => ErrorCorrectionLevel::Medium,
            'Q' => ErrorCorrectionLevel::Quartile,
            'H' => ErrorCorrectionLevel::High,
            default => throw new \InvalidArgumentException('Unknown error correction level: ' . $ecl),
        };
    }
}
