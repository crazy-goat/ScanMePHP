<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Tests;

use CrazyGoat\ScanMePHP\Encoder;
use CrazyGoat\ScanMePHP\ErrorCorrectionLevel;
use CrazyGoat\ScanMePHP\Exception\InvalidConfigurationException;
use CrazyGoat\ScanMePHP\Exception\RenderException;
use CrazyGoat\ScanMePHP\Matrix;
use CrazyGoat\ScanMePHP\Renderer\ImagickFormat;
use CrazyGoat\ScanMePHP\Renderer\ImagickRenderer;
use CrazyGoat\ScanMePHP\RenderOptions;
use CrazyGoat\ScanMePHP\Tests\Support\Decoder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

class ImagickRendererTest extends TestCase
{
    private const string DATA = 'https://example.com';

    /** @return \Generator<string, array{ImagickFormat, int}> format and allowed error per channel */
    public static function formatProvider(): \Generator
    {
        yield 'png' => [ImagickFormat::Png, 0];
        yield 'jpeg' => [ImagickFormat::Jpeg, 40];
        yield 'webp' => [ImagickFormat::Webp, 40];
        yield 'gif' => [ImagickFormat::Gif, 0];
        yield 'pdf' => [ImagickFormat::Pdf, 2];
        yield 'tiff' => [ImagickFormat::Tiff, 0];
        yield 'avif' => [ImagickFormat::Avif, 40];
    }

    #[DataProvider('formatProvider')]
    public function testDrawsEveryModuleInTheRequestedColors(ImagickFormat $format, int $tolerance): void
    {
        $this->requireFormat($format);
        $matrix = $this->matrix();
        $options = new RenderOptions(margin: 2, foregroundColor: '#102080', backgroundColor: '#F0E0D0');
        $renderer = new ImagickRenderer($format, moduleSize: 8);

        $output = $renderer->render($matrix, $options);

        self::assertSame($format->contentType(), $renderer->getContentType());
        self::assertSame($format->contentType(), (new \finfo(FILEINFO_MIME_TYPE))->buffer($output));
        $this->assertModules($matrix, $this->raster($format, $output), 8, 2, [16, 32, 128], [240, 224, 208], $tolerance);
    }

    /** @return \Generator<string, array{ImagickFormat}> */
    public static function scanProvider(): \Generator
    {
        foreach (self::formatProvider() as $name => [$format]) {
            yield $name => [$format];
        }
    }

    #[DataProvider('scanProvider')]
    public function testOutputScansBack(ImagickFormat $format): void
    {
        $this->requireFormat($format);
        if (!Decoder::isAvailable()) {
            if (getenv('SCANME_REQUIRE_DECODER') === '1') {
                self::fail(Decoder::unavailableReason());
            }
            self::markTestSkipped(Decoder::unavailableReason());
        }

        $output = (new ImagickRenderer($format, moduleSize: 6))->render($this->matrix(), new RenderOptions());
        $symbols = Decoder::decode($this->raster($format, $output));

        self::assertCount(1, $symbols);
        self::assertSame(array_values(unpack('C*', self::DATA) ?: []), $symbols[0]['bytes']);
    }

    /** ImageMagick 6 can hit a limit while it writes and return no or broken data without an error. */
    #[DataProvider('scanProvider')]
    #[RunInSeparateProcess]
    public function testResourceLimitGivesAnExceptionOrAReadableImage(ImagickFormat $format): void
    {
        $this->requireFormat($format);
        if ($format === ImagickFormat::Pdf) {
            self::markTestSkipped('Reading a PDF needs Ghostscript, so the renderer only checks it for data');
        }
        // Room for one 3300 px canvas, but not for the copy some writers make.
        \Imagick::setResourceLimit(\Imagick::RESOURCETYPE_MEMORY, 100 << 20);
        \Imagick::setResourceLimit(\Imagick::RESOURCETYPE_MAP, 0);
        \Imagick::setResourceLimit(\Imagick::RESOURCETYPE_DISK, 0);

        try {
            $output = (new ImagickRenderer($format, moduleSize: 100))->render($this->matrix(), new RenderOptions());
        } catch (RenderException $e) {
            self::assertStringContainsString($format->name, $e->getMessage());

            return;
        }

        $image = new \Imagick();
        $image->pingImageBlob($output);
        self::assertSame(($this->matrix()->getSize() + 8) * 100, $image->getImageWidth());
    }

    public function testInvertSwapsTheColorsAndOnePixelModulesAreDrawn(): void
    {
        $this->requireFormat(ImagickFormat::Png);
        $matrix = $this->matrix();

        $output = (new ImagickRenderer(moduleSize: 1))->render($matrix, new RenderOptions(invert: true));

        $this->assertModules($matrix, $output, 1, 4, [255, 255, 255], [0, 0, 0], 0);
    }

