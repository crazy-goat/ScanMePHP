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
    private const PACKAGE_NAME = 'crazy-goat/scanmephp';
    private const FFI_BINARY_DIR = 'ffi-binaries';
    private const EXT_BINARY_DIR = 'ext-binaries';
    private const OPT_IN_URL = 'https://github.com/crazy-goat/ScanMePHP#checksum-verification';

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
        $installPath = $installManager->getInstallPath($package);

        // Get version - skip download for dev versions
        $version = ltrim($package->getPrettyVersion(), 'v');
        $isRelease = preg_match('/^\d+\.\d+\.\d+$/', $version) === 1;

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
            $this->io->write('   For native binaries run "composer require crazy-goat/scanmephp" to get a tagged release.');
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
                . $this->getExtensionBinaryName($os, $variant, $arch, $phpVersion);
            // The same rule as everywhere: an unverified file does not stay on disk
            if (is_file($file) && !$checksumManager->existingBinaryIsValid($version, basename($file), $file)) {
                $this->io->write('⚠️  Existing extension binary '
                    . $this->verificationFailure($version, basename($file), $checksumManager) . '.');
                $this->removeUnverifiedBinary($file);
            }

            return false;
        }

        $binaryPath = rtrim($installPath, '/') . '/' . self::EXT_BINARY_DIR;
        $binaryName = $this->getExtensionBinaryName($os, $variant, $arch, $phpVersion);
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
            $this->io->write('   Re-downloading the verified binary.');
        }

        // A pin for another binary of this version does not allow this download
        if (!$checksumManager->hasChecksum($version, $binaryName)) {
            $this->writeMissingChecksum($version, $binaryName, $checksumManager, 'extension');
            $this->io->write('   The pure PHP encoder will be used instead.');
            return false;
        }

        // Create binary directory
        if (!is_dir($binaryPath)) {
            mkdir($binaryPath, 0755, true);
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
            $this->io->write('⛔ The release has no binary ' . $binaryName . ' for this platform and PHP version.');
            return;
        }

        $this->io->write('⛔ ' . DownloadException::checksumMissing($binaryName)->getMessage());
        $this->io->write('   Verified native ' . $kind . ' install is disabled until a checksum is configured.');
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
            $this->io->write('   Re-downloading the verified library.');
        }

        // A pin for another binary of this version does not allow this download
        if (!$checksumManager->hasChecksum($version, $binaryName)) {
            $this->writeMissingChecksum($version, $binaryName, $checksumManager, 'FFI library');
            $this->io->write('   The pure PHP encoder will be used instead.');
            return;
        }

        // Create binary directory
        if (!is_dir($binaryPath)) {
            mkdir($binaryPath, 0755, true);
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
            $binaryName = $this->getExtensionBinaryName($os, $variant, $arch, $phpVersion);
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

    private function getPhpVersion(): string
    {
        $version = PHP_VERSION;
        // Extract major.minor version (e.g., 8.1 from 8.1.27)
        if (preg_match('/^(\d+\.\d+)/', $version, $matches)) {
            return $matches[1]; // Keeps the dot ("8.4"), as in the release asset names
        }
        throw new \RuntimeException('Could not determine PHP version');
    }

    private function getExtensionBinaryName(string $os, ?string $variant, string $arch, string $phpVersion): string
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
}
