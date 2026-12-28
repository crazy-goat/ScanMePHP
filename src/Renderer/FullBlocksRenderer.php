<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Renderer;

use CrazyGoat\ScanMePHP\Matrix;
use CrazyGoat\ScanMePHP\RenderOptions;

class FullBlocksRenderer extends AbstractAsciiRenderer
{
    public function render(Matrix $matrix, RenderOptions $options): string
    {
        $invert = $options->invert;

        // Exactly one inversion: the glyphs. Swapping only the quiet zone would
        // leave the body exactly as it was, giving a dark quiet zone around a
        // normally polarised symbol, which no scanner reads. The quiet zone is
        // filled with the current background's glyph, so it always matches the field.
        return $this->renderRows(
            $matrix,
            $options,
            $invert ? '█' : ' ',
            $invert ? ' ' : '█',
            $invert ? '█' : ' '
        );
    }
}
