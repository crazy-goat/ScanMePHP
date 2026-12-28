<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Tests;

use CrazyGoat\ScanMePHP\Encoding\DataAnalyzer;
use CrazyGoat\ScanMePHP\Encoding\Mode;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DataAnalyzerTest extends TestCase
{
    /** @return iterable<string, array{string, Mode}> */
    public static function analyzeProvider(): iterable
    {
        yield 'single zero' => ['0', Mode::Numeric];
        yield 'all digits' => ['0123456789', Mode::Numeric];
        yield 'uppercase letter' => ['A', Mode::Alphanumeric];
        yield 'all symbols of the alphanumeric set' => [' $%*+-./:', Mode::Alphanumeric];
        yield 'lowercase letter' => ['a', Mode::Byte];
        yield 'character outside the set' => ['A,B', Mode::Byte];
        yield 'Shift JIS kanji' => ["\x93\x5f\xe4\xaa", Mode::Kanji];
        yield 'UTF-8 kanji' => ['漢字', Mode::Byte];
    }

    #[DataProvider('analyzeProvider')]
    public function testAnalyzePicksTheCheapestMode(string $data, Mode $expected): void
    {
        $this->assertSame($expected, (new DataAnalyzer())->analyze($data));
    }

    public function testNumericRejectsEmptyAndNonDigits(): void
    {
        $analyzer = new DataAnalyzer();

        foreach (['', 'A', '-1', '1.5', ' 1', "1\n"] as $data) {
            $this->assertFalse($analyzer->isNumeric($data), var_export($data, true));
        }
    }

    public function testKanjiRanges(): void
    {
        $analyzer = new DataAnalyzer();

        foreach (["\x81\x40", "\x9f\xfc", "\xe0\x40", "\xeb\xbf"] as $data) {
            $this->assertTrue($analyzer->isKanji($data), bin2hex($data));
        }
        foreach (["\x81\x3f", "\x82\x00", "\x81\x7f", "\x81\xfd", "\x9f\xfd", "\xe0\x3f", "\xeb\xc0", "\x93", "\x93\x5f\x93"] as $data) {
            $this->assertFalse($analyzer->isKanji($data), bin2hex($data));
        }
    }

    public function testAlphanumericAndKanjiRejectEmptyData(): void
    {
        $analyzer = new DataAnalyzer();

        $this->assertFalse($analyzer->isAlphanumeric(''));
        $this->assertFalse($analyzer->isKanji(''));
        $this->assertSame(Mode::Byte, $analyzer->analyze(''));
    }

    public function testBitsPerCharForEveryMode(): void
    {
        $analyzer = new DataAnalyzer();

        $this->assertSame(10 / 3, $analyzer->getBitsPerChar(Mode::Numeric));
        $this->assertSame(5.5, $analyzer->getBitsPerChar(Mode::Alphanumeric));
        $this->assertSame(8.0, $analyzer->getBitsPerChar(Mode::Byte));
        $this->assertSame(6.5, $analyzer->getBitsPerChar(Mode::Kanji));
    }
}
