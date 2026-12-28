<?php

declare(strict_types=1);

/*
 * Namespaced stand-ins that shadow the globals inside the library, so that the
 * Linux detection runs on any host and every probe is counted. Load this only in
 * a separate process: the definitions cannot be undone. Not named *.php so that
 * PHPStan and Rector do not apply these definitions to src/.
 */

namespace CrazyGoat\ScanMePHP;

use CrazyGoat\ScanMePHP\Tests\DetectionProbes;

const PHP_OS_FAMILY = 'Linux';

function shell_exec(string $command): string|false|null
{
    DetectionProbes::$shellExec++;

    return DetectionProbes::$lddOutput;
}

function function_exists(string $function): bool
{
    return $function === 'shell_exec' ? DetectionProbes::$shellAvailable : \function_exists($function);
}

function file_exists(string $filename): bool
{
    DetectionProbes::$fileExists++;

    return DetectionProbes::$libraryExists;
}

function extension_loaded(string $extension): bool
{
    return $extension === 'ffi';
}
