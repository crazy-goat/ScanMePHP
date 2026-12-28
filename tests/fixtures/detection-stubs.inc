<?php

declare(strict_types=1);

/*
 * Namespaced stand-ins that shadow the globals inside the library, so that the
 * platform detection runs on any host and every probe is counted. Load this only in
 * a separate process: the definitions cannot be undone. Not named *.php so that
 * PHPStan and Rector do not apply these definitions to src/.
 */

namespace CrazyGoat\ScanMePHP;

use CrazyGoat\ScanMePHP\Tests\DetectionProbes;

\define(__NAMESPACE__ . '\PHP_OS_FAMILY', DetectionProbes::$osFamily);

function php_uname(string $mode = 'a'): string
{
    return DetectionProbes::$machine ?? \php_uname($mode);
}

function shell_exec(string $command): string|false|null
{
    DetectionProbes::$shellExec++;

    return DetectionProbes::$lddOutput;
}

function function_exists(string $function): bool
{
    return $function === 'shell_exec' ? DetectionProbes::$shellAvailable : \function_exists($function);
}

function file_get_contents(string $filename): string|false
{
    return $filename === '/proc/self/maps' ? DetectionProbes::$maps : \file_get_contents($filename);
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
