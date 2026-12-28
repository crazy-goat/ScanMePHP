<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Renderer;

use CrazyGoat\ScanMePHP\Exception\InvalidConfigurationException;
use CrazyGoat\ScanMePHP\Exception\RenderException;
use CrazyGoat\ScanMePHP\Matrix;
use CrazyGoat\ScanMePHP\RendererInterface;
use CrazyGoat\ScanMePHP\RenderOptions;

/**
 * Raster output through ext-gd: several formats, colours and ASCII labels.
 * Modules are always square.
 */
class GdRenderer implements RendererInterface
{
    use ValidatesColor;

    /** Widest (and tallest) image in pixels that is rendered. */
    private const int MAX_IMAGE_SIZE = 20000;

    /** The WebP format cannot store a larger side. */
    private const int MAX_WEBP_SIZE = 16383;

    /** Largest of the built-in GD fonts. */
    private const int FONT = 5;

    /** Blank pixels around the label. */
    private const int LABEL_PADDING = 2;

    /**
     * @param int $moduleSize Pixels per module
     * @param int|null $quality 0-100 for JPEG, WebP and AVIF, null for the GD default.
     *        PNG and GIF ignore it.
     *
     * @throws InvalidConfigurationException when $moduleSize is below 1
     * @throws \InvalidArgumentException when $quality is outside 0-100
     */
    public function __construct(
        private readonly GdFormat $format = GdFormat::Png,
        private readonly int $moduleSize = 10,
        private readonly ?int $quality = null,
    ) {
        if ($this->moduleSize <= 0) {
            throw InvalidConfigurationException::invalidModuleSize($this->moduleSize);
        }
        if ($this->quality !== null && ($this->quality < 0 || $this->quality > 100)) {
            throw new \InvalidArgumentException('GD quality must be between 0 and 100, got ' . $this->quality);
        }
    }

    public function getContentType(): string
    {
        return $this->format->contentType();
    }

    /**
     * @throws RenderException when ext-gd or the format is missing, the label is not printable
     *     ASCII, a colour is not #RRGGBB or GD fails
     * @throws InvalidConfigurationException when a side would be over 20000 pixels (WebP: 16383)
     */
    public function render(Matrix $matrix, RenderOptions $options): string
    {
        $this->assertFormatSupported();

        $label = $options->label ?? '';
        if (preg_match('/^[\x20-\x7E]*$/D', $label) !== 1) {
            throw RenderException::unsupportedOperation(
                'GD renderer draws only printable ASCII labels, use SvgRenderer for other characters'
            );
        }

        $foreground = $this->rgb($options->getEffectiveForegroundColor());
        $background = $this->rgb($options->getEffectiveBackgroundColor());

        $size = $matrix->getSize();
        $mod = $this->moduleSize;
        $symbolPixels = ($size + 2 * $options->margin) * $mod; // a float on integer overflow

        // A label wider than the symbol widens the image instead of being clipped.
        $width = $symbolPixels;
        $height = $symbolPixels;
        $labelWidth = 0;
        if ($label !== '') {
            $labelWidth = \strlen($label) * imagefontwidth(self::FONT);
            $width = max($width, $labelWidth + 2 * self::LABEL_PADDING);
            $height += imagefontheight(self::FONT) + 2 * self::LABEL_PADDING;
        }
        $maxSize = $this->format === GdFormat::Webp ? self::MAX_WEBP_SIZE : self::MAX_IMAGE_SIZE;
        if ($width > $maxSize || $height > $maxSize) {
            throw InvalidConfigurationException::imageTooLarge($maxSize);
        }

        // Neither side is below 1: the symbol has at least 21 modules of at least 1 pixel. PHPStan
        // cannot tell, the margin is a plain int.
        $width = max(1, (int) $width);
        $height = max(1, $height);

        // PNG and GIF keep a palette image; WebP and AVIF require true colour.
        $image = match ($this->format) {
            GdFormat::Png, GdFormat::Gif => imagecreate($width, $height),
            default => imagecreatetruecolor($width, $height),
        };
        if ($image === false) {
            throw RenderException::renderingFailed('GD could not create the image');
        }

        $backgroundIndex = (int) imagecolorallocate($image, ...$background);
        $foregroundIndex = (int) imagecolorallocate($image, ...$foreground);
        imagefilledrectangle($image, 0, 0, (int) $width - 1, $height - 1, $backgroundIndex);

        // One rectangle per run of dark modules; rows are joined with "\n" so a
        // run never crosses a row.
        preg_match_all(
            '/1+/',
            implode("\n", str_split($matrix->toModuleString(), $size)),
            $runs,
            PREG_OFFSET_CAPTURE
        );
        $left = intdiv((int) $width - $symbolPixels, 2) + $options->margin * $mod;
        $top = $options->margin * $mod;
        foreach ($runs[0] as [$run, $offset]) {
            $x = $left + ($offset % ($size + 1)) * $mod;
            $y = $top + intdiv($offset, $size + 1) * $mod;
            imagefilledrectangle($image, $x, $y, $x + \strlen($run) * $mod - 1, $y + $mod - 1, $foregroundIndex);
        }

        if ($label !== '') {
            imagestring(
                $image,
                self::FONT,
                intdiv((int) $width - $labelWidth, 2),
                $symbolPixels + self::LABEL_PADDING,
                $label,
                $foregroundIndex
            );
        }

        return $this->encode($image);
    }

    private function assertFormatSupported(): void
    {
        if (!\extension_loaded('gd')) {
            throw RenderException::renderingFailed('GdRenderer requires ext-gd');
        }

        $type = match ($this->format) {
            GdFormat::Png => IMG_PNG,
            GdFormat::Jpeg => IMG_JPG,
            GdFormat::Webp => IMG_WEBP,
            GdFormat::Gif => IMG_GIF,
            GdFormat::Avif => IMG_AVIF,
        };
        if ((imagetypes() & $type) === 0) {
            throw RenderException::renderingFailed(
                sprintf('the installed GD has no %s support', $this->format->name)
            );
        }
    }

    /** @return array{int<0, 255>, int<0, 255>, int<0, 255>} */
    private function rgb(string $color): array
    {
        $color = $this->validColor($color);

        return [
            (int) hexdec(substr($color, 1, 2)) & 255,
            (int) hexdec(substr($color, 3, 2)) & 255,
            (int) hexdec(substr($color, 5, 2)) & 255,
        ];
    }

    private function encode(\GdImage $image): string
    {
        $quality = $this->quality ?? -1;

        // A stream, not the output buffer: a warning printed by GD must not end up in the data.
        $stream = fopen('php://memory', 'w+b');
        if ($stream === false) {
            throw RenderException::renderingFailed('GD could not open a memory stream');
        }
        try {
            $written = match ($this->format) {
                GdFormat::Png => imagepng($image, $stream),
                GdFormat::Jpeg => imagejpeg($image, $stream, $quality),
                GdFormat::Webp => imagewebp($image, $stream, $quality),
                GdFormat::Gif => imagegif($image, $stream),
                GdFormat::Avif => imageavif($image, $stream, $quality),
            };
            $data = (string) stream_get_contents($stream, -1, 0);
        } finally {
            fclose($stream);
        }

        if (!$written || $data === '') {
            throw RenderException::renderingFailed(sprintf('GD could not write the %s image', $this->format->name));
        }

        return $data;
    }
}
