<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Renderer;

use CrazyGoat\ScanMePHP\Exception\InvalidConfigurationException;
use CrazyGoat\ScanMePHP\Exception\RenderException;
use CrazyGoat\ScanMePHP\Matrix;
use CrazyGoat\ScanMePHP\RendererInterface;
use CrazyGoat\ScanMePHP\RenderOptions;

/**
 * Raster output through ext-imagick: several formats, colours and labels.
 * Modules are always square. A PDF holds the raster image, not vector paths.
 */
class ImagickRenderer implements RendererInterface
{
    use ValidatesColor;

    /**
     * Widest (and tallest) image in pixels that is rendered. ImageMagick memory is not
     * counted by memory_limit, and this size already needs up to about 3.3 GB.
     */
    private const int MAX_IMAGE_SIZE = 10000;

    private const int FONT_SIZE = 15;

    /** Blank pixels around the label. */
    private const int LABEL_PADDING = 2;

    /**
     * @param int $moduleSize Pixels per module
     * @param int|null $quality 0-100 for JPEG, WebP and AVIF, null for the ImageMagick default.
     *        0 is the lowest quality, the same as 1. The other formats ignore it.
     *        For WebP, some ImageMagick 6 versions (for example 6.9.12) apply only 100.
     * @param string|null $font Path of a font file for the label, null for the ImageMagick default
     *
     * @throws InvalidConfigurationException when $moduleSize is below 1
     * @throws \InvalidArgumentException when $quality is outside 0-100
     */
    public function __construct(
        private readonly ImagickFormat $format = ImagickFormat::Png,
        private readonly int $moduleSize = 10,
        private readonly ?int $quality = null,
        private readonly ?string $font = null,
    ) {
        if ($this->moduleSize <= 0) {
            throw InvalidConfigurationException::invalidModuleSize($this->moduleSize);
        }
        if ($this->quality !== null && ($this->quality < 0 || $this->quality > 100)) {
            throw new \InvalidArgumentException('Imagick quality must be between 0 and 100, got ' . $this->quality);
        }
    }

    public function getContentType(): string
    {
        return $this->format->contentType();
    }

    /**
     * @throws RenderException when ext-imagick or the format is missing, the label is not one line
     *     of valid UTF-8, the font file is missing, a colour is not #RRGGBB or ImageMagick fails
     * @throws InvalidConfigurationException when a side would be over 10000 pixels
     */
    public function render(Matrix $matrix, RenderOptions $options): string
    {
        $this->assertFormatSupported();

        $label = $options->label ?? '';
        // A line break or another control character would break the one-line layout.
        if (preg_match('/^\P{Cc}*$/Du', $label) !== 1) {
            throw RenderException::unsupportedOperation(
                'Imagick renderer draws only one line of valid UTF-8 text as a label'
            );
        }

        $foreground = $this->validColor($options->getEffectiveForegroundColor());
        $background = $this->validColor($options->getEffectiveBackgroundColor());

        $size = $matrix->getSize();
        $symbolPixels = ($size + 2 * $options->margin) * $this->moduleSize; // a float on integer overflow
        $this->assertSize($symbolPixels, $symbolPixels);

        try {
            return $this->draw($matrix, $options->margin, $label, $symbolPixels, $foreground, $background);
        } catch (\ImagickException | \ImagickDrawException | \ImagickPixelException $e) {
            throw RenderException::renderingFailed(sprintf(
                'ImageMagick could not write the %s image%s: %s',
                $this->format->name,
                $label !== '' && $this->font === null ? ' (for a label it needs a default font or a font file)' : '',
                $e->getMessage()
            ));
        }
    }

