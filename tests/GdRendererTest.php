<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Tests;

use CrazyGoat\ScanMePHP\Encoder;
use CrazyGoat\ScanMePHP\ErrorCorrectionLevel;
use CrazyGoat\ScanMePHP\Exception\InvalidConfigurationException;
use CrazyGoat\ScanMePHP\Exception\RenderException;
use CrazyGoat\ScanMePHP\Generator\Qr\QrSymbols;
use CrazyGoat\ScanMePHP\Matrix;
use CrazyGoat\ScanMePHP\Renderer\GdFormat;
use CrazyGoat\ScanMePHP\Renderer\GdRenderer;
use CrazyGoat\ScanMePHP\Renderer\Options\GdOptions;
use CrazyGoat\ScanMePHP\Tests\Support\Decoder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

class GdRendererTest extends TestCase
{
    private const string DATA = 'https://example.com';

    /** @return \Generator<string, array{GdFormat, int}> format and allowed error per channel */
    public static function formatProvider(): \Generator
    {
        yield 'png' => [GdFormat::Png, 0];
        yield 'jpeg' => [GdFormat::Jpeg, 40];
        yield 'webp' => [GdFormat::Webp, 40];
        yield 'gif' => [GdFormat::Gif, 0];
        yield 'avif' => [GdFormat::Avif, 40];
    }

    #[DataProvider('formatProvider')]
    public function testDrawsEveryModuleInTheRequestedColors(GdFormat $format, int $tolerance): void
    {
        $this->requireFormat($format);
        $matrix = $this->matrix();
        $options = new GdOptions(moduleSize: 8, quietZone: 2, foregroundColor: '#102080', backgroundColor: '#F0E0D0');

        $output = (new GdRenderer($format))->render(QrSymbols::fromMatrix($matrix), $options);

        $info = getimagesizefromstring($output);
        self::assertNotFalse($info);
        self::assertSame((new GdRenderer($format))->getContentType(), $info['mime']);
        $this->assertModules($matrix, $output, 8, 2, [0x10, 0x20, 0x80], [0xF0, 0xE0, 0xD0], $tolerance);
    }

    /** @return \Generator<string, array{GdFormat}> */
    public static function scanProvider(): \Generator
    {
        foreach (self::formatProvider() as $name => [$format]) {
            yield $name => [$format];
        }
    }

    #[DataProvider('scanProvider')]
    public function testOutputScansBack(GdFormat $format): void
    {
        $this->requireFormat($format);
        if (!Decoder::isAvailable()) {
            if (getenv('SCANME_REQUIRE_DECODER') === '1') {
                self::fail(Decoder::unavailableReason());
            }
            self::markTestSkipped(Decoder::unavailableReason());
        }

        $symbols = Decoder::decode($this->render($format, $this->matrix(), moduleSize: 6));

        self::assertCount(1, $symbols);
        self::assertSame(array_values(unpack('C*', self::DATA) ?: []), $symbols[0]['bytes']);
    }

    public function testInvertSwapsTheColors(): void
    {
        $this->requireFormat(GdFormat::Png);
        $matrix = $this->matrix();

        $output = $this->render(GdFormat::Png, $matrix, moduleSize: 3, invert: true);

        $this->assertModules($matrix, $output, 3, 4, [255, 255, 255], [0, 0, 0], 0);
    }

    public function testLabelIsDrawnBelowTheSymbolAndWidensTheImageIfNeeded(): void
    {
        $this->requireFormat(GdFormat::Png);
        $label = str_repeat('W', 40);

        $output = $this->render(GdFormat::Png, $this->matrix(), moduleSize: 1, label: $label);

        $image = imagecreatefromstring($output);
        self::assertNotFalse($image);
        $symbol = $this->matrix()->getSize() + 8;
        self::assertSame(40 * imagefontwidth(5) + 4, imagesx($image));
        self::assertSame($symbol + imagefontheight(5) + 4, imagesy($image));
        $dark = 0;
        for ($y = $symbol; $y < imagesy($image); $y++) {
            for ($x = 0; $x < imagesx($image); $x++) {
                $dark += imagecolorsforindex($image, (int) imagecolorat($image, $x, $y))['red'] === 0 ? 1 : 0;
            }
        }
        self::assertGreaterThan(0, $dark);
    }

    public function testNonAsciiLabelIsRefused(): void
    {
        $this->requireFormat(GdFormat::Png);

        $this->expectException(RenderException::class);
        $this->expectExceptionMessage('SvgRenderer');
        $this->render(GdFormat::Png, $this->matrix(), label: 'zażółć');
    }

