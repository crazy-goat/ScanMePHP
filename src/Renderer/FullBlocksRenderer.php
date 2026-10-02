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
        // normally polarised symbol — dark modules on a light field, which no
        // scanner reads. The quiet zone follows the new polarity ('█', the dark
        // glyph's counterpart), so the quiet zone is light on the dark field and
        // dark on the light one.
        return $this->renderRows(
            $matrix,
            $options,
            $invert ? '█' : ' ',
            $invert ? ' ' : '█',
            $invert ? '█' : ' '
        );
    }
}
