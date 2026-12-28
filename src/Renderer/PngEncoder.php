<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Renderer;

use CrazyGoat\ScanMePHP\Exception\RenderException;

/**
 * Minimal PNG encoder for 1-bit images.
 *
 * Builds a valid PNG file from a boolean pixel grid:
 *   PNG Signature (8B) + IHDR (25B) + IDAT (variable) + IEND (12B)
 *
 * Uses color type 0 (grayscale) or, with a palette, 3 (indexed); bit depth 1.
 * Each scanline: filter byte (0x00 = None) + packed pixel bits (MSB first).
 * In 1-bit grayscale: 0 = black, 1 = white.
 */
final class PngEncoder
{
    private const string PNG_SIGNATURE = "\x89PNG\r\n\x1a\n";

    /** zlib's own default, spelled out so the output does not depend on the library build. */
    private const int DEFAULT_COMPRESSION_LEVEL = 6;

    /**
     * Encode a boolean pixel grid into a PNG binary string.
     *
     * @param bool[][] $bitmap 2D array [y][x], true = dark (black), false = light (white)
     * @param int $width Image width in pixels
     * @param int $height Image height in pixels
     * @return string Raw PNG binary data
     */
    public function encode(array $bitmap, int $width, int $height): string
    {
        return $this->encodeStreaming(static fn (int $y): array => $bitmap[$y], $width, $height);
    }

    /**
     * IHDR chunk: 13 bytes of image metadata.
     *
     * Layout: width(4B) + height(4B) + bitDepth(1B) + colorType(1B)
     *       + compression(1B) + filter(1B) + interlace(1B)
     */
    private function buildIhdrChunk(int $width, int $height, bool $indexed): string
    {
        $data = pack('NN', $width, $height)  // width, height as 4-byte big-endian unsigned
            . "\x01"   // bit depth: 1
            . ($indexed ? "\x03" : "\x00")   // color type: 3 (indexed) or 0 (grayscale)
            . "\x00"   // compression method: 0 (deflate)
            . "\x00"   // filter method: 0 (adaptive, only option)
            . "\x00";  // interlace method: 0 (no interlace)

        return $this->buildChunk('IHDR', $data);
    }

    /**
     * Encode with a callback that provides one pixel row at a time. Each row is
     * packed and compressed immediately, so only the current row and the
     * compressed output are held in memory.
     *
     * @param callable(int $y): bool[] $scanlineCallback Function that returns scanline array for given Y
     * @param int $width Image width in pixels
     * @param int $height Image height in pixels
     * @return string Raw PNG binary data
     */
    public function encodeStreaming(callable $scanlineCallback, int $width, int $height): string
    {
        $scanlines = (function () use ($scanlineCallback, $width, $height): iterable {
            for ($y = 0; $y < $height; $y++) {
                yield $this->packScanline($scanlineCallback($y), $width);
            }
        })();

        return $this->encodeChunks($scanlines, $width, $height);
    }

    /**
     * Encode pre-filtered scanlines: the caller supplies the raw deflate input,
     * i.e. for every row a PNG filter-type byte followed by ceil(width/8) bytes
     * of 1-bit pixels (MSB first, 0 = black, 1 = white).
     *
     * @param string $rawScanlines height × (1 + ceil(width/8)) bytes
     * @param int $compressionLevel zlib level 0–9 (-1 = zlib default)
     */
    public function encodeScanlines(
        string $rawScanlines,
        int $width,
        int $height,
        int $compressionLevel = self::DEFAULT_COMPRESSION_LEVEL,
    ): string {
        return $this->encodeChunks([$rawScanlines], $width, $height, $compressionLevel);
    }

