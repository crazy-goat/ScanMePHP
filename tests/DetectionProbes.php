<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Tests;

/** Counters and switches behind tests/fixtures/detection-stubs.inc. */
final class DetectionProbes
{
    public static int $shellExec = 0;
    public static int $fileExists = 0;
    public static bool $libraryExists = false;
    public static bool $shellAvailable = true;
    /** The content of /proc/self/maps, false when it cannot be read */
    public static string|false $maps = false;
    public static string|false|null $lddOutput = 'ldd (GNU libc) 2.39';
}
