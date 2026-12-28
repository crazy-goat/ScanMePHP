<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Renderer;

use CrazyGoat\ScanMePHP\Exception\InvalidConfigurationException;
use CrazyGoat\ScanMePHP\Exception\RenderException;
use CrazyGoat\ScanMePHP\Matrix;
use CrazyGoat\ScanMePHP\RendererInterface;
use CrazyGoat\ScanMePHP\RenderOptions;

class PngRenderer implements RendererInterface
{
    use ValidatesColor;

    /** Widest (and tallest) image in pixels that is rendered. */
    private const MAX_IMAGE_SIZE = 20000;

    private readonly PngEncoder $encoder;

    /**
     * @param int $moduleSize Pixels per module
     * @param int $compressionLevel zlib level 0–9 for the IDAT stream. Scanlines
     *        are stored with the PNG "Up" filter so every repeated pixel row is
     *        all zeros; level 1 already shrinks that to a few KB and is ~7×
     *        faster than zlib's default 6 (v10: 31 vs 206 µs for 2.4 vs 1.5 KB).
     *
     * @throws \InvalidArgumentException when $compressionLevel is outside 0-9
     * @throws InvalidConfigurationException when $moduleSize is below 1
     */
    public function __construct(
        private readonly int $moduleSize = 10,
        private readonly int $compressionLevel = 1,
    ) {
        if ($this->compressionLevel < 0 || $this->compressionLevel > 9) {
            throw new \InvalidArgumentException('PNG compression level must be between 0 and 9, got ' . $this->compressionLevel);
        }
        if ($this->moduleSize < 1) {
            throw InvalidConfigurationException::invalidModuleSize($this->moduleSize);
        }
        $this->encoder = new PngEncoder();
    }

    public function getContentType(): string
    {
        return 'image/png';
    }

    /**
     * @throws RenderException when a label is set, a colour is not #RRGGBB or compression fails
     * @throws InvalidConfigurationException when the image would be wider than 20000 pixels
     */
    public function render(Matrix $matrix, RenderOptions $options): string
    {
        if ($options->label !== null && $options->label !== '') {
            throw RenderException::unsupportedOperation(
                'PNG renderer does not support labels — text rendering requires a font engine'
            );
        }

        $size = $matrix->getSize();
        $margin = $options->margin;
        $mod = $this->moduleSize;
        $totalModules = $size + (2 * $margin);
        $totalPixels = $totalModules * $mod; // a float on integer overflow
        if ($totalPixels > self::MAX_IMAGE_SIZE) {
            throw InvalidConfigurationException::imageTooLarge(self::MAX_IMAGE_SIZE);
        }
        $bytesPerRow = intdiv($totalPixels + 7, 8);

        // Default black and white stays a grayscale image. Any other pair of
        // colours is a palette image: index 0 = foreground, 1 = background.
        $foreground = strtoupper($this->validColor($options->getEffectiveForegroundColor()));
        $background = strtoupper($this->validColor($options->getEffectiveBackgroundColor()));
        $whiteOnBlack = $foreground === '#FFFFFF' && $background === '#000000';
        $palette = $whiteOnBlack || ($foreground === '#000000' && $background === '#FFFFFF')
            ? null
            : (string) hex2bin(substr($foreground, 1) . substr($background, 1));

        // Each module row becomes one real scanline (filter 0 = None) followed
        // by $mod - 1 scanlines using filter 2 = Up with all-zero bytes, which
        // PNG decodes as "same as the row above". Pixels are first written as
        // text ('0' = black, '1' = white in grayscale, or the palette index),
        // then packed.
        $dark = str_repeat($whiteOnBlack ? '1' : '0', $mod);
        $light = str_repeat($whiteOnBlack ? '0' : '1', $mod);
        $pixels = ['0' => $light, '1' => $dark];
        $side = str_repeat($light, $margin);
        $padding = str_repeat('1', $bytesPerRow * 8 - $totalPixels); // spare bits are never shown

        $scanlines = $this->scanlines($matrix, $margin, $pixels, $side, $light, $padding, $bytesPerRow);

        return $this->encoder->encodeChunks($scanlines, $totalPixels, $totalPixels, $this->compressionLevel, $palette);
    }

    /**
     * The filtered scanlines, one module row at a time.
     *
     * @param array<int, string> $pixels Module byte ('0'/'1') to pixel text
     * @return iterable<string>
     */
    private function scanlines(
        Matrix $matrix,
        int $margin,
        array $pixels,
        string $side,
        string $light,
        string $padding,
        int $bytesPerRow,
    ): iterable {
        $size = $matrix->getSize();
        $up = "\x02" . str_repeat("\0", $bytesPerRow);
        $repeat = str_repeat($up, $this->moduleSize - 1);

        // The quiet zone is one light row followed by nothing but repeats of it.
        $quietFirst = "\x00" . PngEncoder::packBits(str_repeat($light, $size + 2 * $margin) . $padding, $bytesPerRow)
            . $repeat;
        $quietNext = $up . $repeat;

        for ($i = 0; $i < $margin; $i++) {
            yield $i === 0 ? $quietFirst : $quietNext;
        }

        $modules = $matrix->toModuleString();
        for ($y = 0, $offset = 0; $y < $size; $y++, $offset += $size) {
            $bits = $side . strtr(substr($modules, $offset, $size), $pixels) . $side . $padding;
            yield "\x00" . PngEncoder::packBits($bits, $bytesPerRow) . $repeat;
        }

        for ($i = 0; $i < $margin; $i++) {
            yield $i === 0 ? $quietFirst : $quietNext;
        }
    }
}
