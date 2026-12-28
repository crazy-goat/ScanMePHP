<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Renderer\Options;

final class GdOptions extends AbstractRenderOptions
{
    /**
     * @param int|null $quality 0-100 for JPEG, WebP and AVIF, null for the GD default.
     *        PNG and GIF ignore it.
     *
     * @throws \InvalidArgumentException when $quality is outside 0-100
     */
    public function __construct(
        int $moduleSize = 10,
        ?int $quietZone = null,
        ?int $barHeight = null,
        string $foregroundColor = '#000000',
        string $backgroundColor = '#FFFFFF',
        bool $invert = false,
        ?string $label = null,
        bool $showText = true,
        public readonly ?int $quality = null,
    ) {
        if ($this->quality !== null && ($this->quality < 0 || $this->quality > 100)) {
            throw new \InvalidArgumentException('GD quality must be between 0 and 100, got ' . $this->quality);
        }

        parent::__construct(
            $moduleSize,
            $quietZone,
            $barHeight,
            $foregroundColor,
            $backgroundColor,
            $invert,
            $label,
            $showText,
        );
    }
}