    private function draw(
        Matrix $matrix,
        int $margin,
        string $label,
        int $symbolPixels,
        string $foreground,
        string $background
    ): string {
        $size = $matrix->getSize();
        $mod = $this->moduleSize;
        $image = new \Imagick();

        // A label wider than the symbol widens the image instead of being clipped.
        $width = $symbolPixels;
        $height = $symbolPixels;
        $text = null;
        $labelWidth = 0;
        $ascender = 0;
        if ($label !== '') {
            $text = $this->textStyle($foreground);
            // Font metrics need an image; this one is replaced by the canvas below.
            $image->newImage(1, 1, $background);
            $metrics = $image->queryFontMetrics($text, $label, false);
            $image->clear();
            $labelWidth = (int) ceil($metrics['textWidth']);
            $ascender = (int) ceil($metrics['ascender']);
            $width = max($width, $labelWidth + 2 * self::LABEL_PADDING);
            $height += (int) ceil($metrics['textHeight']) + 2 * self::LABEL_PADDING;
            $this->assertSize($width, $height);
        }

        $image->newImage($width, $height, $background);

        $modules = new \ImagickDraw();
        $modules->setFillColor($foreground);
        $modules->setStrokeAntialias(false);
        // One rectangle per run of dark modules; rows are joined with "\n" so a
        // run never crosses a row.
        preg_match_all(
            '/1+/',
            implode("\n", str_split($matrix->toModuleString(), $size)),
            $runs,
            PREG_OFFSET_CAPTURE
        );
        $left = intdiv($width - $symbolPixels, 2) + $margin * $mod;
        $top = $margin * $mod;
        foreach ($runs[0] as [$run, $offset]) {
            $x = $left + ($offset % ($size + 1)) * $mod;
            $y = $top + intdiv($offset, $size + 1) * $mod;
            $modules->rectangle($x, $y, $x + \strlen($run) * $mod - 1, $y + $mod - 1);
        }
        $image->drawImage($modules);

        if ($text instanceof \ImagickDraw) {
            $image->annotateImage(
                $text,
                intdiv($width - $labelWidth, 2),
                $symbolPixels + self::LABEL_PADDING + $ascender,
                0,
                $label
            );
        }

        $image->setImageFormat(strtoupper($this->format->name));
        $image->setImageDepth(8); // Q16 builds would write 16 bits per channel
        if ($this->format === ImagickFormat::Pdf || $this->format === ImagickFormat::Tiff) {
            $image->setImageCompression(\Imagick::COMPRESSION_ZIP); // lossless
            $image->setCompression(\Imagick::COMPRESSION_ZIP); // the TIFF writer reads this one
        }
        if ($this->quality !== null && \in_array(
            $this->format,
            [ImagickFormat::Jpeg, ImagickFormat::Webp, ImagickFormat::Avif],
            true
        )) {
            // ImageMagick reads 0 as "not set".
            $quality = max(1, $this->quality);
            $image->setImageCompressionQuality($quality);
            $image->setCompressionQuality($quality); // the AVIF writer needs this one
        }
        $data = (string) $image->getImageBlob(); // ImageMagick 6 can give null here
        $image->clear();

        // ImageMagick 6 can hit a resource limit while it writes and report no error.
        // A PDF is not pinged: reading it needs Ghostscript.
        if ($data === '' || ($this->format !== ImagickFormat::Pdf && !(new \Imagick())->pingImageBlob($data))) {
            throw RenderException::renderingFailed(
                sprintf('ImageMagick could not write the %s image', $this->format->name)
            );
        }

        return $data;
    }

    private function textStyle(string $color): \ImagickDraw
    {
        $text = new \ImagickDraw();
        if ($this->font !== null) {
            $path = realpath($this->font);
            if ($path === false || !is_file($path) || !is_readable($path)) {
                throw RenderException::renderingFailed(sprintf('font file "%s" not found', $this->font));
            }
            $text->setFont($path);
        }
        $text->setFontSize(self::FONT_SIZE);
        $text->setFillColor($color);

        return $text;
    }

    private function assertFormatSupported(): void
    {
        if (!\extension_loaded('imagick')) {
            throw RenderException::renderingFailed('ImagickRenderer requires ext-imagick');
        }
        if (\Imagick::queryFormats(strtoupper($this->format->name)) === []) {
            throw RenderException::renderingFailed(
                sprintf('the installed ImageMagick has no %s support', $this->format->name)
            );
        }
    }

    private function assertSize(int|float $width, int|float $height): void
    {
        if ($width > self::MAX_IMAGE_SIZE || $height > self::MAX_IMAGE_SIZE) {
            throw InvalidConfigurationException::imageTooLarge(self::MAX_IMAGE_SIZE);
        }
    }
}
