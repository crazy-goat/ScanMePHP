<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Tests;

use CrazyGoat\ScanMePHP\Renderer\PngEncoder;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class PngEncoderTest extends TestCase
{
    public function testEveryEntryPointProducesTheSameImage(): void
    {
        $encoder = new PngEncoder();
        $bitmap = [];
        for ($y = 0; $y < 5; $y++) {
            for ($x = 0; $x < 11; $x++) {
                $bitmap[$y][$x] = ($x * $y) % 3 === 0;
            }
        }
        $png = $encoder->encode($bitmap, 11, 5);
        $raw = (string) gzuncompress(substr($png, 41, -16));

        $this->assertSame(5 * 3, strlen($raw));
        $this->assertSame("\x00\x00\x1f", substr($raw, 0, 3));
        $this->assertSame($png, $encoder->encodeStreaming(static fn (int $y): array => $bitmap[$y], 11, 5));
        $this->assertSame($png, $encoder->encodeScanlines($raw, 11, 5));
        $this->assertSame($png, $encoder->encodeChunks(str_split($raw, 4), 11, 5));
    }

    public function testEveryChunkHasAValidCrcAndTheImageDataInflates(): void
    {
        $encoder = new PngEncoder();
        // 2 rows of filter byte + 2 bytes
        $raw = "\x00\xF0\x0F\x00\x0F\xF0";
        $images = [
            ['IHDR', 'IDAT', 'IEND'],
            ['IHDR', 'PLTE', 'IDAT', 'IEND'],
        ];
        $pngs = [
            $encoder->encodeScanlines($raw, 16, 2),
            $encoder->encodeChunks([$raw], 16, 2, palette: "\x11\x22\x33\xFF\xFF\xFF"),
        ];

        foreach ($pngs as $i => $png) {
            $this->assertSame("\x89PNG\r\n\x1a\n", substr($png, 0, 8));
            $chunks = [];
            for ($offset = 8; $offset < strlen($png); $offset += 12 + $length) {
                $length = (int) hexdec(bin2hex(substr($png, $offset, 4)));
                $typeAndData = substr($png, $offset + 4, 4 + $length);
                $this->assertSame(hash('crc32b', $typeAndData, true), substr($png, $offset + 8 + $length, 4));
                $chunks[substr($typeAndData, 0, 4)] = substr($typeAndData, 4);
            }

            $this->assertSame($images[$i], array_keys($chunks));
            $this->assertSame($raw, gzuncompress($chunks['IDAT']));
        }
    }

    public function testStreamingDoesNotBufferTheImage(): void
    {
        // 8192 rows of 1 + 256 bytes: about 2 MB of raw scanlines
        $row = array_fill(0, 2048, false);
        $encoder = new PngEncoder();

        memory_reset_peak_usage();
        $before = memory_get_usage();
        $encoder->encodeStreaming(static fn (int $y): array => $row, 2048, 8192);

        $this->assertLessThan(1024 * 1024, memory_get_peak_usage() - $before);
    }

    public function testChunksOfTheWrongTotalLengthAreRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Expected 2 bytes');

        (new PngEncoder())->encodeChunks(["\x00"], 8, 1);
    }
}
