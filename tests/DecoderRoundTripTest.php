<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Tests;

use CrazyGoat\ScanMePHP\Encoder;
use CrazyGoat\ScanMePHP\Encoding\Mode;
use CrazyGoat\ScanMePHP\ErrorCorrectionLevel;
use CrazyGoat\ScanMePHP\Matrix;
use CrazyGoat\ScanMePHP\QRCode;
use CrazyGoat\ScanMePHP\QRCodeConfig;
use CrazyGoat\ScanMePHP\Renderer\PngRenderer;
use CrazyGoat\ScanMePHP\RenderOptions;
use CrazyGoat\ScanMePHP\Tests\Support\Decoder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

/**
 * Renders PNG symbols and reads them back with zxing-cpp.
 *
 * The other tests compare our encoders with each other or with module
 * fixtures. Only this one shows that a scanner reads the output.
 */
final class DecoderRoundTripTest extends TestCase
{
    /** Byte mode capacity per version and level (ISO/IEC 18004, table 7). */
    private const array BYTE_CAPACITY = [
        1 => ['L' => 17, 'M' => 14, 'Q' => 11, 'H' => 7],
        10 => ['L' => 271, 'M' => 213, 'Q' => 151, 'H' => 119],
        25 => ['L' => 1273, 'M' => 997, 'Q' => 715, 'H' => 535],
        40 => ['L' => 2953, 'M' => 2331, 'Q' => 1663, 'H' => 1273],
    ];

    /**
     * Without a forced mode the library encodes in byte mode. The kinds vary the content.
     */
    private const array PAYLOAD_KINDS = [
        'numeric' => '0123456789',
        'alphanumeric' => 'HELLO WORLD $%*+-./: 42 ',
        'byte' => 'https://example.com/path?q=a_b&x=~#frag;',
        'utf-8' => 'zażółć gęślą jaźń 日本語 😀 ',
    ];

    protected function setUp(): void
    {
        if (Decoder::isAvailable()) {
            return;
        }

        if (getenv('SCANME_REQUIRE_DECODER') === '1') {
            self::fail(Decoder::unavailableReason());
        }

        self::markTestSkipped(Decoder::unavailableReason());
    }

    /** @return \Generator<string, array{string, ErrorCorrectionLevel, int}> */
    public static function matrixProvider(): \Generator
    {
        $levels = [
            'L' => ErrorCorrectionLevel::Low,
            'M' => ErrorCorrectionLevel::Medium,
            'Q' => ErrorCorrectionLevel::Quartile,
            'H' => ErrorCorrectionLevel::High,
        ];

        foreach (self::BYTE_CAPACITY as $version => $capacities) {
            foreach ($levels as $name => $level) {
                foreach (self::PAYLOAD_KINDS as $kind => $alphabet) {
                    yield "v{$version} {$name} {$kind}" => [
                        self::fill($alphabet, $capacities[$name]),
                        $level,
                        $version,
                    ];
                }
            }
        }
    }

    #[DataProvider('matrixProvider')]
    public function testSymbolScansBack(string $data, ErrorCorrectionLevel $level, int $version): void
    {
        $matrix = (new Encoder())->encode($data, $level, $version);
        self::assertSame($version, $matrix->getVersion());

        $this->assertScansBack($data, $matrix);
    }

    /** @return \Generator<string, array{string, Mode}> */
    public static function modeProvider(): \Generator
    {
        yield 'numeric' => ['01234567', Mode::Numeric];
        yield 'numeric v10' => [str_repeat('0123456789', 50), Mode::Numeric];
        yield 'numeric v40' => [str_repeat('9', 7089), Mode::Numeric];
        yield 'alphanumeric' => ['HELLO WORLD', Mode::Alphanumeric];
        yield 'alphanumeric v27' => [str_repeat('AB 1$%*+-./:', 160), Mode::Alphanumeric];
        yield 'kanji' => ["\x93\x5f\xe4\xaa", Mode::Kanji];
        yield 'kanji v27' => [str_repeat("\x93\x5f\xe4\xaa", 300), Mode::Kanji];
    }

    #[DataProvider('modeProvider')]
    public function testForcedModeScansBack(string $data, Mode $mode): void
    {
        $this->assertScansBack($data, (new Encoder())->encode($data, ErrorCorrectionLevel::Low, 0, $mode));
    }

    /** @return \Generator<string, array{string}> */
    public static function zeroPayloadProvider(): \Generator
    {
        yield 'single "0"' => ['0'];
        yield 'two zeros' => ['00'];
        yield '"0" repeated 10 times' => [str_repeat('0', 10)];
    }

    #[DataProvider('zeroPayloadProvider')]
    public function testZeroOnlyPayloadScansBack(string $data): void
    {
        $this->assertScansBack($data, (new Encoder())->encode($data, ErrorCorrectionLevel::Low));
    }

    /** Light modules on a dark background, quiet zone included. */
    #[RequiresPhpExtension('gd')]
    public function testInvertedSymbolScansBack(): void
    {
        $data = 'https://github.com/crazy-goat/ScanMePHP';
        $matrix = (new Encoder())->encode($data, ErrorCorrectionLevel::Medium);
        $png = (new PngRenderer(moduleSize: 6))->render($matrix, new RenderOptions(invert: true));

        // The decoder reads both polarities, so check which one it was given.
        $image = imagecreatefromstring($png);
        self::assertNotFalse($image);
        self::assertSame(0, imagecolorsforindex($image, (int) imagecolorat($image, 0, 0))['red']);

        $this->assertPngScansBack($data, $png);
    }

    /** The public API, with whichever encoder this machine selects. */
    public function testQrCodeWithDefaultEncoderScansBack(): void
    {
        $url = 'https://github.com/crazy-goat/ScanMePHP';
        $qr = new QRCode($url, new QRCodeConfig(engine: new PngRenderer()));

        $this->assertPngScansBack($url, $qr->render());
    }

    private function assertScansBack(string $data, Matrix $matrix): void
    {
        $this->assertPngScansBack($data, (new PngRenderer(moduleSize: 6))->render($matrix, new RenderOptions()));
    }

    /** Bytes, not text: the library writes no ECI, so a decoder guesses the charset. */
    private function assertPngScansBack(string $data, string $png): void
    {
        $symbols = Decoder::decode($png);

        self::assertCount(1, $symbols);
        self::assertSame('QR Code', $symbols[0]['format']);
        self::assertTrue($symbols[0]['valid']);
        self::assertSame(array_values(unpack('C*', $data) ?: []), $symbols[0]['bytes']);
    }

    /** $alphabet repeated to exactly $bytes bytes, never cutting a character. */
    private static function fill(string $alphabet, int $bytes): string
    {
        $data = mb_strcut(str_repeat($alphabet, intdiv($bytes, \strlen($alphabet)) + 1), 0, $bytes, 'UTF-8');

        return $data . str_repeat('.', $bytes - \strlen($data));
    }
}
