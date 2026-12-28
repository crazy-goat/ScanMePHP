<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP;

/**
 * Maps the running platform to the binary names published on the releases page.
 *
 * Windows is still detected and still gets a name, even though no Windows
 * binaries are published (dropped in 0.5.0): the name is only ever used to
 * probe for a file, and callers treat "not there" as "fall back". The same holds for macOS,
 * whose files are not published after v0.6.0: a local build or PIE gives native speed there.
 *
 * Any other system or processor throws. The installers report the message and go
 * on; FfiEncoder::resolveLibraryPath() then looks for a local build only.
 */
class PlatformDetector
{
    /**
     * The native binaries of a release, without the PIE zips; the same list as in bin/release-assets.sh.
     * No release after v0.6.0 has a file for macOS.
     *
     * @internal Used by the Composer plugin
     */
    public const array PUBLISHED_BINARIES = [
        'libscanme_qr-linux-glibc-arm64.so',
        'libscanme_qr-linux-glibc-x86_64.so',
        'libscanme_qr-linux-musl-arm64.so',
        'libscanme_qr-linux-musl-x86_64.so',
        'php-ext-linux-glibc-arm64-php8.4.so',
        'php-ext-linux-glibc-arm64-php8.5.so',
        'php-ext-linux-glibc-arm64-php8.6.so',
        'php-ext-linux-glibc-x86_64-php8.4.so',
        'php-ext-linux-glibc-x86_64-php8.5.so',
        'php-ext-linux-glibc-x86_64-php8.6.so',
        'php-ext-linux-musl-arm64-php8.4.so',
        'php-ext-linux-musl-arm64-php8.5.so',
        'php-ext-linux-musl-arm64-php8.6.so',
        'php-ext-linux-musl-x86_64-php8.4.so',
        'php-ext-linux-musl-x86_64-php8.5.so',
        'php-ext-linux-musl-x86_64-php8.6.so',
    ];

    private static ?string $linuxVariant = null;

    public static function getOperatingSystem(): string
    {
        return self::operatingSystemFrom(PHP_OS_FAMILY);
    }

    private static function operatingSystemFrom(string $family): string
    {
        return match ($family) {
            'Linux' => 'linux',
            'Darwin' => 'macos',
            'Windows' => 'windows',
            default => throw new \RuntimeException('Unsupported OS: ' . $family),
        };
    }

    public static function getArchitecture(): string
    {
        return self::architectureFrom(php_uname('m'));
    }

    private static function architectureFrom(string $arch): string
    {
        // Windows says "AMD64" and "ARM64"
        return match (strtolower($arch)) {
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

        // Cached: the libc cannot change under a running process (#102).
        return self::$linuxVariant ??= self::detectLinuxVariant();
    }

    private static function detectLinuxVariant(): string
    {
        // The libc mapped into this process is the one a native binary has to link against.
        // @: open_basedir can put /proc out of reach, and Composer turns a warning into an exception.
        $maps = @file_get_contents('/proc/self/maps');

        return self::variantFromMaps((string) $maps) ?? self::variantFromLdd();
    }

    private static function variantFromMaps(string $maps): ?string
    {
        // musl first: a glibc compatibility layer can be mapped next to it
        if (preg_match('~/(ld-musl-|libc\.musl-)~', $maps) === 1) {
            return 'musl';
        }

        return preg_match('~/libc(\.so\.6|-2\.\d+\.so)$~m', $maps) === 1 ? 'glibc' : null;
    }

    /** Only for a process whose maps cannot be read or name no libc (a static PHP). */
    private static function variantFromLdd(): string
    {
        // A function in disable_functions does not exist, and shell_exec() returns false on failure
        $lddOutput = function_exists('shell_exec') ? shell_exec('ldd --version 2>&1') : null;

        return is_string($lddOutput) && str_contains($lddOutput, 'musl') ? 'musl' : 'glibc';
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

    /** The name of a prebuilt scanmeqr extension; $phpVersion is major.minor, for example "8.4". */
    public static function getExtensionBinaryName(string $os, ?string $variant, string $arch, string $phpVersion): string
    {
        return match ($os) {
            'linux' => sprintf('php-ext-linux-%s-%s-php%s.so', $variant ?? 'glibc', $arch, $phpVersion),
            'macos' => sprintf('php-ext-macos-%s-php%s.so', $arch, $phpVersion),
            // No Windows extension binaries are published; the download simply
            // fails and the installer falls back, same as any missing asset.
            'windows' => sprintf('php-ext-windows-%s-php%s.dll', $arch, $phpVersion),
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
