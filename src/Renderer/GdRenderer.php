<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Renderer;

use CrazyGoat\ScanMePHP\Exception\IncompatibleRendererException;
use CrazyGoat\ScanMePHP\Exception\InvalidConfigurationException;
use CrazyGoat\ScanMePHP\Exception\RenderException;
use CrazyGoat\ScanMePHP\ModuleShape;
use CrazyGoat\ScanMePHP\Options\RenderOptionsInterface;
use CrazyGoat\ScanMePHP\Renderer\Options\GdOptions;
use CrazyGoat\ScanMePHP\Symbol;

/**
 * Raster output through ext-gd: several formats, colours, and ASCII text.
 * Modules are always square.
 *
 * Not registered in Defaults, because it needs an extension: add it to a Registry
 * or call render() on a generated Symbol.
 */
final readonly class GdRenderer implements RendererInterface
{
    use LaysOutRaster;
    use ValidatesColor;

    /** Widest (and tallest) image in pixels that is rendered. */
    private const int MAX_IMAGE_SIZE = 20000;

    /** The WebP format cannot store a larger side. */
    private const int MAX_WEBP_SIZE = 16383;

    /** Largest of the built-in GD fonts. */
    private const int FONT = 5;

    public function __construct(
        private GdFormat $format = GdFormat::Png,
    ) {
    }

    /** 'gd-png', 'gd-jpeg' and so on. */
    public function getFormat(): string
    {
        return 'gd-' . strtolower($this->format->name);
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
            textCharacters: implode('', array_map(chr(...), range(0x20, 0x7E))),
            optionsClass: GdOptions::class,
        );
    }

    /**
     * @throws RenderException when ext-gd or the format is missing, the text is not printable
     *     ASCII, a colour is not #RRGGBB or GD fails
     * @throws IncompatibleRendererException when the modules of the symbol are not square
     * @throws InvalidConfigurationException when a side would be over 20000 pixels (WebP: 16383)
     */
    public function render(Symbol $symbol, ?RenderOptionsInterface $options = null): string
    {
        $options = $options instanceof GdOptions ? $options : new GdOptions();
        $this->assertSquareModules($symbol);
        $this->assertFormatSupported();

        foreach ($options->resolveTextLines($symbol) as $lines) {
            foreach (array_merge(...$lines) as $region) {
                if (preg_match('/^[\x20-\x7E]*$/D', $region->text) !== 1) {
                    throw RenderException::unsupportedOperation(
                        'GD renderer draws only printable ASCII labels, use SvgRenderer for other characters'
                    );
                }
            }
        }

        $foreground = $this->rgb($options->getEffectiveForegroundColor());
        $background = $this->rgb($options->getEffectiveBackgroundColor());

        $layout = Layout::of($symbol, $options);
        $canvas = $this->layOut(
            $symbol,
            $layout,
            $options,
            static fn (string $text): int => \strlen($text) * imagefontwidth(self::FONT),
            imagefontheight(self::FONT),
            $this->format === GdFormat::Webp ? self::MAX_WEBP_SIZE : self::MAX_IMAGE_SIZE,
        );
        // A symbol is at least one module of at least one pixel. PHPStan cannot tell.
        $width = max(1, $canvas['width']);
        $height = max(1, $canvas['height']);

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
        imagefilledrectangle($image, 0, 0, $width - 1, $height - 1, $backgroundIndex);

        $modules = $this->darkRectangles($symbol, $layout, $options->moduleSize, $canvas['left'], $canvas['top']);
        foreach ($modules as [$x1, $y1, $x2, $y2]) {
            imagefilledrectangle($image, $x1, $y1, $x2, $y2, $foregroundIndex);
        }

        foreach ($canvas['texts'] as [$text, $x, $y]) {
            imagestring($image, self::FONT, $x, $y, $text, $foregroundIndex);
        }

        return $this->encode($image, $options->quality ?? -1);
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

    private function encode(\GdImage $image, int $quality): string
    {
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
