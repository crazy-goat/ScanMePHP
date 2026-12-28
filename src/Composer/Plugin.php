<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Composer;

use Composer\Composer;
use Composer\EventDispatcher\EventSubscriberInterface;
use Composer\Installer\PackageEvent;
use Composer\Installer\PackageEvents;
use Composer\IO\IOInterface;
use Composer\Plugin\PluginInterface;
use Composer\Util\Platform;
use CrazyGoat\ScanMePHP\BinaryDownloader;
use CrazyGoat\ScanMePHP\ChecksumManager;
use CrazyGoat\ScanMePHP\Exception\DownloadException;
use CrazyGoat\ScanMePHP\PlatformDetector;

class Plugin implements PluginInterface, EventSubscriberInterface
{
    private const string PACKAGE_NAME = 'crazy-goat/scanmephp';
    private const string FFI_BINARY_DIR = 'ffi-binaries';
    private const string EXT_BINARY_DIR = 'ext-binaries';
    private const string OPT_IN_URL = 'https://github.com/crazy-goat/ScanMePHP#checksum-verification';
    // Also true for v0.6.0 and older, which have files for macOS
    private const string NO_MACOS_FILE = 'No release after v0.6.0 has a file for macOS';
    private const string SOURCE_ALTERNATIVES = 'The pure PHP encoder works. For native speed, build the extension with PIE '
        . '(pie install crazy-goat/qrcode-ext) or build clib/.';
    // v0.6.0 is the last release without files for Linux arm64 and PHP 8.5, v0.7.0 the last without PHP 8.6
    private const string LAST_VERSION_WITHOUT_ARM64_AND_PHP85 = '0.6.0';
    private const string LAST_VERSION_WITHOUT_PHP86 = '0.7.0';

    private Composer $composer;
    private IOInterface $io;

    public function activate(Composer $composer, IOInterface $io): void
    {
        $this->composer = $composer;
        $this->io = $io;
    }

    public function deactivate(Composer $composer, IOInterface $io): void
    {
    }

