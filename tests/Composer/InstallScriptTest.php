<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Tests\Composer;

use CrazyGoat\ScanMePHP\Composer\InstallScript;
use CrazyGoat\ScanMePHP\PlatformDetector;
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
        // Not a release version: the downloader rejects it before it touches the network
        $output = $this->runInstaller('dev-main');

        $this->assertStringContainsString('Download failed: Invalid version format: dev-main', $output);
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

    public function testExistingBinaryWithoutChecksumIsNotAccepted(): void
    {
        $binaryPath = InstallScript::getBinaryPath($this->tempDir);
        $targetPath = $binaryPath . '/' . PlatformDetector::getCurrentPlatformBinaryName();
        file_put_contents($targetPath, 'unknown');

        $output = $this->runInstaller('0.4.4');

        $this->assertStringNotContainsString('Binary already exists', $output);
        $this->assertFileDoesNotExist($targetPath);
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

    private function runInstaller(string $version): string
    {
        if (!extension_loaded('ffi')) {
            $this->markTestSkipped('ext-ffi is not loaded');
        }

        file_put_contents($this->tempDir . '/composer.json', '{}');
        $this->writeInstalledJson($version);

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
}
