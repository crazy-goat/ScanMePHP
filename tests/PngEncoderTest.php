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

    public function testChunksOfTheWrongTotalLengthAreRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Expected 2 bytes');

        (new PngEncoder())->encodeChunks(["\x00"], 8, 1);
    }
}
