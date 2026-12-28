<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Tests\Support;

use PHPUnit\Framework\Assert;

/** The size that a PNG declares in its IHDR chunk. */
final class PngHeader
{
    /** @return array{width: int, height: int} */
    public static function size(string $png): array
    {
        $header = unpack('Nwidth/Nheight', substr($png, 16, 8));
        Assert::assertNotFalse($header);
        Assert::assertIsInt($header['width']);
        Assert::assertIsInt($header['height']);

        return ['width' => $header['width'], 'height' => $header['height']];
    }
}
