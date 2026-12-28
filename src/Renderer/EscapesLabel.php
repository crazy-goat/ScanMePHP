<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Renderer;

use CrazyGoat\ScanMePHP\Exception\RenderException;

/** @internal */
trait EscapesLabel
{
    /**
     * Makes a label safe for a terminal: one line without control characters.
     *
     * Line breaks and tabs become a space, other control characters and the bidi controls
     * (U+202A-U+202E, U+2066-U+2069) are removed, and bytes that are not valid UTF-8 become U+FFFD.
     */
    private function plainLabel(string $label): string
    {
        // htmlspecialchars() replaces the invalid bytes without ext-mbstring.
        $utf8 = htmlspecialchars_decode(htmlspecialchars($label, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8'), ENT_NOQUOTES);

        return (string) preg_replace(
            ['/\r\n|[\t\n\x0B\x0C\r\x{85}\x{2028}\x{2029}]/u', '/[\p{Cc}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u'],
            [' ', ''],
            $utf8
        );
    }

    /**
     * @throws RenderException when the label is longer than 4096 bytes
     */
    private function limitLabel(?string $label): void
    {
        if ($label !== null && strlen($label) > 4096) {
            throw RenderException::renderingFailed('label is longer than 4096 bytes');
        }
    }

    /**
     * Escapes a label or the text of a symbol for SVG or HTML markup.
     *
     * Bytes that are not valid UTF-8 become U+FFFD, and characters that XML 1.0
     * does not allow are removed.
     */
    private function escapeText(string $text, int $flags): string
    {
        return (string) preg_replace(
            '/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u',
            '',
            htmlspecialchars($text, $flags | ENT_SUBSTITUTE, 'UTF-8')
        );
    }
}
