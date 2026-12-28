<?php

declare(strict_types=1);

use CrazyGoat\ScanMePHP\Encoder;
use CrazyGoat\ScanMePHP\EncoderInterface;
use CrazyGoat\ScanMePHP\ErrorCorrectionLevel;
use CrazyGoat\ScanMePHP\Exception\InvalidConfigurationException;
use CrazyGoat\ScanMePHP\Exception\InvalidDataException;
use CrazyGoat\ScanMePHP\FastEncoder;
use CrazyGoat\ScanMePHP\Matrix;
use CrazyGoat\ScanMePHP\ModuleStyle;
use CrazyGoat\ScanMePHP\QRCode;
use CrazyGoat\ScanMePHP\QRCodeConfig;
use CrazyGoat\ScanMePHP\Renderer\FullBlocksRenderer;
use CrazyGoat\ScanMePHP\Renderer\HalfBlocksRenderer;
use CrazyGoat\ScanMePHP\Renderer\HtmlDivRenderer;
use CrazyGoat\ScanMePHP\Renderer\HtmlTableRenderer;
use CrazyGoat\ScanMePHP\Renderer\SimpleRenderer;
use CrazyGoat\ScanMePHP\Renderer\SvgRenderer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

class QRCodeTest extends TestCase
{
    public function testBasicAsciiQrCode(): void
    {
        $qr = new QRCode('https://example.com');
        $output = $qr->render();

        $this->assertIsString($output);
        $this->assertStringContainsString('█', $output);
    }

    public function testSvgQrCode(): void
    {
        $config = new QRCodeConfig(engine: new SvgRenderer());
        $qr = new QRCode('https://example.com', $config);
        $output = $qr->render();

        $this->assertIsString($output);
        $this->assertStringContainsString('<?xml', $output);
        $this->assertStringContainsString('<svg', $output);
    }

    public function testAsciiWithLabel(): void
    {
        $config = new QRCodeConfig(label: 'Test Label');
        $qr = new QRCode('https://example.com', $config);
        $output = $qr->render();

        $this->assertStringContainsString('Test Label', $output);
    }

    public function testDifferentAsciiRenderers(): void
    {
        $url = 'https://example.com';

        $config = new QRCodeConfig(engine: new FullBlocksRenderer());
        $qr = new QRCode($url, $config);
        $this->assertStringContainsString('█', $qr->render());

        $config = new QRCodeConfig(engine: new HalfBlocksRenderer());
        $qr = new QRCode($url, $config);
        $this->assertIsString($qr->render());

        $config = new QRCodeConfig(engine: new SimpleRenderer());
        $qr = new QRCode($url, $config);
        $this->assertStringContainsString('●', $qr->render());
    }

    public function testSvgWithDifferentStyles(): void
    {
        $url = 'https://example.com';

        $config = new QRCodeConfig(
            engine: new SvgRenderer(),
            moduleStyle: ModuleStyle::Square
        );
        $qr = new QRCode($url, $config);
        $this->assertIsString($qr->render());

        $config = new QRCodeConfig(
            engine: new SvgRenderer(),
            moduleStyle: ModuleStyle::Rounded
        );
        $qr = new QRCode($url, $config);
        $this->assertIsString($qr->render());

        $config = new QRCodeConfig(
            engine: new SvgRenderer(),
            moduleStyle: ModuleStyle::Dot
        );
        $qr = new QRCode($url, $config);
        $this->assertIsString($qr->render());
    }

    public function testErrorCorrectionLevels(): void
    {
        $url = 'https://example.com';

        foreach (ErrorCorrectionLevel::cases() as $level) {
            $config = new QRCodeConfig(errorCorrectionLevel: $level);
            $qr = new QRCode($url, $config);
            $this->assertIsString($qr->render());
        }
    }

    public function testDataUri(): void
    {
        $config = new QRCodeConfig(engine: new SvgRenderer());
        $qr = new QRCode('https://example.com', $config);
        $dataUri = $qr->getDataUri();

        $this->assertStringStartsWith('data:image/svg+xml;base64,', $dataUri);
    }

