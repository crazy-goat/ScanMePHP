<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Exception;

class DownloadException extends \RuntimeException
{
    public static function invalidVersion(string $version): self
    {
        return new self(sprintf('Invalid version format: %s', $version));
    }

    public static function directoryNotCreated(string $path): self
    {
        return new self(sprintf('Failed to create the download directory %s', $path));
    }

    public static function downloadFailed(string $url, string $error): self
    {
        return new self(sprintf('Failed to download %s: %s', $url, $error));
    }

    public static function checksumMismatch(string $file): self
    {
        return new self(sprintf('Checksum verification failed for: %s', $file));
    }

    public static function checksumMissing(string $binaryName): ChecksumMissingException
    {
        return new ChecksumMissingException(sprintf(
            'No SHA-256 checksum configured for binary %s. Download refused — add extra.scanmephp.checksums to the root composer.json.',
            $binaryName
        ));
    }

    public static function curlNotAvailable(): self
    {
        return new self('Cannot download: the PHP curl extension is not available. Install or enable ext-curl.');
    }

    public static function unsupportedPlatform(\RuntimeException $previous): self
    {
        return new self($previous->getMessage(), 0, $previous);
    }

    public static function ffiNotAvailable(): self
    {
        return new self('FFI extension is not available');
    }
}