    public function uninstall(Composer $composer, IOInterface $io): void
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            PackageEvents::POST_PACKAGE_INSTALL => 'onPackageInstall',
            PackageEvents::POST_PACKAGE_UPDATE => 'onPackageUpdate',
        ];
    }

    public function onPackageInstall(PackageEvent $event): void
    {
        $operation = $event->getOperation();
        if (!$operation instanceof \Composer\DependencyResolver\Operation\InstallOperation) {
            return;
        }
        $package = $operation->getPackage();
        if ($package->getName() === self::PACKAGE_NAME) {
            $this->installBinaries($package);
        }
    }

    public function onPackageUpdate(PackageEvent $event): void
    {
        $operation = $event->getOperation();
        if (!$operation instanceof \Composer\DependencyResolver\Operation\UpdateOperation) {
            return;
        }
        $package = $operation->getTargetPackage();
        if ($package->getName() === self::PACKAGE_NAME) {
            $this->installBinaries($package);
        }
    }

    private function installBinaries(\Composer\Package\PackageInterface $package): void
    {
        // Get installation path
        $installManager = $this->composer->getInstallationManager();
        // Null only for a metapackage, and this package is a plugin
        $installPath = $installManager->getInstallPath($package)
            ?? throw new \RuntimeException('Composer reports no install path for ' . self::PACKAGE_NAME);

        // Get version - skip download for dev versions
        $isRelease = BinaryDownloader::isReleaseVersion($package->getPrettyVersion());
        $version = ltrim($package->getPrettyVersion(), 'v');

        // The root project's composer.json turns the download on: extra.scanmephp.native-binaries
        // uses checksums.json of the package, extra.scanmephp.checksums pins digests and wins
        $checksumManager = ChecksumManager::fromExtra($this->composer->getPackage()->getExtra(), $installPath);

        if ($isRelease) {
            // Same reading of the variable as Composer's HttpDownloader
            $skipReason = match (true) {
                !$checksumManager->hasChecksumForVersion($version) => $checksumManager->hasNativeBinariesSetting()
                    ? 'ScanMePHP: no SHA-256 checksum for ' . $version . ' in this package, no native binary is '
                        . 'downloaded. To pin one: ' . self::OPT_IN_URL
                    : 'ScanMePHP: native binaries are off, no SHA-256 checksum is pinned for ' . $version
                        . '. To enable them, set extra.scanmephp.native-binaries to true: ' . self::OPT_IN_URL,
                (bool) Platform::getEnv('COMPOSER_DISABLE_NETWORK') => 'ScanMePHP: COMPOSER_DISABLE_NETWORK '
                    . 'is set, no native binary is downloaded.',
                default => null,
            };

            $noReleaseFile = $this->noReleaseFile();
            if (!$checksumManager->hasChecksumForVersion($version) && $noReleaseFile !== null) {
                // The setting and a pin turn on nothing here, so do not advise them
                $skipReason = 'ScanMePHP: no native binary is downloaded. ' . $noReleaseFile;
            }

            if ($skipReason !== null) {
                $this->removeUnverifiedBinaries($installPath, $version, $checksumManager);
                $this->io->write($skipReason);
                return;
            }
        }

        $this->io->write('ScanMePHP Binary Installer (Plugin)');
        $this->io->write('====================================');
        $this->io->write('');

        if (!$isRelease) {
            $this->io->write('⚠️  Development version detected (' . $version . '). Skipping binary download.');
            $noReleaseFile = $this->noReleaseFile();
            $this->io->write('   ' . ($noReleaseFile
                ?? 'For native binaries run "composer require crazy-goat/scanmephp" to get a tagged release.'));
            return;
        }

        $this->io->write('✓ Package version: ' . $version);

        // Detect platform
        try {
            $os = PlatformDetector::getOperatingSystem();
            $arch = PlatformDetector::getArchitecture();
            $variant = $os === 'linux' ? PlatformDetector::getLinuxVariant() : null;

            $this->io->write(sprintf(
                '✓ Detected platform: %s %s%s',
                $os,
                $variant ? $variant . ' ' : '',
                $arch
            ));
        } catch (\RuntimeException $e) {
            $this->io->write('⚠️  Platform detection failed: ' . $e->getMessage());
            $this->io->write('   Skipping binary download.');
            return;
        }

        // Try to install PHP extension first (preferred for performance)
        $extInstalled = $this->installExtensionBinary($installPath, $os, $variant, $arch, $version, $checksumManager);

        // If extension not available, try FFI
        if (!$extInstalled) {
            $this->installFfiBinary($installPath, $os, $variant, $arch, $version, $checksumManager);
        }

        $this->io->write('');
    }

    private function installExtensionBinary(string $installPath, string $os, ?string $variant, string $arch, string $version, ChecksumManager $checksumManager): bool
    {
        $this->io->write('');
        $this->io->write('📦 PHP Extension Installation');
        $this->io->write('─────────────────────────────');

        // Check if extension is already loaded
        if (extension_loaded('scanmeqr')) {
            $this->io->write('✓ PHP extension scanmeqr is already loaded');
            return true;
        }

        // Get PHP version
        $phpVersion = $this->getPhpVersion();
        $this->io->write('✓ Detected PHP version: ' . $phpVersion);

        if (!$this->hasPrebuiltExtension()) {
            $this->io->write('⚠️  No prebuilt extension for ZTS or debug PHP (releases are built for NTS only), skipping it.');
            $file = rtrim($installPath, '/') . '/' . self::EXT_BINARY_DIR . '/'
                . PlatformDetector::getExtensionBinaryName($os, $variant, $arch, $phpVersion);
            // The same rule as everywhere: an unverified file does not stay on disk
            if (is_file($file) && !$checksumManager->existingBinaryIsValid($version, basename($file), $file)) {
                $this->io->write('⚠️  Existing extension binary '
                    . $this->verificationFailure($version, basename($file), $checksumManager) . '.');
                $this->removeUnverifiedBinary($file);
            }

            return false;
        }

        $binaryPath = rtrim($installPath, '/') . '/' . self::EXT_BINARY_DIR;
        $binaryName = PlatformDetector::getExtensionBinaryName($os, $variant, $arch, $phpVersion);
        $targetFile = $binaryPath . '/' . $binaryName;

        $this->io->write('✓ Target extension: ' . $binaryName);

        // Check if binary already exists
        if (is_file($targetFile)) {
            if ($checksumManager->existingBinaryIsValid($version, $binaryName, $targetFile)) {
                $this->io->write('✓ Extension binary already exists at: ' . $targetFile);
                $this->writeEnableInstructions($targetFile);
                return true;
            }

            // The on-disk binary cannot be verified: remove it, then re-download
            // through the verified (fail-closed) download path.
            $this->io->write('⚠️  Existing extension binary ' . $this->verificationFailure(
                $version,
                $binaryName,
                $checksumManager
            ) . '.');
            if (!$this->removeUnverifiedBinary($targetFile)) {
                return false;
            }
            if ($this->isPublished($binaryName) && $this->missingFromRelease($version, $binaryName) === null) {
                $this->io->write('   Re-downloading the verified binary.');
            }
        }

        // A pin cannot make a release have a file that it does not publish
        if (!$this->isPublished($binaryName)) {
            $this->writeNoReleaseBinary($binaryName);
            return false;
        }

        // An older version has no such file, also with a pin: say so instead of asking for a 404
        $missing = $this->missingFromRelease($version, $binaryName);
        if ($missing !== null) {
            $this->writeNoReleaseBinary($binaryName);
            $this->io->write('   ' . $missing);
            return false;
        }

        // A pin for another binary of this version does not allow this download
        if (!$checksumManager->hasChecksum($version, $binaryName)) {
            $this->writeMissingChecksum($version, $binaryName, $checksumManager, 'extension');
            $this->io->write('   The pure PHP encoder will be used instead.');
            return false;
        }

        // Download binary
        $this->io->write('📥 Downloading extension binary...');

        try {
            $downloader = $this->createDownloader($binaryPath, $version, $checksumManager);
            $this->io->write('   From: ' . $downloader->getDownloadUrl($binaryName));
            $this->io->write('   To:   ' . $targetFile);
            $downloader->download($binaryName);
            $this->io->write('✓ Extension binary downloaded successfully to: ' . $targetFile);
            $this->writeEnableInstructions($targetFile);
            $this->io->write('');
            return true;
        } catch (\Exception $e) {
            $this->io->write('⚠️  Extension download failed: ' . $e->getMessage());
            $this->io->write('   Falling back to FFI encoder.');
            return false;
        }
    }

    private function writeMissingChecksum(string $version, string $binaryName, ChecksumManager $checksumManager, string $kind): void
    {
        // The package lists every binary of its release, so a pin cannot help with one that it lacks
        if ($checksumManager->hasPackageChecksums($version)) {
            $this->writeNoReleaseBinary($binaryName);
            return;
        }

        $this->io->write('⛔ ' . DownloadException::checksumMissing($binaryName)->getMessage());
        $this->io->write('   Verified native ' . $kind . ' install is disabled until a checksum is configured.');
    }

    private function writeNoReleaseBinary(string $binaryName): void
    {
        if ($this->isMacos()) {
            $this->io->write('⛔ ' . self::NO_MACOS_FILE . ', so there is no ' . $binaryName . ' to download.');
            $this->io->write('   ' . self::SOURCE_ALTERNATIVES);
            return;
        }

        $this->io->write('⛔ The release has no binary ' . $binaryName . ' for this platform and PHP version.');
    }

    /** Why no release has a native file for this platform, and what works there; null when releases have one */
    private function noReleaseFile(): ?string
    {
        if ($this->isMacos()) {
            return self::NO_MACOS_FILE . '. ' . self::SOURCE_ALTERNATIVES;
        }

        try {
            if (PlatformDetector::getOperatingSystem() === 'windows') {
                return 'Releases have no file for Windows. The pure PHP encoder works.';
            }
            PlatformDetector::getArchitecture();
        } catch (\RuntimeException $e) {
            return $e->getMessage() . '. Releases have files only for Linux on x86_64 and arm64. '
                . self::SOURCE_ALTERNATIVES;
        }

        return null;
    }

    /** Why the release of an older version lacks a file that releases have now; null when it has the file */
    protected function missingFromRelease(string $version, string $binaryName): ?string
    {
        if (version_compare($version, self::LAST_VERSION_WITHOUT_ARM64_AND_PHP85, '<=')) {
            $prefix = 'Releases up to v' . self::LAST_VERSION_WITHOUT_ARM64_AND_PHP85 . ' have no ';
            if (str_contains($binaryName, '-linux-') && str_contains($binaryName, '-arm64')) {
                return $prefix . 'file for Linux arm64.';
            }
            if (str_ends_with($binaryName, '-php8.5.so')) {
                return $prefix . 'extension for PHP 8.5.';
            }
        }

        if (str_ends_with($binaryName, '-php8.6.so') && version_compare($version, self::LAST_VERSION_WITHOUT_PHP86, '<=')) {
            return 'Releases up to v' . self::LAST_VERSION_WITHOUT_PHP86 . ' have no extension for PHP 8.6.';
        }

        return null;
    }

    protected function isMacos(): bool
    {
        try {
            return PlatformDetector::getOperatingSystem() === 'macos';
        } catch (\RuntimeException) {
            return false;
        }
    }

    protected function isPublished(string $binaryName): bool
    {
        return in_array($binaryName, PlatformDetector::PUBLISHED_BINARIES, true);
    }

    /**
     * The downloaded file is inside vendor/, which a Composer update replaces, so no line here may
     * make php.ini load it from there.
     */
    private function writeEnableInstructions(string $targetFile): void
    {
        $this->io->write('');
        $this->io->write('📝 To enable the extension (recommended, builds it with PIE):');
        $this->io->write('   pie install crazy-goat/qrcode-ext');
        $this->io->write('');
        $this->io->write('   Or copy the downloaded file to your PHP extension directory:');
        $this->io->write('   cp "' . $targetFile . '" "$(php-config --extension-dir)/scanmeqr.so"');
        $this->io->write('   Then add to your php.ini:');
        $this->io->write('   extension=scanmeqr.so');
        $this->io->write('');
        $this->io->write('⚠️  Do not point php.ini at the file in vendor/: a Composer update removes it.');
    }

    private function installFfiBinary(string $installPath, string $os, ?string $variant, string $arch, string $version, ChecksumManager $checksumManager): void
    {
        $this->io->write('');
        $this->io->write('📦 FFI Library Installation');
        $this->io->write('───────────────────────────');

        // Check if FFI is available
        if (!extension_loaded('ffi')) {
            $this->io->write('⚠️  FFI extension is not available.');
            $this->io->write('   The pure PHP encoder will be used instead.');
            return;
        }

        $this->io->write('✓ FFI extension is available');

        $binaryPath = rtrim($installPath, '/') . '/' . self::FFI_BINARY_DIR;
        $binaryName = PlatformDetector::getBinaryName($os, $variant, $arch);
        $targetFile = $binaryPath . '/' . $binaryName;

        $this->io->write('✓ Target library: ' . $binaryName);

        // Check if binary already exists
        if (is_file($targetFile)) {
            if ($checksumManager->existingBinaryIsValid($version, $binaryName, $targetFile)) {
                $this->io->write('✓ FFI library already exists at: ' . $targetFile);
                $this->io->write('🎉 FFI library is ready to use!');
                return;
            }

            // The on-disk binary cannot be verified: remove it, then re-download
            // through the verified (fail-closed) download path.
            $this->io->write('⚠️  Existing FFI library ' . $this->verificationFailure(
                $version,
                $binaryName,
                $checksumManager
            ) . '.');
            if (!$this->removeUnverifiedBinary($targetFile)) {
                return;
            }
            if ($this->isPublished($binaryName) && $this->missingFromRelease($version, $binaryName) === null) {
                $this->io->write('   Re-downloading the verified library.');
            }
        }

        if (!$this->isPublished($binaryName)) {
            $this->writeNoReleaseBinary($binaryName);
            $this->io->write('   The pure PHP encoder will be used instead.');
            return;
        }

        $missing = $this->missingFromRelease($version, $binaryName);
        if ($missing !== null) {
            $this->writeNoReleaseBinary($binaryName);
            $this->io->write('   ' . $missing);
            $this->io->write('   The pure PHP encoder will be used instead.');
            return;
        }

        // A pin for another binary of this version does not allow this download
        if (!$checksumManager->hasChecksum($version, $binaryName)) {
            $this->writeMissingChecksum($version, $binaryName, $checksumManager, 'FFI library');
            $this->io->write('   The pure PHP encoder will be used instead.');
            return;
        }

        // Download binary
        $this->io->write('📥 Downloading FFI library...');

        try {
            $downloader = $this->createDownloader($binaryPath, $version, $checksumManager);
            $this->io->write('   From: ' . $downloader->getDownloadUrl($binaryName));
            $this->io->write('   To:   ' . $targetFile);
            $downloader->download($binaryName);
            $this->io->write('✓ FFI library downloaded successfully to: ' . $targetFile);
            $this->io->write('');
            $this->io->write('🎉 FFI library is ready to use!');
        } catch (\Exception $e) {
            $this->io->write('⚠️  FFI library download failed: ' . $e->getMessage());
            $this->io->write('   The pure PHP encoder will be used instead.');
        }
    }

    /**
     * For a run that downloads nothing: remove what installExtensionBinary() and installFfiBinary()
     * would remove. It takes both Linux variants, so a file of the other libc does not stay either.
     */
    private function removeUnverifiedBinaries(string $installPath, string $version, ChecksumManager $checksumManager): void
    {
        if (extension_loaded('scanmeqr')) {
            return;
        }

        try {
            $os = PlatformDetector::getOperatingSystem();
            $arch = PlatformDetector::getArchitecture();
        } catch (\RuntimeException) {
            return;
        }

        $variants = $os === 'linux' ? ['glibc', 'musl'] : [null];
        $phpVersion = $this->getPhpVersion();
        $extVerified = false;

        foreach ($variants as $variant) {
            $binaryName = PlatformDetector::getExtensionBinaryName($os, $variant, $arch, $phpVersion);
            $file = rtrim($installPath, '/') . '/' . self::EXT_BINARY_DIR . '/' . $binaryName;
            if (!is_file($file)) {
                continue;
            }
            if ($checksumManager->existingBinaryIsValid($version, $binaryName, $file)) {
                // A file that this PHP build cannot load does not replace the FFI library
                $extVerified = $this->hasPrebuiltExtension();
                continue;
            }
            $this->io->write('⚠️  Existing extension binary '
                . $this->verificationFailure($version, $binaryName, $checksumManager) . '.');
            $this->removeUnverifiedBinary($file);
        }

        if ($extVerified || !extension_loaded('ffi')) {
            return;
        }

        foreach ($variants as $variant) {
            $binaryName = PlatformDetector::getBinaryName($os, $variant, $arch);
            $file = rtrim($installPath, '/') . '/' . self::FFI_BINARY_DIR . '/' . $binaryName;
            if (!is_file($file) || $checksumManager->existingBinaryIsValid($version, $binaryName, $file)) {
                continue;
            }
            $this->io->write('⚠️  Existing FFI library '
                . $this->verificationFailure($version, $binaryName, $checksumManager) . '.');
            $this->removeUnverifiedBinary($file);
        }
    }

    protected function createDownloader(string $binaryPath, string $version, ChecksumManager $checksumManager): BinaryDownloader
    {
        return new BinaryDownloader(self::PACKAGE_NAME, $version, $binaryPath, $checksumManager);
    }

    /**
     * Why an already-present binary was rejected: a pinned checksum that does
     * not match, or no checksum at all to check it against.
     */
    private function verificationFailure(string $version, string $binaryName, ChecksumManager $checksumManager): string
    {
        if ($checksumManager->hasChecksum($version, $binaryName)) {
            return 'failed SHA-256 verification';
        }

        return 'cannot be verified: no SHA-256 checksum is pinned for ' . $binaryName;
    }

    /**
     * Delete a binary that failed verification. The loaders probe these paths
     * themselves, so a file that stays behind would be used even though the
     * installer refused it — say so instead of carrying on. The caller must not
     * continue with the same path.
     *
     * @return bool whether the path is free (true also when nothing was there)
     */
    private function removeUnverifiedBinary(string $path): bool
    {
        if (!is_file($path)) {
            return true;
        }

        if (@unlink($path)) {
            return true;
        }

        $this->io->write('⛔ Could not remove the unverifiable binary at: ' . $path);
        $this->io->write('   It is still on disk and can be loaded, so delete it by hand.');
        $this->io->write('   Nothing was downloaded in its place.');

        return false;
    }

    private function hasPrebuiltExtension(): bool
    {
        return !$this->isZts() && !$this->isDebugBuild();
    }

    protected function isZts(): bool
    {
        return (bool) PHP_ZTS;
    }

    protected function isDebugBuild(): bool
    {
        return (bool) PHP_DEBUG;
    }

    protected function getPhpVersion(): string
    {
        $version = PHP_VERSION;
        // Extract major.minor version (e.g., 8.1 from 8.1.27)
        if (preg_match('/^(\d+\.\d+)/', $version, $matches)) {
            return $matches[1]; // Keeps the dot ("8.4"), as in the release asset names
        }
        throw new \RuntimeException('Could not determine PHP version');
    }
}
