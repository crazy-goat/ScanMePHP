<?php

declare(strict_types=1);

use CrazyGoat\ScanMePHP\Renderer\PngEncoder;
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
