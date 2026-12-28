<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP;

use CrazyGoat\ScanMePHP\Encoding\Mode;
use CrazyGoat\ScanMePHP\Exception\InvalidConfigurationException;
use CrazyGoat\ScanMePHP\Exception\InvalidDataException;
use FFI;

/**
 * @internal Backend of the qrcode generator; use Scanme instead.
 */
class FfiEncoder implements EncoderInterface
{
    /**
     * One FFI instance per library path, shared by all encoders, and never freed
     * while the process runs. Building one per encoder crashed the process (#201,
     * #254): PHP's FFI caches the struct field it resolved for `$out->size` per
     * opcode, keyed by the address of the struct type (ext/ffi/ffi.c,
     * zend_ffi_cdata_read_field). Freeing an FFI frees its types and the cached field
     * with them; the next FFI::cdef() can put its type at the same address, the cache
     * hits, and the read goes through a dangling field, returning a garbage size or
     * segfaulting inside ffi.so. The native library and its unloading are not
     * involved. Under PHP-FPM the cache is rebuilt for every request, so freeing the
     * FFI at the end of a request is harmless.
     *
     * @var array<string, FFI>
     */
    private static array $instances = [];

    /** False until the first resolveLibraryPath() call; null means "no library". */
    private static string|false|null $resolvedPath = false;

    private readonly FFI $ffi;

    /**
     * @throws \RuntimeException when ext-ffi or the file is missing, or the bundled header cannot be read
     * @throws \FFI\Exception when FFI is not allowed or the file is not a usable library
     */
    public function __construct(string $libraryPath)
    {
        if (!extension_loaded('ffi')) {
            throw new \RuntimeException('ext-ffi is required for FfiEncoder');
        }

        if (!file_exists($libraryPath)) {
            throw new \RuntimeException(
                sprintf('Native library not found: %s', $libraryPath)
            );
        }

        $this->ffi = self::load($libraryPath);
    }

    /**
     * @param int $requestedVersion 1-40, or 0 for the smallest version that fits. A fixed version
     *     is encoded by the PHP Encoder.
     * @param Mode|null $forcedMode Only null or Mode::Byte.
     *
     * @throws InvalidDataException when $data is empty
     * @throws Exception\DataTooLargeException when $data does not fit in $requestedVersion, or in version 40
     * @throws InvalidConfigurationException when the mode is not Byte, or $requestedVersion is outside 0-40
     * @throws \RuntimeException when the library fails for another reason
     */
    public function encode(
        string $data,
        ErrorCorrectionLevel $errorCorrectionLevel,
        int $requestedVersion = 0,
        ?Mode $forcedMode = null
    ): Matrix {
        if ($data === '') {
            throw InvalidDataException::emptyData();
        }

        if ($forcedMode instanceof Mode && $forcedMode !== Mode::Byte) {
            throw InvalidConfigurationException::unsupportedMode('FfiEncoder', $forcedMode);
        }

        // The C API cannot take a version. The PHP encoder honours it, as in QRCode.
        if ($requestedVersion !== 0) {
            return (new Encoder())->encode($data, $errorCorrectionLevel, $requestedVersion);
        }

        $out = $this->ffi->new('scanme_qr_result_t');
        $ret = $this->ffi->scanme_qr_encode(
            $data,
            strlen($data),
            $errorCorrectionLevel->value,
            FFI::addr($out)
        );

        if ($ret !== 0 || FFI::isNull($out->modules)) {
            // The C API gives no reason. This throws DataTooLargeException, as the PHP encoder does.
            (new Encoder())->getMinimumVersion($data, $errorCorrectionLevel);
            throw new \RuntimeException('Native QR encoding failed');
        }

        $size    = $out->size;
        $version = $out->version;

        $flat = FFI::string($out->modules, $size * $size);
        $this->ffi->scanme_qr_result_free(FFI::addr($out));

        // One byte per module (0/1) from C; strtr() turns it into the '0'/'1'
        // string Matrix stores directly, so no size*size PHP array is built.
        return Matrix::fromModuleString($version, strtr($flat, "\0\1", '01'));
    }

    public static function isAvailable(string $libraryPath): bool
    {
        return extension_loaded('ffi') && file_exists($libraryPath);
    }

