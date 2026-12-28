<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Tests;

use CrazyGoat\ScanMePHP\Encoding\DataEncoder;
use CrazyGoat\ScanMePHP\Encoding\Mode;
use CrazyGoat\ScanMePHP\Exception\InvalidDataException;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

class DataEncoderTest extends TestCase
{
    public function testKanjiEncodesValidPairs(): void
    {
        // 4 bits of mode, 8 bits of count, 13 bits per pair
        $this->assertCount(38, (new DataEncoder())->encode("\x93\x5f\xe4\xaa", Mode::Kanji, 1));
    }

    #[TestWith(['AB'])]
    #[TestWith(["\x93\x5fAB"])]
    #[TestWith(["\x93\x5f\x93"])]
    public function testKanjiRejectsInvalidBytePair(string $data): void
    {
        $this->expectException(InvalidDataException::class);

        (new DataEncoder())->encode($data, Mode::Kanji, 1);
    }
}
