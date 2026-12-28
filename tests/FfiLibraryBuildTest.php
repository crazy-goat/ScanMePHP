<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Tests;

use CrazyGoat\ScanMePHP\FfiEncoder;
use PHPUnit\Framework\TestCase;

/**
 * A CMake build whose library FfiEncoder does not find would only make the FFI
 * tests skip, and QrGenerator fall back to pure PHP (#43, #178).
 */
class FfiLibraryBuildTest extends TestCase
{
    public function testResolverFindsTheCMakeBuild(): void
    {
        if (!is_dir(dirname(__DIR__) . '/clib/build')) {
            $this->markTestSkipped('clib/ is not built');
        }
        if (PHP_OS_FAMILY === 'Windows') {
            $this->markTestSkipped('FfiEncoder does not look up a Windows build');
        }

        $this->assertFileExists(
            FfiEncoder::localBuildPath(),
            'clib/build/ exists but has no library under the name FfiEncoder expects'
        );

        if (extension_loaded('ffi')) {
            $this->assertNotNull(FfiEncoder::resolveLibraryPath(), 'FfiEncoder cannot load the built library');
        }
    }
}
