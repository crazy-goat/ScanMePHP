<?php
/**
 * Rector configuration — safe, modernizing rules only.
 *
 * Run: bin/lint.sh (check) / bin/lint.sh --fix (apply).
 */
declare(strict_types=1);

use Rector\CodeQuality\Rector\Concat\DirnameDirConcatStringToDirectStringPathRector;
use Rector\Config\RectorConfig;
use Rector\Php55\Rector\String_\StringClassNameToClassConstantRector;
use Rector\Php80\Rector\Class_\StringableForToStringRector;
use Rector\Set\ValueObject\SetList;

return RectorConfig::configure()
    ->withSets([
        SetList::CODE_QUALITY,
        SetList::DEAD_CODE,
        SetList::TYPE_DECLARATION,
    ])
    ->withPhpSets(php84: true)
    // examples/ and bench/ are not listed: their job is to be read, and Rector's rewrites make
    // them harder to read. PHPStan and PHP-CS-Fixer check them.
    ->withPaths([
        __DIR__ . '/src',
        __DIR__ . '/tests',
        __DIR__ . '/bin',
    ])
    ->withSkip([
        __DIR__ . '/clib',
        // examples/ and bench/ are linted by php-cs-fixer and PHPStan but not
        // modernised here: their job is to be read. Rector's rewrites — an
        // inline fully-qualified instanceof in place of a null check — are
        // correct and unreadable, which is the wrong trade for a file whose
        // whole purpose is to explain the API to someone who has not used it.
        __DIR__ . '/examples',
        __DIR__ . '/bench',
        __DIR__ . '/vendor',
        __DIR__ . '/php-ext',
        // FfiEncoder::localBuildPath() returns this path to callers; the rewrite would change
        // the returned string (it would keep a "/src/.." segment), so it is not neutral.
        DirnameDirConcatStringToDirectStringPathRector::class,
        // Would add \Stringable to the public API of QRCode.
        StringableForToStringRector::class,
        // These tests hold a data set label and code for another process. ::class does not
        // make them safer and makes them hard to read.
        StringClassNameToClassConstantRector::class => [
            __DIR__ . '/tests/QRCodeTest.php',
            __DIR__ . '/tests/GdRendererTest.php',
            __DIR__ . '/tests/ImagickRendererTest.php',
        ],
    ]);
