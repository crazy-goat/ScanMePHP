<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Tests;

use PHPUnit\Framework\TestCase;

class ComposerRequirementsTest extends TestCase
{
    /**
     * The default QR backend uses FastEncoder, which refuses 32-bit PHP, and PngRenderer packs
     * 64-bit integers, so Composer must refuse such a PHP (#342). CI has no 32-bit PHP.
     */
    public function testThePackageRequiresA64BitPhp(): void
    {
        $composer = json_decode((string) file_get_contents(dirname(__DIR__) . '/composer.json'), true, flags: JSON_THROW_ON_ERROR);

        self::assertSame($composer['require']['php'], $composer['require']['php-64bit'] ?? null);
    }
}