    public function testLabelIsDrawnBelowTheSymbolAndWidensTheImageIfNeeded(): void
    {
        $this->requireFormat(ImagickFormat::Png);
        $symbol = $this->matrix()->getSize() + 8;

        $image = $this->read((new ImagickRenderer(moduleSize: 1))->render(
            $this->matrix(),
            new RenderOptions(label: str_repeat('W', 40))
        ));

        self::assertGreaterThan($symbol, $image->getImageWidth());
        self::assertGreaterThan($symbol, $image->getImageHeight());
        $pixels = $image->exportImagePixels(
            0,
            $symbol,
            $image->getImageWidth(),
            $image->getImageHeight() - $symbol,
            'R',
            \Imagick::PIXEL_CHAR
        );
        self::assertNotEmpty($pixels);
        self::assertLessThan(128, min($pixels));
    }

    /** @return \Generator<string, array{string}> */
    public static function literalLabelProvider(): \Generator
    {
        yield 'file reference' => ['@/etc/passwd'];
        yield 'percent escapes' => [str_repeat('%w', 20)];
    }

    #[DataProvider('literalLabelProvider')]
    public function testLabelIsDrawnAsText(string $label): void
    {
        $this->requireFormat(ImagickFormat::Png);
        $renderer = new ImagickRenderer(moduleSize: 1);
        $reversed = strrev($label);

        $image = $this->read($renderer->render(new Matrix(1), new RenderOptions(margin: 0, label: $label)));
        // The same characters in another order are neither a file reference nor an escape.
        // Kerning can move the width by a few pixels; a file or an expansion moves it much more.
        $plain = $this->read($renderer->render(new Matrix(1), new RenderOptions(margin: 0, label: $reversed)));

        self::assertEqualsWithDelta($plain->getImageWidth(), $image->getImageWidth(), 6);
        self::assertSame($plain->getImageHeight(), $image->getImageHeight());
    }

    public function testMissingFontIsReported(): void
    {
        $this->requireFormat(ImagickFormat::Png);

        $this->expectException(RenderException::class);
        $this->expectExceptionMessage('font file "/no/such/font.ttf" not found');
        (new ImagickRenderer(font: '/no/such/font.ttf'))->render($this->matrix(), new RenderOptions(label: 'x'));
    }

    public function testFontFileIsUsed(): void
    {
        $this->requireFormat(ImagickFormat::Png);
        $regular = '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf';
        $bold = '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf';
        if (!is_file($regular) || !is_file($bold)) {
            self::markTestSkipped('no DejaVu font files');
        }
        $render = fn (string $font): string => $this->read(
            (new ImagickRenderer(moduleSize: 4, font: $font))
                ->render($this->matrix(), new RenderOptions(label: 'zażółć'))
        )->getImageSignature();

        self::assertNotSame($render($regular), $render($bold));
    }

    public function testLabelWithALineBreakIsRefused(): void
    {
        $this->requireFormat(ImagickFormat::Png);

        $this->expectException(RenderException::class);
        (new ImagickRenderer())->render($this->matrix(), new RenderOptions(label: "a\nb"));
    }

    public function testInvalidColorIsRefused(): void
    {
        $this->requireFormat(ImagickFormat::Png);

        $this->expectException(RenderException::class);
        (new ImagickRenderer())->render($this->matrix(), new RenderOptions(foregroundColor: 'red'));
    }

    public function testModuleSizeBelowOneIsRefused(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        new ImagickRenderer(moduleSize: 0);
    }