    /**
     * Same input as encodeScanlines(), but split into pieces of any length, which
     * are compressed one by one. A generator keeps the raw image out of memory.
     *
     * @internal Used by PngRenderer.
     *
     * @param iterable<string> $chunks Together height × (1 + ceil(width/8)) bytes
     * @param int $compressionLevel zlib level 0–9 (-1 = zlib default)
     * @param string|null $palette Two RGB triples (6 bytes) for pixel values 0
     *        and 1; null writes a grayscale image
     */
    public function encodeChunks(
        iterable $chunks,
        int $width,
        int $height,
        int $compressionLevel = self::DEFAULT_COMPRESSION_LEVEL,
        ?string $palette = null,
    ): string {
        $context = deflate_init(ZLIB_ENCODING_DEFLATE, ['level' => $compressionLevel]);
        if ($context === false) {
            throw RenderException::renderingFailed('deflate_init() failed while encoding PNG data');
        }

        $compressed = '';
        $length = 0;
        foreach ($chunks as $chunk) {
            $length += \strlen($chunk);
            $compressed .= $this->deflate($context, $chunk, ZLIB_NO_FLUSH);
        }

        $expected = $height * (1 + intdiv($width + 7, 8));
        if ($length !== $expected) {
            throw new \InvalidArgumentException(sprintf(
                'Expected %d bytes of scanline data for a %d×%d 1-bit image, got %d',
                $expected,
                $width,
                $height,
                $length
            ));
        }

        $compressed .= $this->deflate($context, '', ZLIB_FINISH);

        return self::PNG_SIGNATURE
            . $this->buildIhdrChunk($width, $height, $palette !== null)
            . ($palette === null ? '' : $this->buildChunk('PLTE', $palette))
            . $this->buildChunk('IDAT', $compressed)
            . $this->buildIendChunk();
    }

    private function deflate(\DeflateContext $context, string $data, int $flushMode): string
    {
        $out = deflate_add($context, $data, $flushMode);
        if ($out === false) {
            throw RenderException::renderingFailed('deflate_add() failed while encoding PNG data');
        }

        return $out;
    }

    /**
     * Turn one boolean pixel row into a scanline with filter type None.
     *
     * @param bool[] $row true = dark (black)
     */
    private function packScanline(array $row, int $width): string
    {
        $scanline = "\x00"; // filter type: None

        for ($byteIndex = 0, $n = intdiv($width + 7, 8); $byteIndex < $n; $byteIndex++) {
            $byte = 0;
            for ($bit = 0; $bit < 8; $bit++) {
                $x = $byteIndex * 8 + $bit;
                // true = dark = black = bit value 0; padding bits stay white
                if ($x >= $width || !$row[$x]) {
                    $byte |= (0x80 >> $bit);
                }
            }
            $scanline .= chr($byte);
        }

        return $scanline;
    }

    /**
     * Pack a string of '0'/'1' characters (length = 8 × $bytes) into bytes,
     * MSB first. GMP parses binary text ~2× faster than the bindec() fallback,
     * which works on 56-bit chunks to stay within a PHP int; both produce
     * identical bytes. Pass $useGmp explicitly only in tests.
     */
    public static function packBits(string $bits, int $bytes, ?bool $useGmp = null): string
    {
        if ($useGmp ?? \function_exists('gmp_init')) {
            return str_pad(gmp_export(gmp_init($bits, 2)), $bytes, "\0", STR_PAD_LEFT);
        }

        $out = '';
        for ($i = 0, $n = \strlen($bits); $i < $n; $i += 56) {
            $chunk = substr($bits, $i, 56);
            $out .= substr(pack('J', (int) bindec($chunk)), 8 - intdiv(\strlen($chunk), 8));
        }

        return $out;
    }

    /**
     * IEND chunk: marks end of PNG. Empty data.
     */
    private function buildIendChunk(): string
    {
        return $this->buildChunk('IEND', '');
    }

    /**
     * Build a PNG chunk: length(4B) + type(4B) + data + CRC(4B).
     *
     * CRC is calculated over type + data (not length).
     */
    private function buildChunk(string $type, string $data): string
    {
        $length = pack('N', strlen($data));
        $crc = pack('N', crc32($type . $data));

        return $length . $type . $data . $crc;
    }
}
