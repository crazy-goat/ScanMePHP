<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Tests\Composer;

use Composer\Composer;
use Composer\Config;
use Composer\DependencyResolver\Operation\InstallOperation;
use Composer\Installer\InstallationManager;
use Composer\Installer\PackageEvent;
use Composer\Installer\PackageEvents;
use Composer\IO\IOInterface;
use Composer\Package\PackageInterface;
use Composer\Package\RootPackageInterface;
use Composer\Repository\RepositoryInterface;
use Composer\Util\Platform;
use CrazyGoat\ScanMePHP\BinaryDownloader;
use CrazyGoat\ScanMePHP\ChecksumManager;
use CrazyGoat\ScanMePHP\Composer\Plugin;
use CrazyGoat\ScanMePHP\Exception\DownloadException;
use CrazyGoat\ScanMePHP\PlatformDetector;
use CrazyGoat\ScanMePHP\Tests\DetectionProbes;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

class PluginTest extends TestCase
{
    private string $tempDir;
    private string $installPath;

    protected function setUp(): void
    {
        $this->tempDir = sys_get_temp_dir() . '/scanme_plugin_test_' . uniqid();
        mkdir($this->tempDir, 0777, true);
        $this->installPath = $this->tempDir . '/vendor/crazy-goat/scanmephp';
    }

    protected function tearDown(): void
    {
        if (is_dir($this->tempDir)) {
            $this->recursiveDelete($this->tempDir);
        }
    }

    public function testActivateWritesNothing(): void
    {
        $io = $this->createMock(IOInterface::class);
        $io->expects($this->never())->method('write');

        (new Plugin())->activate($this->createStub(Composer::class), $io);
    }

    public function testSubscribedEventsAreThePackageInstallAndUpdateHandlers(): void
    {
        $this->assertSame([
            PackageEvents::POST_PACKAGE_INSTALL => 'onPackageInstall',
            PackageEvents::POST_PACKAGE_UPDATE => 'onPackageUpdate',
        ], Plugin::getSubscribedEvents());
    }

    public function testDownloadWithAChecksumMismatchIsReportedAndDoesNotFailTheInstall(): void
    {
        if (extension_loaded('scanmeqr')) {
            $this->markTestSkipped('scanmeqr extension loaded; the plugin skips binary installation entirely');
        }

        $binaryName = $this->extensionBinaryName();
        $binaryDir = $this->installPath . '/ext-binaries';
        $extDownloader = new FailingStubBinaryDownloader(
            $binaryDir,
            DownloadException::checksumMismatch($binaryName)
        );
        $plugin = new StubDownloaderPlugin($this->downloadFactory($extDownloader));

        // Returns normally: an exception here would abort composer install.
        $output = implode("\n", $this->runPackageInstall($this->pinnedComposerJson(), $plugin));

        $this->assertSame(1, $extDownloader->downloadCalls);
        $this->assertStringContainsString('Checksum verification failed for: ' . $binaryName, $output);
        $this->assertStringNotContainsString('downloaded successfully', $output);
        $this->assertStringNotContainsString('extension=', $output);
        $this->assertFileDoesNotExist($binaryDir . '/' . $binaryName);
    }

    public function testPackageInstallSeesTheLoadedExtension(): void
    {
        if (!extension_loaded('scanmeqr')) {
            if (getenv('SCANME_REQUIRE_EXTENSION') === '1') {
                self::fail('The scanmeqr extension is not loaded');
            }

            $this->markTestSkipped('The scanmeqr extension is not loaded');
        }

        $output = $this->runPackageInstall($this->pinnedComposerJson());

        $this->assertContains('✓ PHP extension scanmeqr is already loaded', $output);
    }

    /** @return iterable<string, array{string, string, bool, string}> */
    public static function unknownPlatformInstalls(): iterable
    {
        foreach ([true, false] as $enabled) {
            $setting = $enabled ? 'on' : 'off';
            yield 'processor, native binaries ' . $setting => ['Linux', 'riscv64', $enabled, 'Unsupported architecture: riscv64'];
            yield 'system, native binaries ' . $setting => ['BSD', 'amd64', $enabled, 'Unsupported OS: BSD'];
        }
    }

