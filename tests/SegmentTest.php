<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Tests;

use CrazyGoat\ScanMePHP\Encoding\Segment;
use PHPUnit\Framework\TestCase;

final class SegmentTest extends TestCase
{
    public function testNumericRejectsEmptyAndNonDigits(): void
    {
        foreach (['', 'A', '-1', '1.5', ' 1', "1\n"] as $data) {
            $this->assertFalse(Segment::isNumeric($data), var_export($data, true));
        }
        $this->assertTrue(Segment::isNumeric('0123456789'));
    }

    public function testAlphanumericIsTheSetOfTable5(): void
    {
        $this->assertTrue(Segment::isAlphanumeric('A $%*+-./:9'));
        foreach (['', 'a', 'A,B', "A\n"] as $data) {
            $this->assertFalse(Segment::isAlphanumeric($data), var_export($data, true));
        }
    }

    public function testKanjiRanges(): void
    {
        foreach (["\x81\x40", "\x9f\xfc", "\xe0\x40", "\xeb\xbf", "\x93\x5f\xe4\xaa"] as $data) {
            $this->assertTrue(Segment::isKanji($data), bin2hex($data));
        }
        foreach (['', "\x81\x3f", "\x82\x00", "\x81\x7f", "\x81\xfd", "\x9f\xfd", "\xe0\x3f", "\xeb\xc0", "\x93", "\x93\x5f\x93", '漢字'] as $data) {
            $this->assertFalse(Segment::isKanji($data), bin2hex($data));
        }
    }
}
