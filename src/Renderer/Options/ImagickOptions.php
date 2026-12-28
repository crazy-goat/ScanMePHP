<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Renderer\Options;

final class ImagickOptions extends AbstractRenderOptions
{
    /**
     * @param int|null $quality 0-100 for JPEG, WebP and AVIF, null for the ImageMagick default.
     *        0 is the lowest quality, the same as 1. The other formats ignore it.
     *        For WebP, some ImageMagick 6 versions (for example 6.9.12) apply only 100.
     * @param string|null $font Path of a font file for the text, null for the ImageMagick default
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
        public readonly ?string $font = null,
    ) {
        if ($this->quality !== null && ($this->quality < 0 || $this->quality > 100)) {
            throw new \InvalidArgumentException('Imagick quality must be between 0 and 100, got ' . $this->quality);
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
