<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Renderer;

use CrazyGoat\ScanMePHP\Exception\RenderException;

/** @internal */
trait EscapesLabel
{
    /**
     * Escapes a label for SVG or HTML markup.
     *
     * Bytes that are not valid UTF-8 become U+FFFD, and characters that XML 1.0
     * does not allow are removed.
     *
     * @throws RenderException when the label is longer than 4096 bytes
     */
    private function escapeLabel(string $label, int $flags): string
    {
        if (strlen($label) > 4096) {
            throw RenderException::renderingFailed('label is longer than 4096 bytes');
        }

        return (string) preg_replace(
            '/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u',
            '',
            htmlspecialchars($label, $flags | ENT_SUBSTITUTE, 'UTF-8')
        );
    }
}
