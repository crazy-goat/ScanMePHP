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

    public function testSourceBuildIsInstalledUnderResolverPlatformName(): void
    {
        $builtPath = $this->tempDir . '/libscanme_qr.dylib';
        file_put_contents($builtPath, 'built library contents');
        $binaryPath = InstallScript::getBinaryPath($this->tempDir);

        $targetPath = (new \ReflectionMethod(InstallScript::class, 'installBuiltLibrary'))
            ->invoke(null, $builtPath, $binaryPath);

        $this->assertSame($binaryPath . '/' . PlatformDetector::getCurrentPlatformBinaryName(), $targetPath);
        $this->assertSame('built library contents', file_get_contents($targetPath));
        $this->assertFileDoesNotExist($binaryPath . '/libscanme_qr.dylib');
        if (PHP_OS_FAMILY !== 'Windows') {
            $this->assertSame(0644, fileperms($targetPath) & 0777);
        }
    }

    public function testFailedInstallOfBuiltLibraryKeepsTheExistingFile(): void
    {
        $binaryPath = InstallScript::getBinaryPath($this->tempDir);
        $targetPath = $binaryPath . '/' . PlatformDetector::getCurrentPlatformBinaryName();
        file_put_contents($targetPath, 'valid');

        try {
            (new \ReflectionMethod(InstallScript::class, 'installBuiltLibrary'))
                ->invoke(null, $this->tempDir . '/missing.so', $binaryPath);
            $this->fail('Expected RuntimeException');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Could not install', $e->getMessage());
        }

        $this->assertStringEqualsFile($targetPath, 'valid');
        $this->assertSame([$targetPath], glob($binaryPath . '/*'));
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
