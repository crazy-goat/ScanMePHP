<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Renderer;

enum GdFormat
{
    case Png;
    case Jpeg;
    case Webp;
    case Gif;
    case Avif;

    public function contentType(): string
    {
        return match ($this) {
            self::Png => 'image/png',
            self::Jpeg => 'image/jpeg',
            self::Webp => 'image/webp',
            self::Gif => 'image/gif',
            self::Avif => 'image/avif',
        };
    }
}