    /**
     * Single source of truth for the FFI library path resolution used by both
     * QRCode::createDefaultEncoder() and NativeEncoder's no-extension fallback.
     * Returns the first usable library path (vendor binary first, then local
     * build), or null when none is available: ext-ffi is absent, ffi.enable blocks
     * FFI calls here, or no library file can be loaded. A file that other users
     * can write to is not loaded.
     * The answer, null included, is looked up once per request
     * (once per process in CLI and long-running workers).
     */
    public static function resolveLibraryPath(): ?string
    {
        if (self::$resolvedPath === false) {
            self::$resolvedPath = self::findLibraryPath();
        }

        return self::$resolvedPath;
    }

    private static function findLibraryPath(): ?string
    {
        try {
            $vendorBinary = dirname(__DIR__) . '/../../crazy-goat/scanmephp/ffi-binaries/' . PlatformDetector::getCurrentPlatformBinaryName();
        } catch (\RuntimeException) {
            // An unknown system or processor has no prebuilt binary; a local build can still work (#350)
            $vendorBinary = null;
        }
        if ($vendorBinary !== null && self::isLoadable($vendorBinary)) {
            return $vendorBinary;
        }

        $localBuild = self::localBuildPath();
        if (self::isLoadable($localBuild)) {
            return $localBuild;
        }

        return null;
    }

    /**
     * ext-ffi and the file are not enough: FFI::cdef() still throws when
     * ffi.enable blocks FFI (the default "preload" does in a web SAPI) or when the
     * file is not a usable library. The instance it builds is kept for the encoders.
     */
    private static function isLoadable(string $libraryPath): bool
    {
        if (!self::isAvailable($libraryPath)) {
            return false;
        }

        try {
            // Throws when FFI is blocked here, before a permission reason is logged.
            FFI::cdef();
            if (self::isWritableByOtherUsers($libraryPath)) {
                return false;
            }
            self::load($libraryPath);
        } catch (\FFI\Exception) {
            return false;
        } catch (\RuntimeException $e) {
            // A broken installation: fall back, but do not hide why
            error_log('ScanMePHP: ' . $e->getMessage());

            return false;
        }

        return true;
    }

    /**
     * A library that any user can replace must not be picked up on its own (#67).
     * Checks the file and its directory, and for a symlink the directory of the
     * target too. The sticky bit stops other users from replacing a file in a
     * directory. An explicit new FfiEncoder($path) does not come here.
     */
    private static function isWritableByOtherUsers(string $libraryPath): bool
    {
        if (PHP_OS_FAMILY === 'Windows') {
            return false;
        }

        $target = realpath($libraryPath);
        $paths = [$libraryPath, dirname($libraryPath), dirname($target === false ? $libraryPath : $target)];

        foreach (array_unique($paths) as $path) {
            $mode = (int) @fileperms($path);
            if (($mode & 0002) !== 0 && (!is_dir($path) || ($mode & 01000) === 0)) {
                error_log(sprintf(
                    'ScanMePHP: FFI library %s is not used, because other users can write to %s (mode %04o)',
                    $libraryPath,
                    $path,
                    $mode & 07777
                ));

                return true;
            }
        }

        return false;
    }

    private static function load(string $libraryPath): FFI
    {
        return self::$instances[$libraryPath] ??= FFI::cdef(self::readHeader(), $libraryPath);
    }

    private static function readHeader(): string
    {
        $path = __DIR__ . '/ffi/scanme_qr.h';
        // @: the exception below says it, and FFI::cdef() would accept an empty header
        $header = @file_get_contents($path);
        if ($header === false) {
            throw new \RuntimeException(sprintf('FFI header file not found or not readable: %s', $path));
        }

        return $header;
    }

    /**
     * The absolute path of the local CMake build's shared library, with the
     * platform-correct suffix (`.dylib` on macOS, `.so` elsewhere). CMake
     * produces this name from `add_library(scanme_qr SHARED ...)` with the
     * platform-default suffix and no override, so the suffix must be derived
     * from `PHP_OS_FAMILY` rather than hardcoded.
     */
    public static function localBuildPath(): string
    {
        $suffix = PHP_OS_FAMILY === 'Darwin' ? 'dylib' : 'so';
        return dirname(__DIR__) . '/clib/build/libscanme_qr.' . $suffix;
    }

    public function getLibraryVersion(): string
    {
        return (string) $this->ffi->scanme_qr_version();
    }
}
