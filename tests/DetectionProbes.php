<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Tests;

/** Counters and switches behind tests/fixtures/detection-stubs.inc. */
final class DetectionProbes
{
    public static int $shellExec = 0;
    public static int $fileExists = 0;
    public static bool $libraryExists = false;
}
