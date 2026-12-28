<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Encoding;

use CrazyGoat\ScanMePHP\Exception\DataTooLargeException;
use CrazyGoat\ScanMePHP\Exception\InvalidDataException;

/**
 * @internal Part of the QR encoding pipeline.
 */
class DataEncoder
{
    /**
     * The mode indicator that marks a symbol as GS1, in first position.
     *
     * QR spells FNC1 as a mode rather than as data: the four bits sit ahead of
     * the first real segment and carry no character count and no payload of
     * their own. That is why this is not a case of Mode — a Mode is something
     * a segment is *in*, and nothing is ever encoded in FNC1. The separator
     * between element strings is a plain 0x1d byte inside the segment that
     * follows, exactly as in Code 128.
     *
     * ISO/IEC 18004:2015 Table 2.
     */
    private const int FNC1_FIRST_POSITION = 0b0101;

    /** What the indicator costs, which is all a caller sizing a symbol needs. */
    public const int GS1_OVERHEAD_BITS = 4;

    /**
     * @return list<int> bits
     */
    public function encode(string $data, Mode $mode, int $version): array
    {
        $bits = [];

        $modeIndicator = $mode->getModeIndicator();
        for ($i = 3; $i >= 0; $i--) {
            $bits[] = ($modeIndicator >> $i) & 1;
        }

        $charCountBits = $mode->getCharacterCountBits($version);
        $charCount = match ($mode) {
            Mode::Kanji => (int) (strlen($data) / 2),
            default => strlen($data),
        };

        for ($i = $charCountBits - 1; $i >= 0; $i--) {
            $bits[] = ($charCount >> $i) & 1;
        }

        $dataBits = match ($mode) {
            Mode::Numeric => $this->encodeNumeric($data),
            Mode::Alphanumeric => $this->encodeAlphanumeric($data),
            Mode::Byte => $this->encodeByte($data),
            Mode::Kanji => $this->encodeKanji($data),
        };

        return array_merge($bits, $dataBits);
    }

    /**
     * The same segment, announced as GS1 by four bits in front of it.
     *
     * @return list<int>
     */
    public function encodeGs1(string $data, Mode $mode, int $version): array
    {
        $bits = [];
        for ($i = 3; $i >= 0; $i--) {
            $bits[] = (self::FNC1_FIRST_POSITION >> $i) & 1;
        }

        return array_merge($bits, $this->encode($data, $mode, $version));
    }

    /**
     * The Byte mode codewords, the same as encode() and addTerminatorAndPadding() give, but
     * without an array with one element per bit.
     *
     * @return int[] exactly $totalCapacity codewords
     * @throws DataTooLargeException when $data does not fit in $totalCapacity codewords
     */
    public function encodeByteCodewords(string $data, int $version, int $totalCapacity): array
    {
        // In hex digits: mode 4, character count, data, terminator 0. This ends on a byte border.
        $countDigits = intdiv(Mode::Byte->getCharacterCountBits($version), 4);
        $bytes = (string) hex2bin(sprintf('4%0*x', $countDigits, strlen($data)) . bin2hex($data) . '0');

        if (strlen($bytes) > $totalCapacity) {
            throw DataTooLargeException::forSymbolSize(strlen($bytes) * 8 - 4, $totalCapacity * 8, 'the symbol', 'bits');
        }

        return array_values((array) unpack('C*', str_pad($bytes, $totalCapacity, "\xec\x11")));
    }

    /**
     * @return list<int> bits
     */
    private function encodeNumeric(string $data): array
    {
        return Segment::numeric($data);
    }

    /**
     * @return list<int> bits
     */
    private function encodeAlphanumeric(string $data): array
    {
        return Segment::alphanumeric($data);
    }

    /**
     * @return list<int> bits
     */
    private function encodeByte(string $data): array
    {
        return Segment::byte($data);
    }

    /**
     * @return list<int> bits
     */
    private function encodeKanji(string $data): array
    {
        // The same check as Encoder uses. No pair can be skipped: the character count includes it.
        if ($data !== '' && !Segment::isKanji($data)) {
            throw InvalidDataException::incompatibleMode('Kanji', $data);
        }

        $bits = [];

        for ($i = 0; $i < strlen($data); $i += 2) {
            $byte1 = ord($data[$i]);
            $byte2 = ord($data[$i + 1]);
            $value = ($byte1 << 8) | $byte2;

            // Convert to 13-bit value
            $value -= $value <= 0x9ffc ? 0x8140 : 0xc140;

            $value = (($value >> 8) * 0xc0) + ($value & 0xff);

            for ($j = 12; $j >= 0; $j--) {
                $bits[] = ($value >> $j) & 1;
            }
        }

        return $bits;
    }

    /**
     * @param list<int> $bits
     * @return list<int>
     */
    private function bitsToBytes(array $bits): array
    {
        $bytes = [];
        $count = count($bits);

        for ($i = 0; $i < $count; $i += 8) {
            $byte = 0;
            $bitsInThisByte = 0;
            for ($j = 0; $j < 8 && $i + $j < $count; $j++) {
                $byte = ($byte << 1) | $bits[$i + $j];
                $bitsInThisByte++;
            }
            if ($bitsInThisByte < 8) {
                $byte <<= (8 - $bitsInThisByte);
            }
            $bytes[] = $byte;
        }

        return $bytes;
    }

    /**
     * @throws DataTooLargeException when $bits do not fit in $totalCapacity codewords
     * @param list<int> $bits
     * @return list<int> the codewords
     */
    public function addTerminatorAndPadding(array $bits, int $totalCapacity): array
    {
        $totalBits = $totalCapacity * 8;
        if (count($bits) > $totalBits) {
            throw DataTooLargeException::forSymbolSize(count($bits), $totalBits, 'the symbol', 'bits');
        }

        // The terminator is up to four zero bits, then zeros up to the next byte.
        $length = (min(count($bits) + 4, $totalBits) + 7) & ~7;
        $codewords = $this->bitsToBytes(array_pad($bits, $length, 0));

        // The pad codewords 0xEC and 0x11 take turns.
        for ($i = count($codewords), $pad = 0xec; $i < $totalCapacity; $i++, $pad ^= 0xec ^ 0x11) {
            $codewords[] = $pad;
        }

        return $codewords;
    }
}