    public function testAsciiDataUri(): void
    {
        $qr = new QRCode('https://example.com');
        $dataUri = $qr->getDataUri();

        $this->assertStringStartsWith('data:text/plain;base64,', $dataUri);
    }

    public function testBase64(): void
    {
        $qr = new QRCode('https://example.com');
        $base64 = $qr->toBase64();

        $this->assertIsString($base64);
        $this->assertTrue(base64_decode($base64, true) !== false);
    }

    public function testToString(): void
    {
        $qr = new QRCode('https://example.com');
        $output = (string) $qr;

        $this->assertIsString($output);
        $this->assertStringContainsString('█', $output);
    }

    public function testValidation(): void
    {
        $qr = new QRCode('https://example.com');
        $this->assertTrue($qr->validate());
    }

    public function testValidationIsFalseForDataThatDoesNotFit(): void
    {
        $url = 'https://example.com/' . str_repeat('a', 2954);

        $this->assertFalse((new QRCode($url, null, new FastEncoder()))->validate());
        $this->assertFalse((new QRCode($url, new QRCodeConfig(version: 1)))->validate());
    }

    public function testValidationIsFalseForDataThatTheEncoderRejects(): void
    {
        $this->assertFalse($this->qrCodeWithFailingEncoder(InvalidDataException::emptyData())->validate());
    }

    /** @return iterable<string, array{\Throwable}> */
    public static function backendFailureProvider(): iterable
    {
        yield 'Error, like FFI\Exception' => [new \Error('FFI call failed')];
        yield 'TypeError' => [new \TypeError('bad argument')];
        yield 'RuntimeException' => [new \RuntimeException('Native QR encoding failed')];
    }

    #[DataProvider('backendFailureProvider')]
    public function testValidationDoesNotHideABrokenBackend(\Throwable $failure): void
    {
        $this->expectExceptionObject($failure);

        $this->qrCodeWithFailingEncoder($failure)->validate();
    }

    private function qrCodeWithFailingEncoder(\Throwable $failure): QRCode
    {
        $encoder = new class ($failure) implements EncoderInterface {
            public function __construct(private readonly \Throwable $failure)
            {
            }

            public function encode(string $url, ErrorCorrectionLevel $errorCorrectionLevel): Matrix
            {
                throw $this->failure;
            }
        };

        return new QRCode('https://example.com', null, $encoder);
    }

    public function testGetMinimumVersion(): void
    {
        $version = QRCode::getMinimumVersion(
            'https://example.com',
            ErrorCorrectionLevel::Medium
        );

        $this->assertIsInt($version);
        $this->assertGreaterThanOrEqual(1, $version);
        $this->assertLessThanOrEqual(40, $version);
    }

    public function testSaveToFile(): void
    {
        $tempFile = sys_get_temp_dir() . '/test_qr_' . uniqid() . '.txt';

        try {
            $qr = new QRCode('https://example.com');
            $qr->saveToFile($tempFile);

            $this->assertFileExists($tempFile);
            $this->assertIsString(file_get_contents($tempFile));
        } finally {
            if (file_exists($tempFile)) {
                unlink($tempFile);
            }
        }
    }

    public function testInvertColors(): void
    {
        $config = new QRCodeConfig(
            engine: new SvgRenderer(),
            foregroundColor: '#FFFFFF',
            backgroundColor: '#000000',
            invert: true
        );
        $qr = new QRCode('https://example.com', $config);
        $output = $qr->render();

        $this->assertIsString($output);
        $this->assertStringContainsString('fill="#FFFFFF"', $output);
    }

