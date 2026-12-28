<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP;

use CrazyGoat\ScanMePHP\Exception\InvalidConfigurationException;

class RenderOptions
{
    /**
     * The values have the meaning of the QRCodeConfig parameters with the same names. The
     * renderers, not this class, check the label and the colours.
     *
     * @param string|null $label SVG and HTML renderers accept at most 4096 bytes. ASCII renderers
     *     remove control characters and bidi controls. PngRenderer
     *     accepts no label, GdRenderer only printable ASCII, ImagickRenderer only one line of
     *     valid UTF-8.
     *
     * @throws InvalidConfigurationException when $margin is negative
     * @see QRCodeConfig::__construct()
     */
    public function __construct(
        public readonly int $margin = 4,
        public readonly ?string $label = null,
        public readonly string $foregroundColor = '#000000',
        public readonly string $backgroundColor = '#FFFFFF',
        public readonly ModuleStyle $moduleStyle = ModuleStyle::Square,
        public readonly bool $invert = false,
    ) {
        if ($this->margin < 0) {
            throw InvalidConfigurationException::invalidMargin($this->margin);
        }
    }

    public function getEffectiveForegroundColor(): string
    {
        return $this->invert ? $this->backgroundColor : $this->foregroundColor;
    }

    public function getEffectiveBackgroundColor(): string
    {
        return $this->invert ? $this->foregroundColor : $this->backgroundColor;
    }
}
