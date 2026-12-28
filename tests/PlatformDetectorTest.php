<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Tests;

use CrazyGoat\ScanMePHP\PlatformDetector;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PlatformDetectorTest extends TestCase
{
    public function testDetectsOperatingSystem(): void
    {
        $os = PlatformDetector::getOperatingSystem();
        $this->assertIsString($os);
        $this->assertContains($os, ['linux', 'macos', 'windows']);
    }

    public function testDetectsArchitecture(): void
    {
        $arch = PlatformDetector::getArchitecture();
        $this->assertIsString($arch);
        $this->assertContains($arch, ['x86_64', 'arm64']);
    }

    public function testDetectsLinuxVariant(): void
    {
        if (PHP_OS_FAMILY !== 'Linux') {
            $this->markTestSkipped('Linux only test');
        }

        $variant = PlatformDetector::getLinuxVariant();
        $this->assertIsString($variant);
        $this->assertContains($variant, ['glibc', 'musl']);
    }

    /** @return iterable<string, array{string, string, ?string}> */
    public static function mappings(): iterable
    {
        yield 'Linux' => ['operatingSystemFrom', 'Linux', 'linux'];
        yield 'Darwin' => ['operatingSystemFrom', 'Darwin', 'macos'];
        yield 'Windows' => ['operatingSystemFrom', 'Windows', 'windows'];
        yield 'BSD' => ['operatingSystemFrom', 'BSD', null];
        yield 'x86_64' => ['architectureFrom', 'x86_64', 'x86_64'];
        yield 'amd64' => ['architectureFrom', 'amd64', 'x86_64'];
        yield 'aarch64' => ['architectureFrom', 'aarch64', 'arm64'];
        yield 'arm64' => ['architectureFrom', 'arm64', 'arm64'];
        yield 'i686' => ['architectureFrom', 'i686', null];
    }

    #[DataProvider('mappings')]
    public function testMapsPlatformStrings(string $method, string $input, ?string $expected): void
    {
        if ($expected === null) {
            $this->expectException(\RuntimeException::class);
            $this->expectExceptionMessage($input);
        }

        $this->assertSame($expected, (new \ReflectionMethod(PlatformDetector::class, $method))->invoke(null, $input));
    }

    public function testGeneratesExtensionBinaryName(): void
    {
        $this->assertSame(
            'php-ext-linux-musl-x86_64-php8.4.so',
            PlatformDetector::getExtensionBinaryName('linux', 'musl', 'x86_64', '8.4')
        );
        $this->assertSame(
            'php-ext-macos-arm64-php8.4.so',
            PlatformDetector::getExtensionBinaryName('macos', null, 'arm64', '8.4')
        );
        $this->assertSame(
            'php-ext-windows-x86_64-php8.4.dll',
            PlatformDetector::getExtensionBinaryName('windows', null, 'x86_64', '8.4')
        );
    }

    /** bin/release-assets.sh lists what a release publishes: a rename on one side must fail here. */
    public function testReleaseAssetListMatchesTheNamesThePluginAsksFor(): void
    {
        $script = (string) file_get_contents(__DIR__ . '/../bin/release-assets.sh');
        $this->assertSame(1, preg_match('/^ASSETS=\(\n(.*?)^\)/ms', $script, $list));
        $this->assertTrue(isset($list[1]));
        $assets = preg_split('/\s+/', trim($list[1]));
        $this->assertIsArray($assets);

        $platforms = [['linux', 'glibc', 'x86_64'], ['linux', 'musl', 'x86_64'], ['macos', null, 'arm64'], ['macos', null, 'x86_64']];
        $expected = [];
        foreach ($platforms as [$os, $variant, $arch]) {
            $expected[] = PlatformDetector::getBinaryName($os, $variant, $arch);
            $expected[] = PlatformDetector::getExtensionBinaryName($os, $variant, $arch, '8.4');
        }

        sort($assets);
        sort($expected);
        $this->assertSame($expected, $assets);
    }

    public function testGeneratesBinaryName(): void
    {
        $name = PlatformDetector::getBinaryName('linux', 'glibc', 'x86_64');
        $this->assertEquals('libscanme_qr-linux-glibc-x86_64.so', $name);

        $name = PlatformDetector::getBinaryName('macos', null, 'arm64');
        $this->assertEquals('libscanme_qr-macos-arm64.dylib', $name);

        $name = PlatformDetector::getBinaryName('windows', null, 'x86_64');
        $this->assertEquals('scanme_qr-windows-x86_64.dll', $name);
    }
}
