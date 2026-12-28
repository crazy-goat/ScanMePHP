<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Renderer;

use CrazyGoat\ScanMePHP\Exception\InvalidConfigurationException;
use CrazyGoat\ScanMePHP\Symbol;

/** @internal */
trait LimitsSize
{
    /**
     * Refuses output with more than 500 modules per side, quiet zone included,
     * for renderers whose output grows with the square of this number. A side
     * that the symbology needs by itself is allowed, so that a wide linear
     * symbol still renders.
     *
     * @throws InvalidConfigurationException
     */
    private function limitModules(Symbol $symbol, Layout $layout, int $sideMargin = 0): void
    {
        $quietZone = $symbol->getQuietZone();
        // A huge margin makes a sum a float, which is still refused.
        $maxWidth = max(500, $symbol->getWidth() + $quietZone->left + $quietZone->right);
        $maxHeight = max(500, array_sum($symbol->getRowHeights()) + $quietZone->top + $quietZone->bottom);
        $width = $layout->quietZone->left + $layout->width + $layout->quietZone->right + 2 * $sideMargin;
        $height = $layout->quietZone->top + array_sum($layout->rowHeights) + $layout->quietZone->bottom;

        if ($width > $maxWidth || $height > $maxHeight) {
            throw InvalidConfigurationException::tooManyModules(500);
        }
    }

    /**
     * Both sides are floats after an integer overflow, which is still refused.
     *
     * @throws InvalidConfigurationException when a side is more than $maxPixels
     */
    private function limitPixels(int|float $width, int|float $height, int $maxPixels): void
    {
        if ($width > $maxPixels || $height > $maxPixels) {
            throw InvalidConfigurationException::imageTooLarge($maxPixels);
        }
    }
}
