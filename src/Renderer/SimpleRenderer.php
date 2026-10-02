<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Renderer;

use CrazyGoat\ScanMePHP\Matrix;
use CrazyGoat\ScanMePHP\RenderOptions;

class SimpleRenderer extends AbstractAsciiRenderer
{
    public function render(Matrix $matrix, RenderOptions $options): string
    {
        $invert = $options->invert;

        // One inversion, the glyphs — see FullBlocksRenderer::render(). Swapping
        // only the quiet zone would leave the body untouched and the symbol
        // unscannable.
        return $this->renderRows(
            $matrix,
            $options,
            $invert ? '●' : ' ',
            $invert ? ' ' : '●',
            $invert ? '●' : ' '
        );
    }
}
