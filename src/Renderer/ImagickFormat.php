<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Renderer;

enum ImagickFormat
{
    case Png;
    case Jpeg;
    case Webp;
    case Gif;
    case Pdf;
    case Tiff;
    case Avif;

    public function contentType(): string
    {
        return match ($this) {
            self::Png => 'image/png',
            self::Jpeg => 'image/jpeg',
            self::Webp => 'image/webp',
            self::Gif => 'image/gif',
            self::Pdf => 'application/pdf',
            self::Tiff => 'image/tiff',
            self::Avif => 'image/avif',
        };
    }
}