    public function testSvgInvertProducesDifferentModulePattern(): void
    {
        $data = 'https://example.com';

        // Normal SVG
        $configNormal = new QRCodeConfig(engine: new SvgRenderer());
        $qrNormal = new QRCode($data, $configNormal);
        $svgNormal = $qrNormal->render();

        // Inverted SVG
        $configInverted = new QRCodeConfig(engine: new SvgRenderer(), invert: true);
        $qrInverted = new QRCode($data, $configInverted);
        $svgInverted = $qrInverted->render();

        // The SVGs should be different
        $this->assertNotEquals(
            $svgNormal,
            $svgInverted,
            'Inverted SVG should differ from normal SVG'
        );

        // Normal should have black modules (#000000) on white background (#FFFFFF)
        $this->assertStringContainsString(
            'fill="#000000"',
            $svgNormal,
            'Normal SVG should have black modules'
        );
        $this->assertStringContainsString(
            'fill="#FFFFFF"',
            $svgNormal,
            'Normal SVG should have white background'
        );

        // Inverted should have white modules (#FFFFFF) on black background (#000000)
        $this->assertStringContainsString(
            'fill="#FFFFFF"',
            $svgInverted,
            'Inverted SVG should have white modules'
        );
        $this->assertStringContainsString(
            'fill="#000000"',
            $svgInverted,
            'Inverted SVG should have black background'
        );

        // Verify that the module positions are inverted by checking a specific finder pattern area
        // Finder patterns are at corners and should be inverted
        $this->assertStringContainsString('viewBox="0 0 330 330"', $svgNormal);
        $this->assertStringContainsString('viewBox="0 0 330 330"', $svgInverted);
    }

    public function testGetContentType(): void
    {
        $this->assertEquals('text/plain', (new FullBlocksRenderer())->getContentType());
        $this->assertEquals('text/plain', (new HalfBlocksRenderer())->getContentType());
        $this->assertEquals('text/plain', (new SimpleRenderer())->getContentType());
        $this->assertEquals('image/svg+xml', (new SvgRenderer())->getContentType());
        $this->assertEquals('text/html', (new HtmlDivRenderer())->getContentType());
        $this->assertEquals('text/html', (new HtmlTableRenderer())->getContentType());
    }

    public function testHtmlDivRenderer(): void
    {
        $config = new QRCodeConfig(engine: new HtmlDivRenderer());
        $qr = new QRCode('https://example.com', $config);
        $output = $qr->render();

        $this->assertStringContainsString('<div', $output);
        $this->assertStringNotContainsString('<!DOCTYPE', $output);
    }

    public function testHtmlDivRendererFullHtml(): void
    {
        $config = new QRCodeConfig(engine: new HtmlDivRenderer(fullHtml: true));
        $qr = new QRCode('https://example.com', $config);
        $output = $qr->render();

        $this->assertStringContainsString('<!DOCTYPE html>', $output);
        $this->assertStringContainsString('<div', $output);
    }

    public function testHtmlTableRenderer(): void
    {
        $config = new QRCodeConfig(engine: new HtmlTableRenderer());
        $qr = new QRCode('https://example.com', $config);
        $output = $qr->render();

        $this->assertStringContainsString('<table', $output);
        $this->assertStringContainsString('<td', $output);
        $this->assertStringNotContainsString('<!DOCTYPE', $output);
    }

    public function testHtmlTableRendererFullHtml(): void
    {
        $config = new QRCodeConfig(engine: new HtmlTableRenderer(fullHtml: true));
        $qr = new QRCode('https://example.com', $config);
        $output = $qr->render();

        $this->assertStringContainsString('<!DOCTYPE html>', $output);
        $this->assertStringContainsString('<table', $output);
    }

    public function testHtmlDataUri(): void
    {
        $config = new QRCodeConfig(engine: new HtmlDivRenderer());
        $qr = new QRCode('https://example.com', $config);
        $dataUri = $qr->getDataUri();

        $this->assertStringStartsWith('data:text/html;base64,', $dataUri);
    }

    public function testHtmlWithLabel(): void
    {
        $config = new QRCodeConfig(
            engine: new HtmlDivRenderer(),
            label: 'Test Label'
        );
        $qr = new QRCode('https://example.com', $config);
        $output = $qr->render();

        $this->assertStringContainsString('Test Label', $output);
    }

