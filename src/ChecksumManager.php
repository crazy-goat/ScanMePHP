<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP;

class ChecksumManager
{
    /** @var array<mixed>|null */
    private ?array $checksums = null;

    private bool $nativeBinaries = false;

    /**
     * The content of checksums.json of the installed package, when the root project turned the setting on
     *
     * @var array<mixed>|null
     */
    private ?array $packageChecksums = null;

    public function __construct(private readonly string $projectRoot)
    {
        $this->loadChecksums();
    }

    /**
     * For a caller that already has the root package: its `extra` section, no file is read.
     *
     * @internal Used by the Composer plugin
     *
     * @param array<mixed> $extra
     * @param ?string $packageDir the installed package, whose checksums.json the native-binaries setting uses
     */
    public static function fromExtra(array $extra, ?string $packageDir = null): self
    {
        // Without the constructor, which reads a composer.json
        $manager = (new \ReflectionClass(self::class))->newInstanceWithoutConstructor();
        $manager->useExtra($extra);

        if ($manager->nativeBinaries && $packageDir !== null) {
            // A missing, unreadable or malformed file is no checksum. @: Composer turns a warning into an exception.
            $file = json_decode((string) @file_get_contents($packageDir . '/checksums.json'), true);
            $manager->packageChecksums = is_array($file) ? $file : null;
        }

        return $manager;
    }

    private function loadChecksums(): void
    {
        $composerJsonPath = $this->projectRoot . '/composer.json';

        if (!file_exists($composerJsonPath)) {
            return;
        }

        // An unreadable file is no pin either. @: Composer turns a warning into an exception.
        $json = @file_get_contents($composerJsonPath);

        if (!is_string($json)) {
            return;
        }

        $composer = json_decode($json, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            return;
        }

        $this->useExtra($composer['extra'] ?? null);
    }

    private function useExtra(mixed $extra): void
    {
        // A malformed section is no pin at all, which is the fail-closed path.
        // Assigning a scalar to the ?array property would raise a TypeError, and
        // a TypeError is an \Error: it escapes the plugin's catch (\Exception)
        // and aborts the whole composer install.
        $checksums = $extra['scanmephp']['checksums'] ?? null;
        $this->checksums = is_array($checksums) ? $checksums : null;
        $this->nativeBinaries = ($extra['scanmephp']['native-binaries'] ?? null) === true;
    }

    public function getChecksum(string $version, string $binaryName): ?string
    {
        // Accept both '0.4.4' and 'v0.4.4' as composer.json version keys.
        $unprefixed = str_starts_with($version, 'v') ? substr($version, 1) : $version;

        $checksum = $this->checksums[$version][$binaryName]
            ?? $this->checksums['v' . $unprefixed][$binaryName]
            ?? $this->checksums[$unprefixed][$binaryName]
            // A pin wins. The file of the package counts only for its own version.
            ?? (($this->packageChecksums['version'] ?? null) === $unprefixed
                ? $this->packageChecksums['sha256'][$binaryName] ?? null
                : null);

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

    public function hasNativeBinariesSetting(): bool
    {
        return $this->nativeBinaries;
    }

    /** Whether the native-binaries setting has the checksums.json of this version */
    public function hasPackageChecksums(string $version): bool
    {
        return ($this->packageChecksums['version'] ?? null) === ltrim($version, 'v');
    }

    /**
     * Whether a checksum is known for any binary of this version, pinned or from the package.
     * Without one, nothing is downloaded.
     */
    public function hasChecksumForVersion(string $version): bool
    {
        $unprefixed = str_starts_with($version, 'v') ? substr($version, 1) : $version;
        $shipped = $this->packageChecksums['sha256'] ?? null;

        foreach ([$this->checksums[$unprefixed] ?? null, $this->checksums['v' . $unprefixed] ?? null, $shipped] as $binaries) {
            foreach (is_array($binaries) ? array_keys($binaries) : [] as $binaryName) {
                if ($this->hasChecksum($version, (string) $binaryName)) {
                    return true;
                }
            }
        }

        return false;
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
