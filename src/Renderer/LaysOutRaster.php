<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Renderer;

use CrazyGoat\ScanMePHP\Exception\IncompatibleRendererException;
use CrazyGoat\ScanMePHP\Exception\InvalidConfigurationException;
use CrazyGoat\ScanMePHP\ModuleShape;
use CrazyGoat\ScanMePHP\Renderer\Options\AbstractRenderOptions;
use CrazyGoat\ScanMePHP\Symbol;

/**
 * Pixel geometry shared by GdRenderer and ImagickRenderer.
 *
 * @internal
 */
trait LaysOutRaster
{
    /**
     * For a direct render() call, which has no Compatibility::check() before it.
     *
     * @throws IncompatibleRendererException when the modules of the symbol are not square
     */
    private function assertSquareModules(Symbol $symbol): void
    {
        if ($symbol->getModuleShape() !== ModuleShape::Square) {
            $symbology = $symbol->getMetadataValue('symbology');

            throw IncompatibleRendererException::because(
                \is_string($symbology) ? $symbology : null,
                $this->getFormat(),
                ['it draws square modules only']
            );
        }
    }

    /** Blank pixels around a line of text. */
    private const int TEXT_PADDING = 2;

    /**
     * Where the symbol and the text lines go. Text wider than the symbol widens the image instead
     * of being clipped.
     *
     * @param callable(string): int $measure Width of a line of text in pixels
     * @return array{width: int, height: int, left: int, top: int, texts: list<array{string, int, int}>}
     *         `left` and `top` are the corner of the quiet zone; `texts` are lines with their left and top
     * @throws InvalidConfigurationException when a side would be over $maxSize pixels
     */
    private function layOut(
        Symbol $symbol,
        Layout $layout,
        AbstractRenderOptions $options,
        callable $measure,
        int $lineHeight,
        int $maxSize
    ): array {
        // Floats on integer overflow, checked before anything is cast or allocated.
        $symbolWidth = $layout->totalWidth * $options->moduleSize;
        $symbolHeight = $layout->totalHeight * $options->moduleSize;
        if ($symbolWidth > $maxSize || $symbolHeight > $maxSize) {
            throw InvalidConfigurationException::imageTooLarge($maxSize);
        }

        $lines = $options->resolveTextLines($symbol);
        $bandHeight = $lineHeight + 2 * self::TEXT_PADDING;
        $aboveHeight = \count($lines['above']) * $bandHeight;
        $height = $symbolHeight + $aboveHeight + \count($lines['below']) * $bandHeight;

        $start = 0;
        $end = $symbolWidth;
        $texts = [];
        foreach (['above' => 0, 'below' => $aboveHeight + $symbolHeight] as $placement => $y) {
            foreach ($lines[$placement] as $index => $band) {
                foreach ($band as $region) {
                    $width = $measure($region->text);
                    $x = $layout->columnOffset($region->centre()) * $options->moduleSize - intdiv($width, 2);
                    $start = min($start, $x - self::TEXT_PADDING);
                    $end = max($end, $x + $width + self::TEXT_PADDING);
                    $texts[] = [$region->text, $x, $y + $index * $bandHeight + self::TEXT_PADDING];
                }
            }
        }

        $width = $end - $start;
        if ($width > $maxSize || $height > $maxSize) {
            throw InvalidConfigurationException::imageTooLarge($maxSize);
        }

        return [
            'width' => $width,
            'height' => $height,
            'left' => -$start,
            'top' => $aboveHeight,
            'texts' => array_map(static fn (array $text): array => [$text[0], $text[1] - $start, $text[2]], $texts),
        ];
    }

    /**
     * One rectangle per run of dark modules, as inclusive pixel corners.
     *
     * @return iterable<array{int, int, int, int}>
     */
    private function darkRectangles(Symbol $symbol, Layout $layout, int $moduleSize, int $left, int $top): iterable
    {
        foreach ($symbol->rows() as $index => $row) {
            preg_match_all('/1+/', $row, $runs, PREG_OFFSET_CAPTURE);
            $y = $top + $layout->rowOffsets[$index] * $moduleSize;
            foreach ($runs[0] as [$run, $offset]) {
                $x = $left + $layout->columnOffset($offset) * $moduleSize;
                yield [$x, $y, $x + \strlen($run) * $moduleSize - 1, $y + $layout->rowHeights[$index] * $moduleSize - 1];
            }
        }
    }
}
