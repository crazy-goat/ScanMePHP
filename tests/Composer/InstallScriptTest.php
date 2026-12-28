<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Tests\Composer;

use CrazyGoat\ScanMePHP\Composer\InstallScript;
use CrazyGoat\ScanMePHP\PlatformDetector;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class InstallScriptTest extends TestCase
{
    private string $tempDir;

    protected function setUp(): void
    {
        $this->tempDir = sys_get_temp_dir() . '/scanme_composer_test_' . uniqid();
        mkdir($this->tempDir, 0777, true);
    }

    protected function tearDown(): void
    {
        if (is_dir($this->tempDir)) {
            $this->recursiveDelete($this->tempDir);
        }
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

    public function testGetBinaryPath(): void
    {
        $path = InstallScript::getBinaryPath($this->tempDir);
        $this->assertStringContainsString('ffi-binaries', $path);
    }

    public function testFailedDownloadPrintsBuildStepsInsteadOfBuilding(): void
    {
        if (PHP_OS_FAMILY === 'Windows' || (function_exists('posix_geteuid') && posix_geteuid() === 0)) {
            $this->markTestSkipped('Cannot make a directory unwritable');
        }

        // Fails when the temporary file is created, before it touches the network
        $checksums = [PlatformDetector::getCurrentPlatformBinaryName() => str_repeat('a', 64)];
        $binaryPath = InstallScript::getBinaryPath($this->tempDir);
        chmod($binaryPath, 0555);

        try {
            $output = $this->runInstaller('0.4.4', ['extra' => ['scanmephp' => ['checksums' => ['0.4.4' => $checksums]]]]);
        } finally {
            chmod($binaryPath, 0755);
        }

        $this->assertStringContainsString('Download failed', $output);
        $this->assertStringContainsString('cmake --build', $output);
        $this->assertStringNotContainsString('Attempting to build', $output);
    }

    public function testRefusedDownloadSaysWhy(): void
    {
        $output = $this->runInstaller('0.4.4');

        $this->assertStringContainsString('⛔ No SHA-256 checksum configured', $output);
        $this->assertStringNotContainsString('Download failed', $output);
        // A local build does not solve a missing checksum
        $this->assertStringNotContainsString('cmake', $output);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function nonReleaseVersions(): iterable
    {
        yield 'branch' => ['dev-main'];
        yield 'branch alias' => ['1.x-dev'];
        yield 'pre-release' => ['v0.5.0-beta1'];
    }

    #[DataProvider('nonReleaseVersions')]
    public function testNonReleaseVersionDownloadsNothing(string $version): void
    {
        $output = $this->runInstaller($version);

        $this->assertStringContainsString(
            sprintf('Not a release version: %s. No binary downloaded.', ltrim($version, 'v')),
            $output
        );
        $this->assertStringNotContainsString('Downloading', $output);
        $this->assertStringNotContainsString('cmake', $output);
    }

    public function testUnknownVersionDownloadsNothing(): void
    {
        $output = $this->runInstaller(null);

        $this->assertStringContainsString(
            'Cannot determine package version: package not found in vendor/composer/installed.json. No binary downloaded.',
            $output
        );
        $this->assertStringNotContainsString('Downloading', $output);
    }

    public function testGitTagOfTheProjectIsIgnored(): void
    {
        // The project that installs ScanMePHP has its own tags
        $git = 'git -C ' . escapeshellarg($this->tempDir) . ' -c user.name=t -c user.email=t@example.com'
            . ' -c commit.gpgsign=false -c tag.gpgsign=false -c core.hooksPath=/dev/null ';
        exec($git . 'init -q && ' . $git . 'commit -q --allow-empty -m init && ' . $git . 'tag v2.3.0', $lines, $status);
        $this->assertSame(0, $status);
        $this->writeInstalledJson('0.4.4');

        $previous = (string) getcwd();
        chdir($this->tempDir);

        try {
            $version = InstallScript::getPackageVersion($this->tempDir);
        } finally {
            chdir($previous);
        }

        $this->assertSame('0.4.4', $version);
    }

    public function testUnreadableInstalledJsonIsReportedAsUnknownVersion(): void
    {
        if (PHP_OS_FAMILY === 'Windows' || (function_exists('posix_geteuid') && posix_geteuid() === 0)) {
            $this->markTestSkipped('Cannot make a file unreadable');
        }

        $this->writeInstalledJson('0.4.4');
        chmod($this->tempDir . '/vendor/composer/installed.json', 0000);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Cannot determine package version');

        InstallScript::getPackageVersion($this->tempDir);
    }

    /**
     * @param array<string, mixed> $composerJson
     */
    private function runInstaller(?string $version, array $composerJson = []): string
    {
        if (!extension_loaded('ffi')) {
            $this->markTestSkipped('ext-ffi is not loaded');
        }

        file_put_contents($this->tempDir . '/composer.json', json_encode((object) $composerJson));
        if ($version !== null) {
            $this->writeInstalledJson($version);
        }

        $previous = (string) getcwd();
        chdir($this->tempDir);
        ob_start();

        try {
            InstallScript::run();
        } finally {
            $output = (string) ob_get_clean();
            chdir($previous);
        }

        return $output;
    }

    private function writeInstalledJson(string $version): void
    {
        if (!is_dir($this->tempDir . '/vendor/composer')) {
            mkdir($this->tempDir . '/vendor/composer', 0777, true);
        }

        file_put_contents(
            $this->tempDir . '/vendor/composer/installed.json',
            json_encode(['packages' => [['name' => 'crazy-goat/scanmephp', 'version' => $version]]])
        );
    }

    public function testGetPackageVersionFromComposer(): void
    {
        // Create a mock composer.json
        $composerJson = [
            'name' => 'test/project',
            'require' => [
                'crazy-goat/scanmephp' => '^0.4.0',
            ],
        ];

        file_put_contents(
            $this->tempDir . '/composer.json',
            json_encode($composerJson, JSON_PRETTY_PRINT)
        );

        // Create vendor directory with installed.json
        mkdir($this->tempDir . '/vendor/composer', 0777, true);
        $installedJson = [
            'packages' => [
                [
                    'name' => 'crazy-goat/scanmephp',
                    'version' => 'v0.4.4',
                ],
            ],
        ];

        file_put_contents(
            $this->tempDir . '/vendor/composer/installed.json',
            json_encode($installedJson, JSON_PRETTY_PRINT)
        );

        $version = InstallScript::getPackageVersion($this->tempDir);
        $this->assertEquals('0.4.4', $version);
    }

    /** A deleted working directory makes getcwd() return false. A new process keeps ours as it is. */
    public function testProjectRootFallsBackWhenTheWorkingDirectoryIsGone(): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            $this->markTestSkipped('Windows cannot remove the working directory');
        }

        $code = sprintf(
            'require %s; chdir(%2$s); rmdir(%2$s);'
            . ' echo (new ReflectionMethod(%3$s, "findProjectRoot"))->invoke(null);',
            var_export(\dirname(__DIR__, 2) . '/vendor/autoload.php', true),
            var_export($this->tempDir . '/gone', true),
            var_export(InstallScript::class, true)
        );
        mkdir($this->tempDir . '/gone', 0777, true);
        exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code) . ' 2>&1', $output, $status);

        $this->assertSame(0, $status, implode("\n", $output));
        $this->assertStringEndsWith('/../../..', implode("\n", $output));
    }
}
