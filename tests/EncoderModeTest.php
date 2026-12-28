<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Tests;

use CrazyGoat\ScanMePHP\Encoder;
use CrazyGoat\ScanMePHP\Encoding\DataEncoder;
use CrazyGoat\ScanMePHP\Encoding\Mode;
use CrazyGoat\ScanMePHP\ErrorCorrectionLevel;
use CrazyGoat\ScanMePHP\Exception\DataTooLargeException;
use CrazyGoat\ScanMePHP\Exception\InvalidDataException;
use CrazyGoat\ScanMePHP\QRCode;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The `$forcedMode` argument of Encoder (#84). */
final class EncoderModeTest extends TestCase
{
    private const array ALPHABETS = [
        'Numeric' => '0123456789',
        'Alphanumeric' => '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ $%*+-./:',
        'Kanji' => "\x93\x5f\xe4\xaa\x81\x40\x9f\xfc\xe0\x40\xeb\xbf",
    ];

    /**
     * qr_reference_modes.csv comes from Nayuki's qrcodegen, see tools/qr_reference.py.
     * Every symbol is filled to capacity, so this also checks the capacity table.
     */
    public function testMatchesTheReferenceAtExactCapacity(): void
    {
        $rows = array_slice(file(__DIR__ . '/fixtures/qr_reference_modes.csv', FILE_IGNORE_NEW_LINES) ?: [], 1);
        self::assertCount(3 * 40 * 4, $rows);

        $levels = [
            'L' => ErrorCorrectionLevel::Low,
            'M' => ErrorCorrectionLevel::Medium,
            'Q' => ErrorCorrectionLevel::Quartile,
            'H' => ErrorCorrectionLevel::High,
        ];
        $modes = ['Numeric' => Mode::Numeric, 'Alphanumeric' => Mode::Alphanumeric, 'Kanji' => Mode::Kanji];
        $encoder = new Encoder();

        foreach ($rows as $row) {
            [$name, $ecl, $version, $characters, $hash] = explode(',', $row);
            $alphabet = self::ALPHABETS[$name];
            $length = (int) $characters * ($name === 'Kanji' ? 2 : 1);
            $data = substr(str_repeat($alphabet, intdiv($length, strlen($alphabet)) + 1), 0, $length);
            $level = $levels[$ecl];
            $label = "{$name} {$version}-{$ecl}";

            $matrix = $encoder->encode($data, $level, 0, $modes[$name]);
            self::assertSame((int) $version, $matrix->getVersion(), $label);
            self::assertSame($hash, hash('sha256', $matrix->toModuleString()), $label);

            $more = $data . substr($alphabet, 0, $name === 'Kanji' ? 2 : 1);
            self::assertFalse($encoder->validateDataFits($more, (int) $version, $level, $modes[$name]), $label);
        }
    }

    /** @return iterable<string, array{string, Mode}> */
    public static function unfitProvider(): iterable
    {
        yield 'letter in Numeric' => ['12a', Mode::Numeric];
        yield 'trailing newline in Numeric' => ["12\n", Mode::Numeric];
        yield 'lower case in Alphanumeric' => ['abc', Mode::Alphanumeric];
        yield 'ASCII in Kanji' => ['AB', Mode::Kanji];
        yield 'odd length in Kanji' => ["\x93\x5f\x93", Mode::Kanji];
        yield 'bad trail byte in Kanji' => ["\x82\x00", Mode::Kanji];
    }

    #[DataProvider('unfitProvider')]
    public function testDataThatDoesNotFitTheModeThrows(string $data, Mode $mode): void
    {
        $this->expectException(InvalidDataException::class);
        $this->expectExceptionMessage(sprintf('Data of %d bytes is incompatible with forced encoding mode: %s', strlen($data), $mode->name));

        (new Encoder())->encode($data, ErrorCorrectionLevel::Low, 0, $mode);
    }

    public function testNoModeMeansByte(): void
    {
        $encoder = new Encoder();
        $data = str_repeat('1', 40);
        $default = $encoder->encode($data, ErrorCorrectionLevel::Medium);

        self::assertSame(
            $default->toModuleString(),
            $encoder->encode($data, ErrorCorrectionLevel::Medium, 0, Mode::Byte)->toModuleString()
        );
        self::assertSame(3, $default->getVersion());
        self::assertSame(2, QRCode::getMinimumVersion($data, ErrorCorrectionLevel::Medium, Mode::Numeric));
    }

    public function testFixedVersionTooSmallForTheModeThrows(): void
    {
        $this->expectException(DataTooLargeException::class);
        $this->expectExceptionMessage('does not fit in version 1 with error correction level Low. Minimum required version: 2');

        (new Encoder())->encode(str_repeat('1', 42), ErrorCorrectionLevel::Low, 1, Mode::Numeric);
    }

    /** encodeByteCodewords() gives the same as the bit by bit path, up to exact capacity. */
    public function testByteCodewordsMatchTheBitPath(): void
    {
        $encoder = new DataEncoder();

        foreach ([[1, 19, [1, 16, 17]], [10, 274, [1, 200, 271]], [40, 2956, [1, 2000, 2953]]] as [$version, $capacity, $lengths]) {
            foreach ($lengths as $length) {
                $data = substr(str_repeat("\x00\xffab", $length), 0, $length);

                self::assertSame(
                    $encoder->addTerminatorAndPadding($encoder->encode($data, Mode::Byte, $version), $capacity),
                    $encoder->encodeByteCodewords($data, $version, $capacity)
                );
            }
        }

        $this->expectException(DataTooLargeException::class);
        $this->expectExceptionMessage('Data needs 156 bits but the symbol holds 152');
        $encoder->encodeByteCodewords(str_repeat('a', 18), 1, 19);
    }
}
