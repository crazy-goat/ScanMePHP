<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Tests\Support;

use CrazyGoat\ScanMePHP\FfiEncoder;

/**
 * Finds the native library the same way FfiEncoder does.
 *
 * SCANME_REQUIRE_FFI=1 (CI) turns a missing library into a failure.
 */
trait RequiresFfiLibrary
{
    private function requireFfiLibrary(): string
    {
        $path = FfiEncoder::resolveLibraryPath();
        if ($path !== null) {
            return $path;
        }

        $reason = 'ext-ffi is missing or blocked, or the native library is not built. '
            . 'Run: cmake -S clib -B clib/build -DCMAKE_BUILD_TYPE=Release && cmake --build clib/build';

        if (getenv('SCANME_REQUIRE_FFI') === '1') {
            self::fail($reason);
        }

        self::markTestSkipped($reason);
    }
}
