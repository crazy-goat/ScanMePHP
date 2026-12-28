<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP;

class ChecksumManager
{
    private ?array $checksums = null;
    private ?string $loadProblem = null;

    public function __construct(private readonly string $projectRoot)
    {
        $this->loadChecksums();
    }

    /**
     * Why the root composer.json could not be used, or null when nothing is wrong
     * with it. In that case no checksum is pinned.
     */
    public function getLoadProblem(): ?string
    {
        return $this->loadProblem;
    }

    // Nothing here may throw: a TypeError is an \Error, escapes the plugin's
    // catch (\Exception) and aborts the whole composer install.
    private function loadChecksums(): void
    {
        $composerJsonPath = $this->projectRoot . '/composer.json';

        if (!file_exists($composerJsonPath) && !is_link($composerJsonPath)) {
            return;
        }

        // @: Composer turns a warning into an exception.
        $json = is_file($composerJsonPath) ? @file_get_contents($composerJsonPath) : false;

        if ($json === false) {
            $this->loadProblem = $composerJsonPath . ' is not a readable file.';

            return;
        }

        $section = json_decode($json, true);

        if (!is_array($section)) {
            $this->loadProblem = $composerJsonPath . ' is not a valid JSON object.';

            return;
        }

        // A malformed section is no pin at all, which is the fail-closed path.
        $keys = [];
        foreach (['extra', 'scanmephp', 'checksums'] as $key) {
            if (!array_key_exists($key, $section)) {
                return;
            }

            $keys[] = $key;
            $section = $section[$key];

            if (!is_array($section)) {
                $this->loadProblem = sprintf('"%s" in %s is not an object.', implode('.', $keys), $composerJsonPath);

                return;
            }
        }

        $this->checksums = $section;
    }

    public function getChecksum(string $version, string $binaryName): ?string
    {
        if ($this->checksums === null) {
            return null;
        }

        // Accept both '0.4.4' and 'v0.4.4' as composer.json version keys.
        $unprefixed = str_starts_with($version, 'v') ? substr($version, 1) : $version;

        $checksum = $this->checksums[$version][$binaryName]
            ?? $this->checksums['v' . $unprefixed][$binaryName]
            ?? $this->checksums[$unprefixed][$binaryName]
            ?? null;

        // Only a SHA-256 digest is usable. Anything else — an empty value, a
        // number, a whole `sha256sum` line pasted by mistake — is not a pin: it
        // can never match, so accepting it would fetch the binary and then throw
        // checksumMismatch on every install instead of refusing up front.
        return is_string($checksum) && preg_match('/^[0-9a-f]{64}$/', $checksum) === 1 ? $checksum : null;
    }

    public function hasChecksum(string $version, string $binaryName): bool
    {
        return $this->getChecksum($version, $binaryName) !== null;
    }

    public function existingBinaryIsValid(string $version, string $binaryName, string $path): bool
    {
        $checksum = $this->getChecksum($version, $binaryName);

        // Fail-closed: without a pinned checksum the file on disk cannot be
        // verified at all, so it is not accepted. The caller re-downloads it
        // through the verified download path, which refuses without a checksum
        // too instead of trusting an unknown binary.
        if ($checksum === null) {
            return false;
        }

        // Fail-closed: a file that cannot be hashed (missing/unreadable) is invalid.
        return @hash_file('sha256', $path) === $checksum;
    }
}
