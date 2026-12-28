<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP;

use CrazyGoat\ScanMePHP\Exception\InvalidConfigurationException;
use CrazyGoat\ScanMePHP\Renderer\FullBlocksRenderer;

class QRCodeConfig
{
    /** QR version 1-40, 0 = auto. */
    public readonly int $version;

    /** @deprecated Use $version. Holds the same value. */
    public readonly int $size;

    /**
     * @param string|null $label Caption under the symbol. See RenderOptions for the limits.
     * @param int $size Deprecated alias of $version. It is not a size in pixels.
     * @param int $margin Quiet zone in modules, not pixels, 0 or greater. An ASCII renderer with
     *     its own sideMargin applies it above and below only.
     * @param string $foregroundColor #RRGGBB. The ASCII renderers ignore it.
     * @param string $backgroundColor #RRGGBB. The ASCII renderers ignore it.
     * @param ModuleStyle $moduleStyle Used by SvgRenderer only.
     * @param bool $invert Draws light modules on a dark background.
     * @param int $version QR version 1-40, 0 = auto. A higher version gives a larger symbol.
     *
     * @throws InvalidConfigurationException when $margin is negative, a version is outside 0-40,
     *     or $version and $size differ
     */
    public function __construct(
        public readonly RendererInterface $engine = new FullBlocksRenderer(),
        public readonly ErrorCorrectionLevel $errorCorrectionLevel = ErrorCorrectionLevel::Medium,
        public readonly ?string $label = null,
        int $size = 0,
        public readonly int $margin = 4,
        public readonly string $foregroundColor = '#000000',
        public readonly string $backgroundColor = '#FFFFFF',
        public readonly ModuleStyle $moduleStyle = ModuleStyle::Square,
        public readonly bool $invert = false,
        int $version = 0,
    ) {
        if ($margin < 0) {
            throw InvalidConfigurationException::invalidMargin($margin);
        }

        foreach ([$version, $size] as $value) {
            if ($value < 0 || $value > 40) {
                throw InvalidConfigurationException::invalidVersion($value);
            }
        }

        if ($version !== 0 && $size !== 0 && $version !== $size) {
            throw InvalidConfigurationException::conflictingVersion($version, $size);
        }

        $this->version = $this->size = $version !== 0 ? $version : $size;
    }

    public function toRenderOptions(): RenderOptions
    {
        return new RenderOptions(
            margin: $this->margin,
            label: $this->label,
            foregroundColor: $this->foregroundColor,
            backgroundColor: $this->backgroundColor,
            moduleStyle: $this->moduleStyle,
            invert: $this->invert,
        );
    }
}
