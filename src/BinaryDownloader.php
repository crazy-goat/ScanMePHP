<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP;

use CrazyGoat\ScanMePHP\Exception\DownloadException;

class BinaryDownloader
{
    private readonly string $baseUrl;

    public function __construct(
        string $repository,
        private readonly string $version,
        private readonly string $downloadPath,
        private readonly ?ChecksumManager $checksumManager = null
    ) {
        if (!self::isReleaseVersion($version)) {
            throw DownloadException::invalidVersion($version);
        }

        // Normalize version to include 'v' prefix for GitHub releases URL
        $versionWithTag = str_starts_with($version, 'v') ? $version : 'v' . $version;

        $this->baseUrl = sprintf(
            'https://github.com/%s/releases/download/%s',
            $repository,
            $versionWithTag
        );

        // is_dir() again: another process can create the directory between the check and mkdir()
        if (!is_dir($downloadPath) && !@mkdir($downloadPath, 0755, true) && !is_dir($downloadPath)) {
            throw DownloadException::directoryNotCreated($downloadPath);
        }
    }

    /**
     * Whether $version names a release: 1.2.3 or v1.2.3. It becomes part of the download URL,
     * so nothing else passes, not even a trailing newline.
     *
     * @internal Also used by the Composer plugin
     */
    public static function isReleaseVersion(string $version): bool
    {
        return preg_match('/^v?\d+\.\d+\.\d+\z/', $version) === 1;
    }

    public function getDownloadUrl(string $binaryName): string
    {
        return $this->baseUrl . '/' . $binaryName;
    }

    /**
     * Private on purpose: a subclass must not be able to weaken the HTTPS-only,
     * redirect and TLS settings.
     *
     * @return array<int, bool|int>
     */
    private function curlOptions(): array
    {
        return [
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 3,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 300,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ];
    }

    /**
     * @param array<int, mixed> $options
     */
    private function applyCurlOptions(\CurlHandle $ch, array $options, string $url): void
    {
        // curl_setopt_array() stops at the first option cURL rejects and returns false;
        // going on would download without the options that were skipped.
        if (!curl_setopt_array($ch, $options)) {
            throw DownloadException::downloadFailed($url, 'Failed to set cURL options');
        }
    }

    public function download(string $binaryName, ?string $expectedChecksum = null): string
    {
        // Fail-closed: downloading without a checksum is never allowed.
        if ($expectedChecksum === null) {
            $hasChecksum = $this->checksumManager instanceof ChecksumManager
                && $this->checksumManager->hasChecksum($this->version, $binaryName);
            if (!$hasChecksum) {
                throw DownloadException::checksumMissing($binaryName);
            }

            $expectedChecksum = $this->checksumManager->getChecksum($this->version, $binaryName);
        }

        // Missing or disabled: without this the next lines throw an Error that no caller catches
        if (!function_exists('curl_init')) {
            throw DownloadException::curlNotAvailable();
        }

        $url = $this->getDownloadUrl($binaryName);
        $targetPath = $this->downloadPath . '/' . $binaryName;

        $this->fetch($url, $binaryName, $targetPath, $expectedChecksum, $this->curlOptions());

        return $targetPath;
    }

    /**
     * Downloads to a temporary file next to the target and renames it only after the checksum
     * matched, so a failure leaves neither a partial file nor a damaged target.
     *
     * Private on purpose, like curlOptions(): the tests pass options that allow a local HTTP server.
     *
     * @param array<int, mixed> $curlOptions
     */
    private function fetch(string $url, string $binaryName, string $targetPath, string $expectedChecksum, array $curlOptions): void
    {
        // Download using cURL
        $ch = curl_init($url);
        if ($ch === false) {
            throw DownloadException::downloadFailed($url, 'Failed to initialize cURL');
        }

        // Same directory, so that rename() is atomic. 'x' never opens an existing file or symlink.
        $tempPath = $targetPath . '.' . bin2hex(random_bytes(8)) . '.tmp';
        // Private until verified: nobody else may get a write handle that outlives the checksum check
        $umask = umask(0077);
        try {
            $fp = @fopen($tempPath, 'xb');
        } finally {
            umask($umask);
        }
        if ($fp === false) {
            throw DownloadException::downloadFailed($url, 'Failed to open target file in ' . dirname($targetPath));
        }

        try {
            try {
                $this->applyCurlOptions($ch, [CURLOPT_FILE => $fp] + $curlOptions, $url);

                $result = curl_exec($ch);

                if ($result === false) {
                    throw DownloadException::downloadFailed($url, curl_error($ch));
                }

                $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                if ($httpCode !== 200) {
                    throw DownloadException::downloadFailed($url, 'HTTP ' . $httpCode);
                }

                if (!fflush($fp)) {
                    throw DownloadException::downloadFailed($url, 'Failed to write target file');
                }
            } finally {
                fclose($fp);
            }

            // Verify checksum (always — fail-closed)
            if (hash_file('sha256', $tempPath) !== $expectedChecksum) {
                throw DownloadException::checksumMismatch($binaryName);
            }

            // FFI and dlopen() do not need the executable bit
            if (PHP_OS_FAMILY !== 'Windows' && !chmod($tempPath, 0644)) {
                throw DownloadException::downloadFailed($url, 'Failed to set file permissions');
            }

            if (!@rename($tempPath, $targetPath)) {
                throw DownloadException::downloadFailed($url, 'Failed to move the file to ' . $targetPath);
            }
        } finally {
            // Gone already after a successful rename
            if (is_file($tempPath)) {
                unlink($tempPath);
            }
        }
    }

    public function isFfiAvailable(): bool
    {
        return extension_loaded('ffi');
    }

    public function downloadForCurrentPlatform(?string $expectedChecksum = null): string
    {
        if (!$this->isFfiAvailable()) {
            throw DownloadException::ffiNotAvailable();
        }

        $binaryName = PlatformDetector::getCurrentPlatformBinaryName();

        return $this->download($binaryName, $expectedChecksum);
    }
}
