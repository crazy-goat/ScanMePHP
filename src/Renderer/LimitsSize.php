<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Renderer;

use CrazyGoat\ScanMePHP\Exception\InvalidConfigurationException;

/** @internal */
trait LimitsSize
{
    /**
     * Refuses a symbol with more than 500 modules per side, quiet zone included,
     * for renderers whose output grows with the square of this number.
     *
     * @throws InvalidConfigurationException
     */
    private function limitModules(int $size, int $margin): void
    {
        // $margin can be huge: the sum is then a float, which is still refused.
        if ($size + 2 * $margin > 500) {
            throw InvalidConfigurationException::tooManyModules(500);
        }
    }

    /**
     * @return int Width of the image in pixels, quiet zone included
     * @throws InvalidConfigurationException when it is more than $maxWidth
     */
    private function limitWidth(int $size, int $margin, int $moduleSize, int $maxWidth): int
    {
        $width = ($size + 2 * $margin) * $moduleSize; // a float on integer overflow
        if ($width > $maxWidth) {
            throw InvalidConfigurationException::imageTooLarge($maxWidth);
        }

        return $width;
    }
}
