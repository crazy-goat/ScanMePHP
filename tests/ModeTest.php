<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Tests;

use CrazyGoat\ScanMePHP\Encoding\Mode;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Expected values: ISO/IEC 18004, tables 2 (mode indicators) and 3 (count indicator widths). */
final class ModeTest extends TestCase
{
    /** @return iterable<string, array{Mode, int, array{int, int, int}}> */
    public static function modeProvider(): iterable
    {
        yield 'numeric' => [Mode::Numeric, 0b0001, [10, 12, 14]];
        yield 'alphanumeric' => [Mode::Alphanumeric, 0b0010, [9, 11, 13]];
        yield 'byte' => [Mode::Byte, 0b0100, [8, 16, 16]];
        yield 'kanji' => [Mode::Kanji, 0b1000, [8, 10, 12]];
    }

    /** @param array{int, int, int} $widths for versions 1-9, 10-26 and 27-40 */
    #[DataProvider('modeProvider')]
    public function testIndicatorAndCountWidths(Mode $mode, int $indicator, array $widths): void
    {
        $this->assertSame($indicator, $mode->getModeIndicator());

        foreach ([1 => 0, 9 => 0, 10 => 1, 26 => 1, 27 => 2, 40 => 2] as $version => $range) {
            $this->assertSame($widths[$range], $mode->getCharacterCountBits($version), "version $version");
        }
    }
}