    #[DataProvider('unknownPlatformInstalls')]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testPackageInstallDoesNotStopOnAnUnknownPlatform(
        string $osFamily,
        string $machine,
        bool $nativeBinaries,
        string $expected
    ): void {
        DetectionProbes::$osFamily = $osFamily;
        DetectionProbes::$machine = $machine;
        require dirname(__DIR__) . '/fixtures/detection-stubs.inc';

        mkdir($this->installPath, 0777, true);
        file_put_contents($this->installPath . '/checksums.json', (string) json_encode([
            'version' => '0.4.6',
            'sha256' => ['some-binary' => hash('sha256', 'binary')],
        ]));
        $plugin = new UrlRecordingPlugin();

        // Returns normally: an exception here would abort composer install.
        $output = $this->runPackageInstall([
            'extra' => ['scanmephp' => ['native-binaries' => $nativeBinaries]],
        ], $plugin);

        $this->assertStringContainsString($expected, implode("\n", $output));
        $this->assertSame([], $plugin->urls);
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function macosInstalls(): array
    {
        $names = ['php-ext-macos-arm64-php' . PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION . '.so', 'libscanme_qr-macos-arm64.dylib'];

        return [
            'no setting' => [[]],
            'the setting' => [['native-binaries' => true]],
            'the setting, no checksum for this version' => [['native-binaries' => true], '0.4.5'],
            // v0.6.0 had these files, so a project can still pin them
            'pins for the macOS files' => [['checksums' => ['0.4.6' => array_fill_keys($names, hash('sha256', 'pinned'))]]],
        ];
    }

    /**
     * @param array<string, mixed> $setting
     */
    #[DataProvider('macosInstalls')]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testNothingIsDownloadedOnMacos(array $setting, string $packageChecksumsVersion = '0.4.6'): void
    {
        if (extension_loaded('scanmeqr')) {
            $this->markTestSkipped('scanmeqr extension loaded; the plugin skips binary installation entirely');
        }

        DetectionProbes::$osFamily = 'Darwin';
        DetectionProbes::$machine = 'arm64';
        require dirname(__DIR__) . '/fixtures/detection-stubs.inc';

        $this->writePackageChecksums($packageChecksumsVersion, hash('sha256', 'released'));
        $files = [
            $this->installPath . '/ext-binaries/php-ext-macos-arm64-php' . PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION . '.so',
        ];
        if (extension_loaded('ffi')) {
            $files[] = $this->installPath . '/ffi-binaries/libscanme_qr-macos-arm64.dylib';
        }
        foreach ($files as $file) {
            mkdir(dirname($file), 0777, true);
            file_put_contents($file, 'unverified');
        }
        // Not EveryPlatformPlugin: this test is about the files that the releases really have
        $plugin = new class () extends Plugin {
            public int $downloaders = 0;

            protected function createDownloader(string $binaryPath, string $version, ChecksumManager $checksumManager): \CrazyGoat\ScanMePHP\Tests\Composer\FailingStubBinaryDownloader
            {
                $this->downloaders++;

                return new FailingStubBinaryDownloader($binaryPath);
            }
        };

        $output = implode("\n", $this->runPackageInstall(['extra' => ['scanmephp' => $setting]], $plugin));

        $this->assertSame(0, $plugin->downloaders);
        $this->assertStringContainsString('No release after v0.6.0 has a file for macOS', $output);
        $this->assertStringContainsString('pure PHP encoder', $output);
        $this->assertStringContainsString('pie install crazy-goat/qrcode-ext', $output);
        $this->assertStringContainsString('clib/', $output);
        $this->assertStringNotContainsString('Re-downloading', $output);
        // Neither the setting nor a pin turns a download on where there is no file
        $this->assertStringNotContainsString('set extra.scanmephp.native-binaries', $output);
        $this->assertStringNotContainsString('To pin one', $output);
        $this->assertStringNotContainsString('#checksum-verification', $output);
        foreach ($files as $file) {
            $this->assertFileDoesNotExist($file);
        }
    }

    /** @return iterable<string, array{string, bool}> */
    public static function versionsWithoutPhp86(): iterable
    {
        yield 'last release without it' => ['0.7.0', false];
        yield 'older release' => ['0.6.0', false];
        yield 'next release' => ['0.7.1', true];
    }

    #[DataProvider('versionsWithoutPhp86')]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testPhp86ExtensionIsRequestedOnlyFromAReleaseThatHasIt(string $version, bool $requested): void
    {
        if (extension_loaded('scanmeqr')) {
            $this->markTestSkipped('scanmeqr extension loaded; the plugin skips binary installation entirely');
        }

        DetectionProbes::$osFamily = 'Linux';
        DetectionProbes::$machine = 'x86_64';
        DetectionProbes::$maps = '/usr/lib/x86_64-linux-gnu/libc.so.6';
        require dirname(__DIR__) . '/fixtures/detection-stubs.inc';

        $name = 'php-ext-linux-glibc-x86_64-php8.6.so';
        $plugin = new class () extends Plugin {
            /** @var list<string> */
            public array $urls = [];

            protected function getPhpVersion(): string
            {
                return '8.6';
            }

            protected function createDownloader(string $binaryPath, string $version, ChecksumManager $checksumManager): \CrazyGoat\ScanMePHP\Tests\Composer\FailingStubBinaryDownloader
            {
                $this->urls[] = basename($binaryPath);

                return new FailingStubBinaryDownloader($binaryPath);
            }
        };

        // A pin must not make the plugin ask for a file that the release does not have
        $output = implode("\n", $this->runPackageInstall([
            'extra' => ['scanmephp' => ['checksums' => [$version => [$name => hash('sha256', 'pinned')]]]],
        ], $plugin, 'vendor', 'v' . $version));

        $this->assertSame($requested, in_array('ext-binaries', $plugin->urls, true));
        if (!$requested) {
            $this->assertStringContainsString('The release has no binary ' . $name, $output);
            $this->assertStringContainsString('Releases up to v0.7.0 have no extension for PHP 8.6', $output);
        }
    }

    /** @return iterable<string, array{string, string, string, ?string}> */
    public static function filesAddedAfterV060(): iterable
    {
        yield 'arm64 extension' => ['aarch64', '8.4', '0.6.0', 'Releases up to v0.6.0 have no file for Linux arm64'];
        yield 'arm64 extension, next release' => ['aarch64', '8.4', '0.7.0', null];
        yield 'PHP 8.5' => ['x86_64', '8.5', '0.6.0', 'Releases up to v0.6.0 have no extension for PHP 8.5'];
        yield 'PHP 8.5, next release' => ['x86_64', '8.5', '0.7.0', null];
        yield 'PHP 8.4' => ['x86_64', '8.4', '0.6.0', null];
    }

    #[DataProvider('filesAddedAfterV060')]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testNoFileIsRequestedThatV060DoesNotHave(
        string $machine,
        string $phpVersion,
        string $version,
        ?string $reason
    ): void {
        if (extension_loaded('scanmeqr')) {
            $this->markTestSkipped('scanmeqr extension loaded; the plugin skips binary installation entirely');
        }

        DetectionProbes::$osFamily = 'Linux';
        DetectionProbes::$machine = $machine;
        DetectionProbes::$maps = '/usr/lib/libc.so.6';
        require dirname(__DIR__) . '/fixtures/detection-stubs.inc';

        $arch = $machine === 'aarch64' ? 'arm64' : $machine;
        $names = [
            "php-ext-linux-glibc-$arch-php$phpVersion.so",
            "libscanme_qr-linux-glibc-$arch.so",
        ];
        $plugin = new class ($phpVersion) extends Plugin {
            /** @var list<string> */
            public array $directories = [];

            public function __construct(private readonly string $phpVersion)
            {
            }

            protected function getPhpVersion(): string
            {
                return $this->phpVersion;
            }

            protected function createDownloader(string $binaryPath, string $version, ChecksumManager $checksumManager): \CrazyGoat\ScanMePHP\Tests\Composer\FailingStubBinaryDownloader
            {
                $this->directories[] = basename($binaryPath);

                return new FailingStubBinaryDownloader($binaryPath);
            }
        };

        $pins = array_fill_keys($names, hash('sha256', 'pinned'));
        $output = implode("\n", $this->runPackageInstall([
            'extra' => ['scanmephp' => ['checksums' => [$version => $pins]]],
        ], $plugin, 'vendor', 'v' . $version));

        // The stubs report ext-ffi, so the FFI library is tried after the extension
        $expected = match (true) {
            $reason === null => ['ext-binaries', 'ffi-binaries'],
            $arch === 'arm64' => [],
            default => ['ffi-binaries'],
        };
        $this->assertSame($expected, $plugin->directories);
        if ($reason !== null) {
            $this->assertStringContainsString($reason, $output);
        }
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function platformsWithNoReleaseFile(): iterable
    {
        yield 'macOS' => ['Darwin', 'arm64', 'No release after v0.6.0 has a file for macOS'];
        yield 'Windows' => ['Windows', 'AMD64', 'Releases have no file for Windows'];
        yield 'processor' => ['Linux', 'riscv64', 'Unsupported architecture: riscv64'];
        yield 'system' => ['BSD', 'amd64', 'Unsupported OS: BSD'];
    }

    #[DataProvider('platformsWithNoReleaseFile')]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testNoAdviceThatDownloadsNothing(string $osFamily, string $machine, string $reason): void
    {
        DetectionProbes::$osFamily = $osFamily;
        DetectionProbes::$machine = $machine;
        require dirname(__DIR__) . '/fixtures/detection-stubs.inc';

        foreach (['v0.4.6', 'dev-main'] as $version) {
            $output = implode("\n", $this->runPackageInstall([], new Plugin(), 'vendor', $version));

            $this->assertStringContainsString($reason, $output);
            $this->assertStringContainsString('pure PHP encoder', $output);
            $this->assertStringNotContainsString('native-binaries', $output);
            $this->assertDoesNotMatchRegularExpression('/\bpin\b/i', $output);
            $this->assertStringNotContainsString('tagged release', $output);
            $this->assertStringNotContainsString('composer require', $output);
        }
    }

    public function testPackageInstallRefusesBinaryDownloadWithoutChecksums(): void
    {
        $output = $this->runPackageInstall(['name' => 'test/project']);

        $this->assertCount(1, $output);
        $this->assertStringContainsString('https://github.com/crazy-goat/ScanMePHP#checksum-verification', $output[0]);
        $this->assertDirectoryDoesNotExist($this->installPath);
    }

    public function testPackageInstallWithoutAPinForThisVersionCreatesNoDownloader(): void
    {
        $plugin = new UrlRecordingPlugin();

        $output = $this->runPackageInstall([
            'name' => 'test/project',
            'extra' => ['scanmephp' => ['checksums' => [
                '0.4.5' => [$this->extensionBinaryName() => hash('sha256', 'old')],
            ]]],
        ], $plugin);

        $this->assertCount(1, $output);
        $this->assertSame([], $plugin->urls);
        $this->assertDirectoryDoesNotExist($this->installPath);
    }

    public function testPackageInstallDownloadsNothingWhenComposerNetworkIsDisabled(): void
    {
        if (extension_loaded('scanmeqr')) {
            $this->markTestSkipped('scanmeqr extension loaded; the plugin skips binary installation entirely');
        }

        $plugin = new UrlRecordingPlugin();
        Platform::putEnv('COMPOSER_DISABLE_NETWORK', '1');

        try {
            $output = $this->runPackageInstall($this->pinnedComposerJson(), $plugin);
        } finally {
            Platform::clearEnv('COMPOSER_DISABLE_NETWORK');
        }

        $this->assertCount(1, $output);
        $this->assertStringContainsString('COMPOSER_DISABLE_NETWORK', $output[0]);
        $this->assertSame([], $plugin->urls);
        $this->assertDirectoryDoesNotExist($this->installPath);
    }

    public function testPackageInstallDoesNotRequestABinaryWhenOnlyAnotherOneIsPinned(): void
    {
        if (extension_loaded('scanmeqr')) {
            $this->markTestSkipped('scanmeqr extension loaded; the plugin skips binary installation entirely');
        }

        $plugin = new UrlRecordingPlugin();

        $output = implode("\n", $this->runPackageInstall([
            'name' => 'test/project',
            'extra' => ['scanmephp' => ['checksums' => [
                '0.4.6' => ['another-binary' => hash('sha256', 'pinned')],
            ]]],
        ], $plugin));

        $this->assertStringContainsString(
            'No SHA-256 checksum configured for binary ' . $this->extensionBinaryName(),
            $output
        );
        $this->assertSame([], $plugin->urls);
        $this->assertDirectoryDoesNotExist($this->installPath);
    }

    public function testPackageInstallRemovesMismatchingBinaryWhenComposerNetworkIsDisabled(): void
    {
        if (extension_loaded('scanmeqr')) {
            $this->markTestSkipped('scanmeqr extension loaded; the plugin skips binary installation entirely');
        }

        $binaryDir = $this->installPath . '/ext-binaries';
        mkdir($binaryDir, 0777, true);
        $binaryPath = $binaryDir . '/' . $this->extensionBinaryName();
        file_put_contents($binaryPath, 'tampered-binary-content');

        $plugin = new UrlRecordingPlugin();
        Platform::putEnv('COMPOSER_DISABLE_NETWORK', '1');

        try {
            $this->runPackageInstall($this->pinnedComposerJson(), $plugin);
        } finally {
            Platform::clearEnv('COMPOSER_DISABLE_NETWORK');
        }

        $this->assertFileDoesNotExist($binaryPath);
        $this->assertSame([], $plugin->urls);
    }

    public function testPackageInstallAcceptsAVPrefixedVersionKeyAsTheOptIn(): void
    {
        if (extension_loaded('scanmeqr')) {
            $this->markTestSkipped('scanmeqr extension loaded; the plugin skips binary installation entirely');
        }

        $plugin = new UrlRecordingPlugin();

        $this->runPackageInstall([
            'name' => 'test/project',
            'extra' => ['scanmephp' => ['checksums' => [
                'v0.4.6' => [$this->extensionBinaryName() => hash('sha256', 'pinned')],
            ]]],
        ], $plugin);

        $this->assertNotSame([], $plugin->urls);
    }

    public function testPackageInstallPrintsUrlAndTargetBeforeDownloading(): void
    {
        if (extension_loaded('scanmeqr')) {
            $this->markTestSkipped('scanmeqr extension loaded; the plugin skips binary installation entirely');
        }

        $binaryName = $this->extensionBinaryName();
        $target = $this->installPath . '/ext-binaries/' . $binaryName;

        $output = implode("\n", $this->runPackageInstall($this->pinnedComposerJson(), new UrlRecordingPlugin()));

        $url = 'https://github.com/crazy-goat/scanmephp/releases/download/v0.4.6/' . $binaryName;
        $this->assertStringContainsString('From: ' . $url . "\n   To:   " . $target, $output);
        $this->assertLessThan(strpos($output, 'download failed'), strpos($output, $url));
    }

    public function testDownloadedExtensionComesWithInstructionsThatSurviveAnUpdate(): void
    {
        if (extension_loaded('scanmeqr')) {
            $this->markTestSkipped('scanmeqr extension loaded; the plugin skips binary installation entirely');
        }

        $binaryDir = $this->installPath . '/ext-binaries';
        $plugin = new StubDownloaderPlugin($this->downloadFactory(new SucceedingStubBinaryDownloader($binaryDir)));

        $output = implode("\n", $this->runPackageInstall($this->pinnedComposerJson(), $plugin));

        $this->assertEnableInstructions($binaryDir . '/' . $this->extensionBinaryName(), $output);
    }

    public function testAVersionWithATrailingNewlineIsNotARelease(): void
    {
        $output = implode("\n", $this->runPackageInstall(['name' => 'test/project'], null, 'vendor', "1.2.3\n"));

        $this->assertStringContainsString('Development version detected', $output);
    }

    public function testDevelopmentVersionMessageNamesNoFixedVersion(): void
    {
        $output = implode("\n", $this->runPackageInstall(['name' => 'test/project'], null, 'vendor', 'dev-main'));

        $this->assertStringContainsString('Development version detected (dev-main)', $output);
        $this->assertStringContainsString('composer require crazy-goat/scanmephp', $output);
        $this->assertStringNotContainsString('0.4', $output);
    }

    private function assertEnableInstructions(string $binaryPath, string $output): void
    {
        $pie = strpos($output, 'pie install crazy-goat/qrcode-ext');
        $copy = strpos($output, 'cp "' . $binaryPath . '" "$(php-config --extension-dir)/scanmeqr.so"');
        $this->assertNotFalse($pie);
        $this->assertNotFalse($copy);
        $this->assertLessThan($copy, $pie, 'PIE is the recommended way');
        $this->assertStringContainsString("extension=scanmeqr.so\n", $output . "\n");
        $this->assertStringContainsString('Do not point php.ini at the file in vendor/', $output);
        // No line that could be pasted into php.ini names another file
        $this->assertSame(1, substr_count($output, 'extension='));
    }

    #[DataProvider('buildTypes')]
    public function testPrebuiltExtensionIsDownloadedOnlyForANonThreadSafeReleaseBuild(bool $zts, bool $debug): void
    {
        if (extension_loaded('scanmeqr')) {
            $this->markTestSkipped('scanmeqr extension loaded; the plugin skips binary installation entirely');
        }

        $plugin = new BuildTypePlugin($zts, $debug);
        $binaryName = $this->extensionBinaryName();
        $ffiName = PlatformDetector::getCurrentPlatformBinaryName();

        $output = implode("\n", $this->runPackageInstall([
            'name' => 'test/project',
            'extra' => ['scanmephp' => ['checksums' => ['0.4.6' => [
                $binaryName => hash('sha256', 'pinned'),
                $ffiName => hash('sha256', 'pinned'),
            ]]]],
        ], $plugin));

        $supported = !$zts && !$debug;
        $this->assertSame($supported, str_contains($output, 'From: https://github.com/crazy-goat/scanmephp/releases/download/v0.4.6/' . $binaryName));
        $this->assertSame(!$supported, str_contains($output, 'No prebuilt extension for ZTS or debug PHP'));
        // The extension stub fails, so the FFI library is tried in every case
        $this->assertSame(extension_loaded('ffi'), str_contains($output, $ffiName));
    }

    /**
     * @return array<string, array{bool, bool}>
     */
    public static function buildTypes(): array
    {
        return [
            'NTS release build' => [false, false],
            'ZTS' => [true, false],
            'debug' => [false, true],
        ];
    }

    public function testAnUnverifiedExtensionIsRemovedOnZtsToo(): void
    {
        if (extension_loaded('scanmeqr')) {
            $this->markTestSkipped('scanmeqr extension loaded; the plugin skips binary installation entirely');
        }

        $binaryDir = $this->installPath . '/ext-binaries';
        mkdir($binaryDir, 0777, true);
        $binaryPath = $binaryDir . '/' . $this->extensionBinaryName();
        file_put_contents($binaryPath, 'tampered-binary-content');

        $output = implode("\n", $this->runPackageInstall($this->pinnedComposerJson(), new BuildTypePlugin(true, false)));

        $this->assertStringContainsString('Existing extension binary failed SHA-256 verification', $output);
        $this->assertFileDoesNotExist($binaryPath);
    }

    /**
     * release-build.yml builds exactly the published binaries, under the names the plugin asks for (#281).
     */
    public function testTheReleaseWorkflowBuildsThePublishedBinaries(): void
    {
        $workflow = (string) file_get_contents(__DIR__ . '/../../.github/workflows/release-build.yml');
        $job = function (string $name) use ($workflow): string {
            $this->assertSame(1, preg_match('/^  ' . $name . ':\n(.*?)(?=^  [\w-]+:\n)/ms', $workflow, $block), "No $name job");

            return $block[1] ?? '';
        };
        $built = [];

        preg_match_all('/\{ variant: (\w+), arch: (\w+),/', $job('build-ffi-linux'), $matches, PREG_SET_ORDER);
        foreach ($matches as [, $variant, $arch]) {
            $built[] = PlatformDetector::getBinaryName('linux', $variant, $arch);
        }

        preg_match_all('/\{ variant: (\w+), arch: (\w+), php-version: \'([\d.]+)\',/', $job('build-ext-linux'), $matches, PREG_SET_ORDER);
        foreach ($matches as [, $variant, $arch, $phpVersion]) {
            $built[] = PlatformDetector::getExtensionBinaryName('linux', $variant, $arch, $phpVersion);
        }

        $published = PlatformDetector::PUBLISHED_BINARIES;
        sort($built);
        sort($published);
        $this->assertSame($published, $built);
    }

    public function testNoDownloadIsTriedForABinaryThatNoReleaseHas(): void
    {
        if (extension_loaded('scanmeqr')) {
            $this->markTestSkipped('scanmeqr extension loaded; the plugin skips binary installation entirely');
        }

        $os = PlatformDetector::getOperatingSystem();
        $variant = $os === 'linux' ? PlatformDetector::getLinuxVariant() : null;
        $binaryName = PlatformDetector::getExtensionBinaryName($os, $variant, PlatformDetector::getArchitecture(), '8.3');
        $downloader = new FailingStubBinaryDownloader($this->installPath . '/ext-binaries');

        $output = implode("\n", $this->runPackageInstall([
            'name' => 'test/project',
            'extra' => ['scanmephp' => ['checksums' => ['0.4.6' => [$binaryName => hash('sha256', 'pinned')]]]],
        ], new OldPhpPlugin($downloader)));

        $this->assertStringContainsString($this->noReleaseFile($binaryName), $output);
        $this->assertSame(0, $downloader->downloadCalls);
    }

    public function testPackageInstallKeepsExistingBinaryWhenChecksumMatches(): void
    {
        if (extension_loaded('scanmeqr')) {
            $this->markTestSkipped('scanmeqr extension loaded; the plugin skips binary installation entirely');
        }

        $binaryName = $this->extensionBinaryName();
        $binaryDir = $this->installPath . '/ext-binaries';
        mkdir($binaryDir, 0777, true);
        $binaryPath = $binaryDir . '/' . $binaryName;
        file_put_contents($binaryPath, 'verified-binary-content');

        $output = $this->runPackageInstall([
            'name' => 'test/project',
            'extra' => [
                'scanmephp' => [
                    'checksums' => [
                        '0.4.6' => [$binaryName => hash('sha256', 'verified-binary-content')],
                    ],
                ],
            ],
        ]);

        $output = implode("\n", $output);
        $this->assertStringContainsString('already exists', $output);
        $this->assertEnableInstructions($binaryPath, $output);
        $this->assertStringNotContainsString('Re-downloading', $output);
        $this->assertSame('verified-binary-content', file_get_contents($binaryPath));
        $this->assertSame([$binaryName], array_map(basename(...), glob($binaryDir . '/*') ?: []));
    }

    public function testPackageInstallRemovesUnverifiedBinaryWhenNoChecksumIsPinned(): void
    {
        if (extension_loaded('scanmeqr')) {
            $this->markTestSkipped('scanmeqr extension loaded; the plugin skips binary installation entirely');
        }

        $binaryName = $this->extensionBinaryName();
        $binaryDir = $this->installPath . '/ext-binaries';
        mkdir($binaryDir, 0777, true);
        $binaryPath = $binaryDir . '/' . $binaryName;
        file_put_contents($binaryPath, 'unverified-binary-content');

        $extDownloader = new FailingStubBinaryDownloader($binaryDir);
        $plugin = new StubDownloaderPlugin($this->downloadFactory($extDownloader));

        $output = $this->runPackageInstall(['name' => 'test/project'], $plugin);

        $output = implode("\n", $output);
        $this->assertStringContainsString('cannot be verified', $output);
        $this->assertStringNotContainsString('already exists', $output);
        $this->assertFileDoesNotExist($binaryPath, 'an unverifiable binary must not stay where the loader can pick it up');
        $this->assertSame(0, $extDownloader->downloadCalls, 'nothing is downloaded without a pin');
    }

    public function testTheSettingDownloadsWithTheChecksumsOfThePackage(): void
    {
        if (extension_loaded('scanmeqr')) {
            $this->markTestSkipped('scanmeqr extension loaded; the plugin skips binary installation entirely');
        }

        $this->writePackageChecksums('0.4.6', hash('sha256', 'released'));
        $plugin = new UrlRecordingPlugin();

        $this->runPackageInstall($this->settingComposerJson(), $plugin);

        $this->assertNotSame([], $plugin->urls);
    }

    #[DataProvider('packageChecksumCases')]
    public function testAnExistingBinaryIsCheckedAgainstTheChecksumsOfThePackage(
        string $fileContent,
        ?string $pinnedContent,
        bool $kept
    ): void {
        if (extension_loaded('scanmeqr')) {
            $this->markTestSkipped('scanmeqr extension loaded; the plugin skips binary installation entirely');
        }

        $this->writePackageChecksums('0.4.6', hash('sha256', $fileContent));
        $binaryName = $this->extensionBinaryName();
        $binaryPath = $this->installPath . '/ext-binaries/' . $binaryName;
        mkdir(dirname($binaryPath), 0777, true);
        file_put_contents($binaryPath, 'on-disk');
        $composerJson = $this->settingComposerJson();
        if ($pinnedContent !== null) {
            $composerJson['extra']['scanmephp']['checksums'] = [
                '0.4.6' => [$binaryName => hash('sha256', $pinnedContent)],
            ];
        }

        $this->runPackageInstall($composerJson, new UrlRecordingPlugin());

        $this->assertSame($kept, is_file($binaryPath));
    }

    /**
     * @return array<string, array{string, ?string, bool}>
     */
    public static function packageChecksumCases(): array
    {
        return [
            'the digest of the package matches' => ['on-disk', null, true],
            'the digest of the package differs' => ['released', null, false],
            'a matching pin wins over the package' => ['released', 'on-disk', true],
            'a different pin wins over the package' => ['on-disk', 'pinned', false],
        ];
    }

    /**
     * @param array<string, mixed> $extra
     */
    #[DataProvider('noDownloadCases')]
    public function testNothingIsDownloadedWithoutTheSettingOrAChecksumForTheVersion(
        string $fileVersion,
        array $extra,
        string $message
    ): void {
        $this->writePackageChecksums($fileVersion, hash('sha256', 'released'));
        $plugin = new UrlRecordingPlugin();

        $output = $this->runPackageInstall(['name' => 'test/project', 'extra' => $extra], $plugin);

        $this->assertCount(1, $output);
        $this->assertStringContainsString($message, $output[0]);
        $this->assertSame([], $plugin->urls);
        $this->assertDirectoryDoesNotExist($this->installPath . '/ext-binaries');
        $this->assertDirectoryDoesNotExist($this->installPath . '/ffi-binaries');
    }

    /**
     * @return array<string, array{string, array<string, mixed>, string}>
     */
    public static function noDownloadCases(): array
    {
        $off = 'set extra.scanmephp.native-binaries to true';

        return [
            'no setting' => ['0.4.6', [], $off],
            'the setting is a string' => ['0.4.6', ['scanmephp' => ['native-binaries' => 'true']], $off],
            'the file is for another version' => [
                '0.4.5',
                ['scanmephp' => ['native-binaries' => true]],
                'no SHA-256 checksum for 0.4.6 in this package',
            ],
        ];
    }

    public function testABinaryThatTheReleaseDoesNotHaveIsNotReportedAsAMissingPin(): void
    {
        if (extension_loaded('scanmeqr')) {
            $this->markTestSkipped('scanmeqr extension loaded; the plugin skips binary installation entirely');
        }

        mkdir($this->installPath, 0777, true);
        file_put_contents($this->installPath . '/checksums.json', json_encode([
            'version' => '0.4.6',
            'run' => 1,
            'sha256' => ['another-binary.so' => hash('sha256', 'released')],
        ], JSON_THROW_ON_ERROR));
        $plugin = new UrlRecordingPlugin();

        $output = implode("\n", $this->runPackageInstall($this->settingComposerJson(), $plugin));

        $this->assertStringContainsString($this->noReleaseFile($this->extensionBinaryName()), $output);
        $this->assertStringNotContainsString('extra.scanmephp.checksums', $output);
        $this->assertSame([], $plugin->urls);
    }

    private function noReleaseFile(string $binaryName): string
    {
        return 'The release has no binary ' . $binaryName;
    }

    private function writePackageChecksums(string $version, string $digest): void
    {
        mkdir($this->installPath, 0777, true);
        file_put_contents($this->installPath . '/checksums.json', json_encode([
            'version' => $version,
            'run' => 1,
            'sha256' => [$this->extensionBinaryName() => $digest],
        ], JSON_THROW_ON_ERROR));
    }

    /**
     * @return array{name: string, extra: array{scanmephp: array<string, mixed>}}
     */
    private function settingComposerJson(): array
    {
        return ['name' => 'test/project', 'extra' => ['scanmephp' => ['native-binaries' => true]]];
    }

    /**
     * The pins come from the root package that Composer loaded, not from a file next to vendor-dir (#301).
     */
    #[DataProvider('projectLayouts')]
    public function testPackageInstallReadsThePinsFromTheRootPackage(string $vendorDir): void
    {
        if (extension_loaded('scanmeqr')) {
            $this->markTestSkipped('scanmeqr extension loaded; the plugin skips binary installation entirely');
        }

        // With COMPOSER=composer-dev.json this file is not the root package
        file_put_contents($this->tempDir . '/composer.json', '{"name":"test/decoy"}');
        $plugin = new UrlRecordingPlugin();

        $this->runPackageInstall($this->pinnedComposerJson(), $plugin, $vendorDir);

        $this->assertNotSame([], $plugin->urls);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function projectLayouts(): array
    {
        return [
            'nested vendor-dir' => ['lib/vendor'],
            'COMPOSER names another file' => ['vendor'],
        ];
    }

    public function testPackageInstallSurvivesANonStringPin(): void
    {
        if (extension_loaded('scanmeqr')) {
            $this->markTestSkipped('scanmeqr extension loaded; the plugin skips binary installation entirely');
        }

        $binaryName = $this->extensionBinaryName();
        $binaryDir = $this->installPath . '/ext-binaries';
        mkdir($binaryDir, 0777, true);
        $binaryPath = $binaryDir . '/' . $binaryName;
        file_put_contents($binaryPath, 'unverified-binary-content');

        $extDownloader = new FailingStubBinaryDownloader($binaryDir);
        $plugin = new StubDownloaderPlugin($this->downloadFactory($extDownloader));

        // A hand-edited composer.json can hold a number where a digest belongs.
        // On main that value comes back out of getChecksum(): ?string as an int,
        // which is a TypeError — and an Error, so it escapes the installer's
        // catch(\Exception) and kills the whole composer install.
        $output = $this->runPackageInstall([
            'name' => 'test/project',
            'extra' => [
                'scanmephp' => [
                    'checksums' => ['0.4.6' => [$binaryName => 12345]],
                ],
            ],
        ], $plugin);

        $output = implode("\n", $output);
        $this->assertStringContainsString('cannot be verified', $output);
        $this->assertFileDoesNotExist($binaryPath);
        $this->assertSame(0, $extDownloader->downloadCalls);
    }

    public function testPackageInstallSurvivesANonStringChecksumSection(): void
    {
        if (extension_loaded('scanmeqr')) {
            $this->markTestSkipped('scanmeqr extension loaded; the plugin skips binary installation entirely');
        }

        $binaryName = $this->extensionBinaryName();
        $binaryDir = $this->installPath . '/ext-binaries';
        mkdir($binaryDir, 0777, true);
        $binaryPath = $binaryDir . '/' . $binaryName;
        file_put_contents($binaryPath, 'unverified-binary-content');

        $extDownloader = new FailingStubBinaryDownloader($binaryDir);
        $plugin = new StubDownloaderPlugin($this->downloadFactory($extDownloader));

        // A scalar where the version map belongs. On main this reached the
        // ?array property assignment and raised a TypeError, which is an Error
        // and therefore escapes the plugin's catch (\Exception).
        $output = $this->runPackageInstall([
            'name' => 'test/project',
            'extra' => ['scanmephp' => ['checksums' => 'oops']],
        ], $plugin);

        $output = implode("\n", $output);
        $this->assertStringContainsString('cannot be verified', $output);
        $this->assertFileDoesNotExist($binaryPath);
        $this->assertSame(0, $extDownloader->downloadCalls);
    }

    public function testPackageInstallRefusesAWholeSha256SumLineBeforeDownloading(): void
    {
        if (extension_loaded('scanmeqr')) {
            $this->markTestSkipped('scanmeqr extension loaded; the plugin skips binary installation entirely');
        }

        $binaryName = $this->extensionBinaryName();
        $digest = hash('sha256', 'verified-binary-content');

        // The mistake the README warns about: the whole checksums.txt line as
        // the value. No stub downloader: without a usable digest the plugin
        // returns before it creates one.
        $output = $this->runPackageInstall([
            'name' => 'test/project',
            'extra' => [
                'scanmephp' => [
                    'checksums' => ['0.4.6' => [$binaryName => $digest . '  ' . $binaryName]],
                ],
            ],
        ]);

        $output = implode("\n", $output);
        // A whole line is not a digest, so there is no pin for this version at all.
        $this->assertStringContainsString('no SHA-256 checksum is pinned', $output);
        $this->assertStringNotContainsString('downloaded successfully', $output);
    }

    public function testUnremovableBinaryIsReportedInsteadOfDownloaded(): void
    {
        if (extension_loaded('scanmeqr')) {
            $this->markTestSkipped('scanmeqr extension loaded; the plugin skips binary installation entirely');
        }

        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            $this->markTestSkipped('root ignores directory permissions, so unlink() cannot be made to fail');
        }

        $binaryName = $this->extensionBinaryName();
        $binaryDir = $this->installPath . '/ext-binaries';
        mkdir($binaryDir, 0777, true);
        $binaryPath = $binaryDir . '/' . $binaryName;
        file_put_contents($binaryPath, 'unverified-binary-content');
        // Read-only directory: unlink() of the entry fails, which must not be
        // swallowed — the loaders would still find the file there.
        chmod($binaryDir, 0500);

        try {
            $extDownloader = new FailingStubBinaryDownloader($binaryDir);
            $plugin = new StubDownloaderPlugin($this->downloadFactory($extDownloader));

            $output = implode("\n", $this->runPackageInstall(['name' => 'test/project'], $plugin));

            $this->assertStringContainsString('Could not remove the unverifiable binary', $output);
            $this->assertStringNotContainsString('Re-downloading the verified binary', $output);
            $this->assertStringNotContainsString('Downloading extension binary', $output);
            $this->assertSame(0, $extDownloader->downloadCalls, 'a binary that is still there must not be replaced silently');
            $this->assertSame('unverified-binary-content', file_get_contents($binaryPath));
        } finally {
            chmod($binaryDir, 0700);
            unlink($binaryPath);
        }
    }

    public function testUnremovableFfiLibraryIsReportedInsteadOfDownloaded(): void
    {
        if (extension_loaded('scanmeqr') || !extension_loaded('ffi')) {
            $this->markTestSkipped('requires the FFI extension (FAQ-003) and no preloaded scanmeqr extension');
        }

        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            $this->markTestSkipped('root ignores directory permissions, so unlink() cannot be made to fail');
        }

        $os = PlatformDetector::getOperatingSystem();
        $arch = PlatformDetector::getArchitecture();
        $variant = $os === 'linux' ? PlatformDetector::getLinuxVariant() : null;
        $binaryName = PlatformDetector::getBinaryName($os, $variant, $arch);
        $binaryDir = $this->installPath . '/ffi-binaries';
        mkdir($binaryDir, 0777, true);
        $binaryPath = $binaryDir . '/' . $binaryName;
        file_put_contents($binaryPath, 'unverified-ffi-binary-content');
        chmod($binaryDir, 0500);

        try {
            $extDownloader = new FailingStubBinaryDownloader($this->installPath . '/ext-binaries');
            $ffiDownloader = new FailingStubBinaryDownloader($binaryDir);
            $plugin = new StubDownloaderPlugin($this->downloadFactory($extDownloader, $ffiDownloader));

            $output = implode("\n", $this->runPackageInstall(['name' => 'test/project'], $plugin));

            // Same guarantee as the extension branch: no download into a path
            // that could not be cleared, and the file is still there.
            $this->assertStringContainsString('Could not remove the unverifiable binary', $output);
            $this->assertStringNotContainsString('Re-downloading the verified library', $output);
            $this->assertStringNotContainsString('Downloading FFI library', $output);
            $this->assertSame(0, $ffiDownloader->downloadCalls);
            $this->assertSame('unverified-ffi-binary-content', file_get_contents($binaryPath));
        } finally {
            chmod($binaryDir, 0700);
            unlink($binaryPath);
        }
    }

    public function testPackageInstallReplacesBinaryWhenExistingChecksumMismatches(): void
    {
        if (extension_loaded('scanmeqr')) {
            $this->markTestSkipped('scanmeqr extension loaded; the plugin skips binary installation entirely');
        }

        $binaryName = $this->extensionBinaryName();
        $binaryDir = $this->installPath . '/ext-binaries';
        mkdir($binaryDir, 0777, true);
        $binaryPath = $binaryDir . '/' . $binaryName;
        file_put_contents($binaryPath, 'tampered-binary-content');

        // The re-download stub never writes: if the target file is absent after
        // the install, the unlink in the mismatch branch actually happened
        // (an overwrite-success stub would mask a missing unlink).
        $extDownloader = new FailingStubBinaryDownloader($binaryDir);
        $plugin = new StubDownloaderPlugin($this->downloadFactory($extDownloader));

        $output = $this->runPackageInstall([
            'name' => 'test/project',
            'extra' => [
                'scanmephp' => [
                    'checksums' => [
                        '0.4.6' => [$binaryName => hash('sha256', 'verified-binary-content')],
                    ],
                ],
            ],
        ], $plugin);

        $output = implode("\n", $output);
        $this->assertStringContainsString('failed SHA-256 verification.', $output);
        $this->assertStringContainsString('Re-downloading the verified', $output);
        $this->assertStringNotContainsString('already exists', $output);
        $this->assertFileDoesNotExist($binaryPath, 'the mismatched binary must be unlinked before the re-download');
        $this->assertStringContainsString('Extension download failed', $output);
        $this->assertSame(1, $extDownloader->downloadCalls, 'the verified download path must be invoked exactly once for the extension');
    }

    public function testPackageInstallReplacesFfiBinaryWhenExistingChecksumMismatches(): void
    {
        if (extension_loaded('scanmeqr') || !extension_loaded('ffi')) {
            $this->markTestSkipped('requires the FFI extension (FAQ-003) and no preloaded scanmeqr extension');
        }

        $os = PlatformDetector::getOperatingSystem();
        $arch = PlatformDetector::getArchitecture();
        $variant = $os === 'linux' ? PlatformDetector::getLinuxVariant() : null;
        $binaryName = PlatformDetector::getBinaryName($os, $variant, $arch);
        $binaryDir = $this->installPath . '/ffi-binaries';
        mkdir($binaryDir, 0777, true);
        $binaryPath = $binaryDir . '/' . $binaryName;
        file_put_contents($binaryPath, 'tampered-ffi-binary-content');

        $extDownloader = new FailingStubBinaryDownloader($this->installPath . '/ext-binaries');
        $ffiDownloader = new FailingStubBinaryDownloader($binaryDir);
        $plugin = new StubDownloaderPlugin($this->downloadFactory($extDownloader, $ffiDownloader));

        $output = $this->runPackageInstall([
            'name' => 'test/project',
            'extra' => [
                'scanmephp' => [
                    'checksums' => [
                        '0.4.6' => [
                            $binaryName => hash('sha256', 'verified-ffi-binary-content'),
                        ],
                    ],
                ],
            ],
        ], $plugin);

        $output = implode("\n", $output);
        $this->assertStringContainsString('failed SHA-256 verification.', $output);
        $this->assertStringContainsString('Re-downloading the verified', $output);
        $this->assertFileDoesNotExist($binaryPath, 'the mismatched FFI library must be unlinked before the re-download');
        $this->assertStringContainsString('FFI library download failed', $output);
        $this->assertSame(1, $ffiDownloader->downloadCalls, 'the FFI verified download path must be invoked exactly once');
    }

    public function testDownloadUrlUsesLibraryVersionNotRootPackageVersion(): void
    {
        if (extension_loaded('scanmeqr')) {
            $this->markTestSkipped('scanmeqr extension loaded; the plugin skips binary installation entirely');
        }

        $plugin = new UrlRecordingPlugin();

        $this->runPackageInstall($this->pinnedComposerJson(), $plugin);

        $this->assertNotSame([], $plugin->urls, 'the plugin must create at least one downloader');
        foreach ($plugin->urls as $url) {
            $this->assertSame('https://github.com/crazy-goat/scanmephp/releases/download/v0.4.6/binary', $url);
        }
    }

    public function testPackageInstallWithDirectoryAtFfiTargetPathFailsCleanly(): void
    {
        if (extension_loaded('scanmeqr') || !extension_loaded('ffi')) {
            $this->markTestSkipped('requires the FFI extension (FAQ-003) and no preloaded scanmeqr extension');
        }

        $os = PlatformDetector::getOperatingSystem();
        $arch = PlatformDetector::getArchitecture();
        $variant = $os === 'linux' ? PlatformDetector::getLinuxVariant() : null;
        $binaryName = PlatformDetector::getBinaryName($os, $variant, $arch);
        $binaryDir = $this->installPath . '/ffi-binaries';
        mkdir($binaryDir, 0777, true);
        // Mirror of the ext directory test: the FFI branch's is_file() guard
        // must not be mistaken for the ext one being enough (F-11).
        mkdir($binaryDir . '/' . $binaryName, 0777, true);

        $extDownloader = new FailingStubBinaryDownloader($this->installPath . '/ext-binaries');
        $ffiDownloader = new FailingStubBinaryDownloader($binaryDir);
        $plugin = new StubDownloaderPlugin($this->downloadFactory($extDownloader, $ffiDownloader));

        $output = $this->runPackageInstall([
            'name' => 'test/project',
            'extra' => [
                'scanmephp' => [
                    'checksums' => [
                        '0.4.6' => [
                            $binaryName => hash('sha256', 'verified-ffi-binary-content'),
                        ],
                    ],
                ],
            ],
        ], $plugin);

        $output = implode("\n", $output);
        $this->assertStringNotContainsString('failed SHA-256 verification', $output);
        $this->assertStringContainsString('FFI library download failed', $output);
        $this->assertSame(1, $ffiDownloader->downloadCalls);
        $this->assertDirectoryExists($binaryDir . '/' . $binaryName, 'the directory must be left untouched');
    }

    public function testPackageInstallWithDirectoryAtTargetPathFailsCleanly(): void
    {
        if (extension_loaded('scanmeqr')) {
            $this->markTestSkipped('scanmeqr extension loaded; the plugin skips binary installation entirely');
        }

        $binaryName = $this->extensionBinaryName();
        $binaryDir = $this->installPath . '/ext-binaries';
        mkdir($binaryDir, 0777, true);
        // A directory at the target path must not be mistaken for an existing
        // binary (is_file() guard): no unlink attempt, no verification warning.
        mkdir($binaryDir . '/' . $binaryName, 0777, true);

        $extDownloader = new FailingStubBinaryDownloader($binaryDir);
        $plugin = new StubDownloaderPlugin($this->downloadFactory($extDownloader));

        $output = $this->runPackageInstall([
            'name' => 'test/project',
            'extra' => [
                'scanmephp' => [
                    'checksums' => [
                        '0.4.6' => [$binaryName => hash('sha256', 'verified-binary-content')],
                    ],
                ],
            ],
        ], $plugin);

        $output = implode("\n", $output);
        $this->assertStringNotContainsString('failed SHA-256 verification', $output);
        $this->assertStringContainsString('download failed', $output);
        $this->assertSame(1, $extDownloader->downloadCalls);
        $this->assertDirectoryExists($binaryDir . '/' . $binaryName, 'the directory must be left untouched');
    }

    /**
     * @param array<string, mixed> $composerJson the root package as Composer loaded it; no file is written
     *
     * @return list<string>
     */
    private function runPackageInstall(array $composerJson, ?Plugin $plugin = null, string $vendorDir = 'vendor', string $version = 'v0.4.6'): array
    {
        $output = [];
        $io = $this->createStub(IOInterface::class);
        $io->method('write')->willReturnCallback(function (string $message) use (&$output): void {
            $output[] = $message;
        });

        $config = $this->createStub(Config::class);
        $config->method('get')->willReturn($this->tempDir . '/' . $vendorDir);

        $installManager = $this->createStub(InstallationManager::class);
        $installManager->method('getInstallPath')->willReturn($this->installPath);

        $composer = $this->createStub(Composer::class);
        $composer->method('getConfig')->willReturn($config);
        $composer->method('getInstallationManager')->willReturn($installManager);

        // The consuming application has its own, unrelated version (#69).
        $rootPackage = $this->createStub(RootPackageInterface::class);
        $rootPackage->method('getName')->willReturn('test/project');
        $rootPackage->method('getPrettyVersion')->willReturn('v9.9.9');
        $rootPackage->method('getVersion')->willReturn('9.9.9.0');
        $rootPackage->method('getExtra')->willReturn($composerJson['extra'] ?? []);
        $composer->method('getPackage')->willReturn($rootPackage);

        $package = $this->createStub(PackageInterface::class);
        $package->method('getName')->willReturn('crazy-goat/scanmephp');
        $package->method('getPrettyVersion')->willReturn($version);

        $operation = new InstallOperation($package);
        $event = $this->createPackageEvent($composer, $io, $operation);

        $plugin ??= new EveryPlatformPlugin();
        $plugin->activate($composer, $io);
        $plugin->onPackageInstall($event);

        return $output;
    }

    /**
     * @return array<string, mixed>
     */
    private function pinnedComposerJson(): array
    {
        return [
            'name' => 'test/project',
            'extra' => ['scanmephp' => ['checksums' => [
                '0.4.6' => [$this->extensionBinaryName() => hash('sha256', 'pinned')],
            ]]],
        ];
    }

    private function extensionBinaryName(): string
    {
        $os = PlatformDetector::getOperatingSystem();
        $arch = PlatformDetector::getArchitecture();
        $variant = $os === 'linux' ? PlatformDetector::getLinuxVariant() : null;

        return PlatformDetector::getExtensionBinaryName($os, $variant, $arch, PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION);
    }

    /**
     * Factory for StubDownloaderPlugin: the extension path (the one under
     * test) always receives the same recording stub; the FFI path gets its
     * own failing stub rooted at its own directory, so ffi-present and
     * ffi-absent environments behave identically for the assertions.
     */
    private function downloadFactory(
        BinaryDownloader $extDownloader,
        ?FailingStubBinaryDownloader $ffiDownloader = null
    ): \Closure {
        return function (string $binaryPath, string $version, ChecksumManager $checksumManager) use ($extDownloader, $ffiDownloader): BinaryDownloader {
            if (str_contains($binaryPath, 'ext-binaries')) {
                return $extDownloader;
            }

            return $ffiDownloader ?? new FailingStubBinaryDownloader($binaryPath);
        };
    }

    private function createPackageEvent(Composer $composer, IOInterface $io, InstallOperation $operation): PackageEvent
    {
        $localRepo = $this->createStub(RepositoryInterface::class);

        return new PackageEvent(
            PackageEvents::POST_PACKAGE_INSTALL,
            $composer,
            $io,
            false,
            $localRepo,
            [$operation],
            $operation
        );
    }

    private function recursiveDelete(string $dir): void
    {
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \RecursiveDirectoryIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($iterator as $file) {
            if ($file->isDir()) {
                rmdir($file->getPathname());
            } else {
                unlink($file->getPathname());
            }
        }

        rmdir($dir);
    }
}

