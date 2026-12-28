<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Tests;

use CrazyGoat\ScanMePHP\Encoding\DataEncoder;
use CrazyGoat\ScanMePHP\Encoding\Mode;
use CrazyGoat\ScanMePHP\Exception\DataTooLargeException;
use CrazyGoat\ScanMePHP\Exception\InvalidDataException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class DataEncoderTest extends TestCase
{
    /** @return iterable<string, array{string, Mode, string}> */
    public static function codewordProvider(): iterable
    {
        // ISO/IEC 18004, Annex I: "01234567" in a 1-M symbol.
        yield 'numeric' => ['01234567', Mode::Numeric, '10200c566180ec11ec11ec11ec11ec11'];
        // thonky.com QR code tutorial: "HELLO WORLD" in a 1-M symbol.
        yield 'alphanumeric' => ['HELLO WORLD', Mode::Alphanumeric, '205b0b78d172dc4d4340ec11ec11ec11'];
        // By hand: 0100, 00000001, 01000001, terminator, pad codewords.
        yield 'byte' => ['A', Mode::Byte, '401410ec11ec11ec11ec11ec11ec11ec'];
        // Characters 935F and E4AA from the Kanji mode example of ISO/IEC 18004,
        // which become the 13-bit values 0D9F and 1AAA.
        yield 'kanji' => ["\x93\x5f\xe4\xaa", Mode::Kanji, '8026cfeaa800ec11ec11ec11ec11ec11'];
    }

    #[DataProvider('codewordProvider')]
    public function testDataCodewords(string $data, Mode $mode, string $expected): void
    {
        $encoder = new DataEncoder();
        $codewords = $encoder->addTerminatorAndPadding($encoder->encode($data, $mode, 1), 16);

        $this->assertSame($expected, bin2hex(pack('C*', ...$codewords)));
    }

    public function testPaddingAcceptsBitsThatFillTheCapacity(): void
    {
        $this->assertSame([0xff, 0xff], (new DataEncoder())->addTerminatorAndPadding(array_fill(0, 16, 1), 2));
    }

    public function testPaddingRejectsBitsAboveTheCapacity(): void
    {
        $this->expectException(DataTooLargeException::class);
        $this->expectExceptionMessage('Data needs 17 bits but the symbol holds 16');

        (new DataEncoder())->addTerminatorAndPadding(array_fill(0, 17, 1), 2);
    }

    public function testKanjiEncodesValidPairs(): void
    {
        // 4 bits of mode, 8 bits of count, 13 bits per pair
        $this->assertCount(38, (new DataEncoder())->encode("\x93\x5f\xe4\xaa", Mode::Kanji, 1));
    }

    #[TestWith(['AB'])]
    #[TestWith(["\x93\x5fAB"])]
    #[TestWith(["\x93\x5f\x93"])]
    #[TestWith(["\x82\x00"])]
    #[TestWith(["\x81\x7f"])]
    public function testKanjiRejectsInvalidBytePair(string $data): void
    {
        $this->expectException(InvalidDataException::class);

        (new DataEncoder())->encode($data, Mode::Kanji, 1);
    }
}
