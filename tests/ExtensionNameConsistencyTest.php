<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Tests;

use CrazyGoat\ScanMePHP\EncoderInterface;
use CrazyGoat\ScanMePHP\FfiEncoder;
use CrazyGoat\ScanMePHP\NativeEncoder;
use CrazyGoat\ScanMePHP\QRCode;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The extension name itself is checked by behaviour: see NativeEncoderTest, PluginTest and
 * php-ext/tests/001-load.phpt.
 */
class ExtensionNameConsistencyTest extends TestCase
{
    private const string EXTENSION_NAME = 'scanmeqr';

    /**
     * R1-1 guard: FFI library path resolution must be a single source of truth.
     * Both QRCode::createDefaultEncoder() and NativeEncoder's no-extension
     * fallback must route through FfiEncoder::resolveLibraryPath() rather than
     * duplicating the candidate-path logic, so the two can never silently
     * diverge. Pinned by source-string contract.
     */
    public function testFfiLibraryPathResolutionIsCentralized(): void
    {
        $callSites = [
            'src/QRCode.php',
            'src/NativeEncoder.php',
        ];

        foreach ($callSites as $file) {
            $source = (string) file_get_contents(dirname(__DIR__) . '/' . $file);

            $this->assertStringContainsString(
                'FfiEncoder::resolveLibraryPath()',
                $source,
                sprintf('%s must resolve the FFI library path via FfiEncoder::resolveLibraryPath()', $file)
            );
            $this->assertStringNotContainsString(
                "'/clib/build/libscanme_qr.so'",
                $source,
                sprintf('%s must not duplicate the local-build path literal (use FfiEncoder::resolveLibraryPath())', $file)
            );
        }
    }

    public function testResolveLibraryPathReturnsUsableOrNull(): void
    {
        $path = FfiEncoder::resolveLibraryPath();

        $this->assertTrue(
            $path === null || FfiEncoder::isAvailable($path),
            'FfiEncoder::resolveLibraryPath() must return null or a path that isAvailable() confirms'
        );
    }

    public function testDefaultEncoderIsNotNativeEncoderWhenExtensionIsMissing(): void
    {
        if (extension_loaded(self::EXTENSION_NAME)) {
            $this->markTestSkipped('scanmeqr extension loaded; NativeEncoder is the expected default');
        }

        $method = new ReflectionMethod(QRCode::class, 'createDefaultEncoder');
        $encoder = $method->invoke(new QRCode('https://example.com'));

        $this->assertInstanceOf(EncoderInterface::class, $encoder);
        $this->assertNotInstanceOf(NativeEncoder::class, $encoder);
    }

    public function testEveryExtensionSourceIsCompiledOnItsOwn(): void
    {
        $directory = dirname(__DIR__) . '/php-ext';
        $config = (string) file_get_contents($directory . '/config.m4');
        self::assertSame(1, preg_match('/PHP_NEW_EXTENSION\(\[scanmeqr\], \[([^\]]+)\]/', $config, $match));
        self::assertTrue(isset($match[1]));
        $compiled = preg_split('/\s+/', trim($match[1]));
        self::assertIsArray($compiled);

        foreach (['scanme_qr.c', 'native_encoder.c'] as $source) {
            self::assertContains($source, $compiled);
            self::assertDoesNotMatchRegularExpression(
                '/#include\s+"[^"]+\.c"/',
                (string) file_get_contents($directory . '/' . $source)
            );
        }
    }
}