/**
 * Offline stand-in for a productive BinaryDownloader: never writes anything,
 * records invocations, and reports the download as failed. Used to prove the
 * unlink + fall-through orchestration of issue #185 without network access.
 */
final class FailingStubBinaryDownloader extends BinaryDownloader
{
    public int $downloadCalls = 0;

    public function __construct(string $downloadPath, private readonly ?\Exception $failure = null)
    {
        parent::__construct('crazy-goat/scanmephp', '0.4.6', $downloadPath);
    }

    public function download(string $binaryName, ?string $expectedChecksum = null): string
    {
        $this->downloadCalls++;
        throw $this->failure ?? new \RuntimeException('stub: simulated download failure');
    }
}

/**
 * Offline stand-in for a download that succeeds; it writes no file.
 */
final class SucceedingStubBinaryDownloader extends BinaryDownloader
{
    public function __construct(private readonly string $directory)
    {
        parent::__construct('crazy-goat/scanmephp', '0.4.6', $directory);
    }

    public function download(string $binaryName, ?string $expectedChecksum = null): string
    {
        return $this->directory . '/' . $binaryName;
    }
}

/**
 * The download logic is the same on every platform. No release has a file for macOS, so on a Mac
 * these plugins treat such a name as its Linux counterpart, and the tests of that logic run there too.
 */
