<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP;

/**
 * Maps the running platform to the binary names published on the releases page.
 *
 * Windows is still detected and still gets a name, even though no Windows
 * binaries are published (dropped in 0.5.0): the name is only ever used to
 * probe for a file, and callers treat "not there" as "fall back". Throwing for
 * Windows instead would take down every `new QRCode()` on that platform,
 * because FfiEncoder::resolveLibraryPath() asks for the name unconditionally.
 */
class PlatformDetector
{
    private static ?string $linuxVariant = null;

    public static function getOperatingSystem(): string
    {
        return match (PHP_OS_FAMILY) {
            'Linux' => 'linux',
            'Darwin' => 'macos',
            'Windows' => 'windows',
            default => throw new \RuntimeException('Unsupported OS: ' . PHP_OS_FAMILY),
        };
    }

    public static function getArchitecture(): string
    {
        $arch = php_uname('m');

        return match ($arch) {
            'x86_64', 'amd64' => 'x86_64',
            'aarch64', 'arm64' => 'arm64',
            default => throw new \RuntimeException('Unsupported architecture: ' . $arch),
        };
    }

    public static function getLinuxVariant(): string
    {
        if (PHP_OS_FAMILY !== 'Linux') {
            throw new \RuntimeException('Linux variant detection only works on Linux');
        }

        // Cached: the libc cannot change under a running process, and probing it
        // starts a shell (#102).
        return self::$linuxVariant ??= self::detectLinuxVariant();
    }

    private static function detectLinuxVariant(): string
    {
        // Check for musl by looking at ldd output or /proc/version
        // A function in disable_functions does not exist, and shell_exec() returns false on failure
        $lddOutput = function_exists('shell_exec') ? shell_exec('ldd --version 2>&1') : null;
        if (is_string($lddOutput) && str_contains($lddOutput, 'musl')) {
            return 'musl';
        }

        // Check /proc/version for musl
        $procVersion = @file_get_contents('/proc/version');
        if ($procVersion !== false && str_contains($procVersion, 'musl')) {
            return 'musl';
        }

        return 'glibc';
    }

    public static function getBinaryName(string $os, ?string $variant, string $arch): string
    {
        return match ($os) {
            'linux' => sprintf('libscanme_qr-linux-%s-%s.so', $variant ?? 'glibc', $arch),
            'macos' => sprintf('libscanme_qr-macos-%s.dylib', $arch),
            // Not published since 0.5.0 — a local MSVC build produces this name.
            'windows' => sprintf('scanme_qr-windows-%s.dll', $arch),
            default => throw new \RuntimeException('Unsupported OS: ' . $os),
        };
    }

    public static function getCurrentPlatformBinaryName(): string
    {
        $os = self::getOperatingSystem();
        $arch = self::getArchitecture();
        $variant = $os === 'linux' ? self::getLinuxVariant() : null;

        return self::getBinaryName($os, $variant, $arch);
    }
}
