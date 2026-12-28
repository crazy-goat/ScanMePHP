<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Renderer;

use CrazyGoat\ScanMePHP\Exception\IncompatibleRendererException;
use CrazyGoat\ScanMePHP\Exception\InvalidConfigurationException;
use CrazyGoat\ScanMePHP\Exception\RenderException;
use CrazyGoat\ScanMePHP\ModuleShape;
use CrazyGoat\ScanMePHP\Options\RenderOptionsInterface;
use CrazyGoat\ScanMePHP\Renderer\Options\ImagickOptions;
use CrazyGoat\ScanMePHP\Symbol;

/**
 * Raster output through ext-imagick: several formats, colours and text.
 * Modules are always square. A PDF holds the raster image, not vector paths.
 *
 * Not registered in Defaults, because it needs an extension: add it to a Registry
 * or call render() on a generated Symbol.
 */
final readonly class ImagickRenderer implements RendererInterface
{
    use LaysOutRaster;
    use ValidatesColor;

    /**
     * Widest (and tallest) image in pixels that is rendered. ImageMagick memory is not
     * counted by memory_limit, and this size already needs up to about 3.3 GB.
     */
    private const int MAX_IMAGE_SIZE = 10000;

    private const int FONT_SIZE = 15;

    public function __construct(
        private ImagickFormat $format = ImagickFormat::Png,
    ) {
    }

    /** 'imagick-png', 'imagick-pdf' and so on. */
    public function getFormat(): string
    {
        return 'imagick-' . strtolower($this->format->name);
    }

    public function getContentType(): string
    {
        return $this->format->contentType();
    }

    public function getCapabilities(): RendererCapabilities
    {
        return new RendererCapabilities(
            moduleShapes: [ModuleShape::Square],
            text: true,
            color: true,
            nonUniformRows: true,
            positionedText: true,
            optionsClass: ImagickOptions::class,
        );
    }

    /**
     * @throws RenderException when ext-imagick or the format is missing, a text is not one line
     *     of valid UTF-8, the font file is missing, a colour is not #RRGGBB or ImageMagick fails
     * @throws IncompatibleRendererException when the modules of the symbol are not square
     * @throws InvalidConfigurationException when a side would be over 10000 pixels
     */
    public function render(Symbol $symbol, ?RenderOptionsInterface $options = null): string
    {
        $options = $options instanceof ImagickOptions ? $options : new ImagickOptions();
        $this->assertSquareModules($symbol);
        $this->assertFormatSupported();

        $hasText = false;
        foreach ($options->resolveTextLines($symbol) as $lines) {
            foreach (array_merge(...$lines) as $region) {
                $hasText = true;
                // A line break or another control character would break the one-line layout.
                if (preg_match('/^\P{Cc}*$/Du', $region->text) !== 1) {
                    throw RenderException::unsupportedOperation(
                        'Imagick renderer draws only one line of valid UTF-8 text as a label'
                    );
                }
            }
        }

        $foreground = $this->validColor($options->getEffectiveForegroundColor());
        $background = $this->validColor($options->getEffectiveBackgroundColor());

        try {
            return $this->draw($symbol, $options, $hasText, $foreground, $background);
        } catch (\ImagickException | \ImagickDrawException | \ImagickPixelException $e) {
            throw RenderException::renderingFailed(sprintf(
                'ImageMagick could not write the %s image%s: %s',
                $this->format->name,
                $hasText && $options->font === null ? ' (for a label it needs a default font or a font file)' : '',
                $e->getMessage()
            ));
        }
    }

    private function draw(
        Symbol $symbol,
        ImagickOptions $options,
        bool $hasText,
        string $foreground,
        string $background
    ): string {
        $image = new \Imagick();
        $text = null;
        $ascender = 0;
        $lineHeight = 0;
        $measure = static fn (string $line): int => 0;
        if ($hasText) {
            $text = $this->textStyle($foreground, $options->font);
            // Font metrics need an image; this one is replaced by the canvas below.
            $image->newImage(1, 1, $background);
            $metrics = $image->queryFontMetrics($text, 'Ag', false);
            $ascender = (int) ceil($metrics['ascender']);
            $lineHeight = (int) ceil($metrics['textHeight']);
            $measure = static fn (string $line): int => (int) ceil($image->queryFontMetrics($text, $line, false)['textWidth']);
        }

        $layout = Layout::of($symbol, $options);
        $canvas = $this->layOut($symbol, $layout, $options, $measure, $lineHeight, self::MAX_IMAGE_SIZE);
        $image->clear();
        $image->newImage($canvas['width'], $canvas['height'], $background);

        $modules = new \ImagickDraw();
        $modules->setFillColor($foreground);
        $modules->setStrokeAntialias(false);
        $rectangles = $this->darkRectangles($symbol, $layout, $options->moduleSize, $canvas['left'], $canvas['top']);
        foreach ($rectangles as [$x1, $y1, $x2, $y2]) {
            $modules->rectangle($x1, $y1, $x2, $y2);
        }
        $image->drawImage($modules);

        if ($text instanceof \ImagickDraw) {
            foreach ($canvas['texts'] as [$line, $x, $y]) {
                $image->annotateImage($text, $x, $y + $ascender, 0, $line);
            }
        }

        $image->setImageFormat(strtoupper($this->format->name));
        $image->setImageDepth(8); // Q16 builds would write 16 bits per channel
        if ($this->format === ImagickFormat::Pdf || $this->format === ImagickFormat::Tiff) {
            $image->setImageCompression(\Imagick::COMPRESSION_ZIP); // lossless
            $image->setCompression(\Imagick::COMPRESSION_ZIP); // the TIFF writer reads this one
        }
        if ($options->quality !== null && \in_array(
            $this->format,
            [ImagickFormat::Jpeg, ImagickFormat::Webp, ImagickFormat::Avif],
            true
        )) {
            // ImageMagick reads 0 as "not set".
            $quality = max(1, $options->quality);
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

    private function textStyle(string $color, ?string $font): \ImagickDraw
    {
        $text = new \ImagickDraw();
        if ($font !== null) {
            $path = realpath($font);
            if ($path === false || !is_file($path) || !is_readable($path)) {
                throw RenderException::renderingFailed(sprintf('font file "%s" not found', $font));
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
}