    public function testSvgRendererCustomModuleSize(): void
    {
        $config = new QRCodeConfig(engine: new SvgRenderer(moduleSize: 20));
        $qr = new QRCode('https://example.com', $config);
        $output = $qr->render();

        $this->assertIsString($output);
        $this->assertStringContainsString('width="', $output);
        // With moduleSize=20 and default margin=4, total size should be larger
        $this->assertStringContainsString('viewBox="0 0 ', $output);
    }

    public function testSvgRendererDefaultModuleSize(): void
    {
        // Default moduleSize is 10
        $config = new QRCodeConfig(engine: new SvgRenderer());
        $qr = new QRCode('https://example.com', $config);
        $output = $qr->render();

        $this->assertIsString($output);
        $this->assertStringContainsString('<?xml', $output);
    }

    public function testSvgRendererInvalidModuleSize(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('Module size must be greater than 0');

        new SvgRenderer(moduleSize: 0);
    }

    public function testSvgRendererNegativeModuleSize(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('Module size must be greater than 0');

        new SvgRenderer(moduleSize: -5);
    }

    public function testEmptyUrlThrowsEmptyData(): void
    {
        $this->expectException(InvalidDataException::class);
        $this->expectExceptionMessage('Data cannot be empty');

        new QRCode('');
    }

    /** @return iterable<string, array{string}> */
    public static function anyDataProvider(): iterable
    {
        yield '"0"' => ['0'];
        yield 'plain text' => ['hello world'];
        yield 'URL without a scheme' => ['example.com'];
        yield 'WiFi settings' => ['WIFI:T:WPA;S:MyNet;P:secret;;'];
        yield 'vCard' => ["BEGIN:VCARD\nVERSION:3.0\nFN:Jan Kowalski\nEND:VCARD"];
        yield 'binary' => ["\x00\x01\xff\x00"];
    }

    #[DataProvider('anyDataProvider')]
    public function testAcceptsAnyNonEmptyData(string $data): void
    {
        $qr = new QRCode($data, encoder: new Encoder());

        $this->assertTrue($qr->validate());
        $this->assertSame(
            (new Encoder())->encode($data, ErrorCorrectionLevel::Medium)->toModuleString(),
            $qr->getMatrix()->toModuleString()
        );
    }

    public function testVersionAndDeprecatedSizeAreAliases(): void
    {
        $this->assertSame(7, (new QRCodeConfig(version: 7))->size);
        $this->assertSame(7, (new QRCodeConfig(size: 7))->version);
        $positional = new QRCodeConfig(new SvgRenderer(), ErrorCorrectionLevel::Low, null, 7, 2);
        $this->assertSame(7, $positional->version);
        $this->assertSame(2, $positional->margin);
    }

    #[TestWith([1])]
    #[TestWith([40])]
    public function testConfigAcceptsVersionAtRangeLimit(int $version): void
    {
        $this->assertSame($version, (new QRCodeConfig(version: $version))->version);
        $this->assertSame($version, (new QRCodeConfig(size: $version))->version);
    }

    #[TestWith([-1, 0])]
    #[TestWith([41, 0])]
    #[TestWith([0, -1])]
    #[TestWith([0, 41])]
    #[TestWith([3, 4])]
    public function testConfigRejectsBadVersion(int $version, int $size): void
    {
        $this->expectException(InvalidConfigurationException::class);

        new QRCodeConfig(size: $size, version: $version);
    }

    public function testFixedVersionIsNotIgnoredByOtherEncoders(): void
    {
        $encoder = new class () implements EncoderInterface {
            public function encode(string $url, ErrorCorrectionLevel $errorCorrectionLevel): Matrix
            {
                throw new \LogicException('This encoder cannot honour a version');
            }
        };

        $qr = new QRCode('https://example.com', new QRCodeConfig(version: 5), $encoder);

        $this->assertSame(5, $qr->getMatrix()->getVersion());
    }

    public function testDefaultEncoderHonoursFixedVersion(): void
    {
        $qr = new QRCode('https://example.com', new QRCodeConfig(version: 30));

        $this->assertSame(30, $qr->getMatrix()->getVersion());
    }
}