class EveryPlatformPlugin extends Plugin
{
    protected function isPublished(string $binaryName): bool
    {
        // And as with a release file for the running PHP, which can be newer than the releases
        return parent::isPublished((string) preg_replace(
            ['/-macos-(\w+)\.dylib$/', '/-macos-/', '/-php' . PHP_MAJOR_VERSION . '\.' . PHP_MINOR_VERSION . '\.so$/'],
            ['-linux-glibc-$1.so', '-linux-glibc-', '-php8.4.so'],
            $binaryName
        ));
    }

    protected function missingFromRelease(string $version, string $binaryName): ?string
    {
        // The tests install 0.4.6, on any PHP and processor
        return null;
    }

    protected function isMacos(): bool
    {
        return false;
    }
}

/**
 * Plugin that swaps the real downloader for stubs via a factory, so both the
 * extension and the FFI install paths receive a stub rooted at their own
 * directory (createDownloader() is called per path).
 */
final class StubDownloaderPlugin extends EveryPlatformPlugin
{
    /**
     * @param \Closure(string, string, ChecksumManager): BinaryDownloader $factory
     */
    public function __construct(private readonly \Closure $factory)
    {
    }

    protected function createDownloader(string $binaryPath, string $version, ChecksumManager $checksumManager): BinaryDownloader
    {
        return ($this->factory)($binaryPath, $version, $checksumManager);
    }
}