    public function testQualityOutOfRangeIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new ImagickRenderer(ImagickFormat::Jpeg, quality: 101);
    }

    public function testTooLargeImageIsRefused(): void
    {
        $this->requireFormat(ImagickFormat::Png);

        $this->expectException(InvalidConfigurationException::class);
        (new ImagickRenderer(moduleSize: 1000))->render($this->matrix(), new RenderOptions());
    }

    public function testImageWiderThanTheLimitIsRefused(): void
    {
        $this->requireFormat(ImagickFormat::Png);

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('10000');
        (new ImagickRenderer(moduleSize: 10001))->render(new Matrix(1), new RenderOptions(margin: 0));
    }

    /** @return \Generator<string, array{ImagickFormat}> */
    public static function qualityProvider(): \Generator
    {
        yield 'jpeg' => [ImagickFormat::Jpeg];
        yield 'webp' => [ImagickFormat::Webp];
        yield 'avif' => [ImagickFormat::Avif];
    }

    #[DataProvider('qualityProvider')]
    public function testQualityChangesTheOutput(ImagickFormat $format): void
    {
        $this->requireQuality($format);
        // How far the black and white image is from pure black and white. The file size does not
        // follow the quality for such a flat image, the pixel error does.
        $error = function (int $quality) use ($format): int {
            $image = $this->read((new ImagickRenderer($format, quality: $quality))
                ->render($this->matrix(), new RenderOptions()));
            $pixels = $image->exportImagePixels(
                0,
                0,
                $image->getImageWidth(),
                $image->getImageHeight(),
                'R',
                \Imagick::PIXEL_CHAR
            );

            return array_sum(array_map(static fn (int $value): int => min($value, 255 - $value), $pixels));
        };

        self::assertGreaterThan($error(90), $error(1));
    }

    #[DataProvider('qualityProvider')]
    public function testQualityZeroIsTheLowestQuality(ImagickFormat $format): void
    {
        $this->requireQuality($format);
        $render = fn (int $quality): string => (new ImagickRenderer($format, quality: $quality))
            ->render($this->matrix(), new RenderOptions());

        self::assertSame($render(1), $render(0));
    }

    public function testFormatDisabledByPolicyIsReported(): void
    {
        $this->requireFormat(ImagickFormat::Png);
        $directory = sys_get_temp_dir() . '/' . uniqid('scanme-policy-', true);
        mkdir($directory);
        file_put_contents(
            $directory . '/policy.xml',
            '<policymap><policy domain="coder" rights="none" pattern="PNG" /></policymap>'
        );

        try {
            // ImageMagick reads the policy once, so this needs its own process.
            $output = $this->runInNewProcess('', 'MAGICK_CONFIGURE_PATH=' . escapeshellarg($directory) . ' ');
        } finally {
            unlink($directory . '/policy.xml');
            rmdir($directory);
        }

        self::assertStringContainsString('could not write the Png image', $output);
    }

    public function testMissingExtensionIsReported(): void
    {
        // -n skips php.ini, so a shared ext-imagick is not loaded.
        $output = $this->runInNewProcess(' -n');

        if (str_starts_with($output, 'rendered')) {
            self::markTestSkipped('ext-imagick is compiled into this PHP');
        }
        self::assertStringContainsString('requires ext-imagick', $output);
    }

    private function runInNewProcess(string $flags, string $environment = ''): string
    {
        $code = sprintf(
            'require %s; try { (new CrazyGoat\\ScanMePHP\\Renderer\\ImagickRenderer())->render('
            . 'new CrazyGoat\\ScanMePHP\\Matrix(1), new CrazyGoat\\ScanMePHP\\RenderOptions()); echo "rendered"; }'
            . ' catch (CrazyGoat\\ScanMePHP\\Exception\\RenderException $e) { echo $e->getMessage(); }',
            var_export(\dirname(__DIR__) . '/vendor/autoload.php', true)
        );
        exec($environment . escapeshellarg(PHP_BINARY) . $flags . ' -r ' . escapeshellarg($code), $lines, $status);
        self::assertSame(0, $status);

        return implode("\n", $lines);
    }

    private function requireFormat(ImagickFormat $format): void
    {
        $name = strtoupper($format->name);
        if (!\extension_loaded('imagick') || \Imagick::queryFormats($name) === []) {
            self::markTestSkipped("ext-imagick with {$name} support is not available");
        }
    }

    /** Some ImageMagick 6 versions (for example 6.9.12) pass only quality 100 to the WebP encoder. */
    private function requireQuality(ImagickFormat $format): void
    {
        $this->requireFormat($format);
        if ($format === ImagickFormat::Webp && \Imagick::getVersion()['versionNumber'] < 0x700) {
            self::markTestSkipped('This ImageMagick 6 does not apply the WebP quality');
        }
    }

    /** A PDF is rasterized with Ghostscript at one pixel per point; other formats are returned as they are. */
    private function raster(ImagickFormat $format, string $output): string
    {
        if ($format !== ImagickFormat::Pdf) {
            return $output;
        }

        $pdf = (string) tempnam(sys_get_temp_dir(), 'scanme-pdf-');
        file_put_contents($pdf, $output);
        try {
            exec(
                'gs -q -dSAFER -dBATCH -dNOPAUSE -sDEVICE=png16m -r72 -sOutputFile=' . escapeshellarg($pdf . '.png')
                . ' ' . escapeshellarg($pdf) . ' 2>&1',
                $lines,
                $status
            );
            if ($status === 127) {
                self::markTestSkipped('Ghostscript is not available');
            }
            self::assertSame(0, $status, implode("\n", $lines));

            return (string) file_get_contents($pdf . '.png');
        } finally {
            unlink($pdf);
            if (is_file($pdf . '.png')) {
                unlink($pdf . '.png');
            }
        }
    }

    private function read(string $output): \Imagick
    {
        $image = new \Imagick();
        $image->readImageBlob($output);
        $image->transformImageColorspace(\Imagick::COLORSPACE_SRGB);

        return $image;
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
        $image = $this->read($output);
        $total = $matrix->getSize() + 2 * $margin;
        $side = $total * $moduleSize;
        self::assertSame($side, $image->getImageWidth());
        self::assertSame($side, $image->getImageHeight());
        $pixels = $image->exportImagePixels(0, 0, $side, $side, 'RGB', \Imagick::PIXEL_CHAR);

        for ($y = 0; $y < $total; $y++) {
            for ($x = 0; $x < $total; $x++) {
                $offset = 3 * (($y * $moduleSize + intdiv($moduleSize, 2)) * $side
                    + $x * $moduleSize + intdiv($moduleSize, 2));
                $expected = $matrix->get($x - $margin, $y - $margin) ? $dark : $light;
                foreach ($expected as $i => $value) {
                    self::assertEqualsWithDelta($value, $pixels[$offset + $i], $tolerance, "module {$x},{$y}");
                }
            }
        }
    }
}