    public function testInvalidColorIsRefused(): void
    {
        $this->requireFormat(GdFormat::Png);

        $this->expectException(RenderException::class);
        $this->render(GdFormat::Png, $this->matrix(), foregroundColor: 'red');
    }

    public function testModuleSizeBelowOneIsRefused(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        new GdOptions(moduleSize: 0);
    }

    public function testQualityOutOfRangeIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new GdOptions(quality: 101);
    }

    public function testTooLargeImageIsRefused(): void
    {
        $this->requireFormat(GdFormat::Png);

        $this->expectException(InvalidConfigurationException::class);
        $this->render(GdFormat::Png, $this->matrix(), moduleSize: 1000);
    }

    public function testWebpWiderThanItsFormatLimitIsRefused(): void
    {
        $this->requireFormat(GdFormat::Webp);

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('16383');
        $this->render(GdFormat::Webp, new Matrix(1), moduleSize: 16384, quietZone: 0);
    }

    #[RunInSeparateProcess]
    public function testPrintedWarningIsNotReturnedAsImageData(): void
    {
        $this->requireFormat(GdFormat::Png);
        // Shadows the GD function for GdRenderer, only in this process.
        eval('namespace CrazyGoat\ScanMePHP\Renderer; function imagepng(): bool { echo "Warning"; return true; }');

        $this->expectOutputString('Warning');
        $this->expectException(RenderException::class);
        $this->expectExceptionMessage('could not write');
        $this->render(GdFormat::Png, $this->matrix());
    }

    #[RunInSeparateProcess]
    public function testMissingFormatSupportIsReported(): void
    {
        $this->requireFormat(GdFormat::Png);
        // Shadows the GD function for GdRenderer, only in this process.
        eval('namespace CrazyGoat\ScanMePHP\Renderer; function imagetypes(): int { return 0; }');

        $this->expectException(RenderException::class);
        $this->expectExceptionMessage('no Png support');
        $this->render(GdFormat::Png, $this->matrix());
    }

    public function testMissingExtensionIsReported(): void
    {
        $code = sprintf(
            'require %s; if (extension_loaded("gd")) { echo "builtin"; exit; }'
            . ' try { (new CrazyGoat\\ScanMePHP\\Renderer\\GdRenderer())->render('
            . 'new CrazyGoat\\ScanMePHP\\Symbol(1, 1, "1")); }'
            . ' catch (CrazyGoat\\ScanMePHP\\Exception\\RenderException $e) { echo $e->getMessage(); }',
            var_export(\dirname(__DIR__) . '/vendor/autoload.php', true)
        );
        // -n skips php.ini, so a shared ext-gd is not loaded.
        exec(escapeshellarg(PHP_BINARY) . ' -n -r ' . escapeshellarg($code), $lines, $status);

        if ($lines === ['builtin']) {
            self::markTestSkipped('ext-gd is compiled into this PHP');
        }
        self::assertSame(0, $status);
        self::assertStringContainsString('requires ext-gd', implode("\n", $lines));
    }

    private function requireFormat(GdFormat $format): void
    {
        $name = $format === GdFormat::Jpeg ? 'jpeg' : strtolower($format->name);
        if (!\function_exists('image' . $name)) {
            self::markTestSkipped("ext-gd with {$name} support is not available");
        }
    }

    private function render(GdFormat $format, Matrix $matrix, mixed ...$options): string
    {
        return (new GdRenderer($format))->render(QrSymbols::fromMatrix($matrix), new GdOptions(...$options));
    }

    private function matrix(): Matrix
    {
        return (new Encoder())->encode(self::DATA, ErrorCorrectionLevel::Medium);
    }

    /**
     * @param array{int, int, int} $dark
     * @param array{int, int, int} $light
     */
    private function assertModules(
        Matrix $matrix,
        string $output,
        int $moduleSize,
        int $margin,
        array $dark,
        array $light,
        int $tolerance
    ): void {
        $image = imagecreatefromstring($output);
        self::assertNotFalse($image);
        $total = $matrix->getSize() + 2 * $margin;
        self::assertSame($total * $moduleSize, imagesx($image));
        self::assertSame($total * $moduleSize, imagesy($image));

        for ($y = 0; $y < $total; $y++) {
            for ($x = 0; $x < $total; $x++) {
                $color = imagecolorsforindex($image, (int) imagecolorat(
                    $image,
                    $x * $moduleSize + intdiv($moduleSize, 2),
                    $y * $moduleSize + intdiv($moduleSize, 2)
                ));
                $expected = $matrix->get($x - $margin, $y - $margin) ? $dark : $light;
                foreach (['red', 'green', 'blue'] as $i => $channel) {
                    self::assertEqualsWithDelta($expected[$i], $color[$channel], $tolerance, "module {$x},{$y}");
                }
            }
        }
    }
}