/**
 * Plugin that reports a PHP version for which no release has an extension.
 */
final class OldPhpPlugin extends EveryPlatformPlugin
{
    public function __construct(private readonly BinaryDownloader $downloader)
    {
    }

    protected function getPhpVersion(): string
    {
        return '8.3';
    }

    protected function createDownloader(string $binaryPath, string $version, ChecksumManager $checksumManager): BinaryDownloader
    {
        return $this->downloader;
    }
}

/**
 * Plugin that keeps the production createDownloader() and records the URL its
 * downloader would use, then hands back an offline stub.
 */
final class UrlRecordingPlugin extends EveryPlatformPlugin
{
    /** @var list<string> */
    public array $urls = [];

    protected function createDownloader(string $binaryPath, string $version, ChecksumManager $checksumManager): \CrazyGoat\ScanMePHP\Tests\Composer\FailingStubBinaryDownloader
    {
        $this->urls[] = parent::createDownloader($binaryPath, $version, $checksumManager)->getDownloadUrl('binary');

        return new FailingStubBinaryDownloader($binaryPath);
    }
}

/**
 * Plugin that reports a chosen PHP build type and downloads nothing.
 */
final class BuildTypePlugin extends EveryPlatformPlugin
{
    public function __construct(private readonly bool $zts, private readonly bool $debug)
    {
    }

    protected function isZts(): bool
    {
        return $this->zts;
    }

    protected function isDebugBuild(): bool
    {
        return $this->debug;
    }

    protected function createDownloader(string $binaryPath, string $version, ChecksumManager $checksumManager): BinaryDownloader
    {
        return new class ($binaryPath, parent::createDownloader($binaryPath, $version, $checksumManager)) extends BinaryDownloader {
            public function __construct(string $downloadPath, private readonly BinaryDownloader $real)
            {
                parent::__construct('crazy-goat/scanmephp', '0.4.6', $downloadPath);
            }

            public function getDownloadUrl(string $binaryName): string
            {
                return $this->real->getDownloadUrl($binaryName);
            }

            public function download(string $binaryName, ?string $expectedChecksum = null): string
            {
                throw new \RuntimeException('stub: simulated download failure');
            }
        };
    }
}
