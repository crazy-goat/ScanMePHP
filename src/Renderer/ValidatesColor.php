<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Renderer;

use CrazyGoat\ScanMePHP\Exception\RenderException;

/** @internal */
trait ValidatesColor
{
    /** Only `#RRGGBB` passes, so a colour can be written into the markup as it is. */
    private function validColor(string $color): string
    {
        if (preg_match('/^#[0-9A-Fa-f]{6}$/D', $color) !== 1) {
            throw RenderException::renderingFailed(sprintf('invalid color "%s", expected #RRGGBB', $color));
        }

        return $color;
    }
}
