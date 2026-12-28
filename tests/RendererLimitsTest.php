<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Tests;

use CrazyGoat\ScanMePHP\Exception\InvalidConfigurationException;
use CrazyGoat\ScanMePHP\Generator\Qr\QrSymbols;
use CrazyGoat\ScanMePHP\Matrix;
use CrazyGoat\ScanMePHP\Renderer\AsciiRenderer;
use CrazyGoat\ScanMePHP\Renderer\AsciiStyle;
use CrazyGoat\ScanMePHP\Renderer\HtmlMode;
use CrazyGoat\ScanMePHP\Renderer\HtmlRenderer;
use CrazyGoat\ScanMePHP\Renderer\Options\AbstractRenderOptions;
use CrazyGoat\ScanMePHP\Renderer\Options\AsciiOptions;
use CrazyGoat\ScanMePHP\Renderer\Options\HtmlOptions;
use CrazyGoat\ScanMePHP\Renderer\Options\PngOptions;
use CrazyGoat\ScanMePHP\Renderer\Options\SvgOptions;
use CrazyGoat\ScanMePHP\Renderer\PngRenderer;
use CrazyGoat\ScanMePHP\Renderer\RendererInterface;
use CrazyGoat\ScanMePHP\Renderer\SvgRenderer;
use CrazyGoat\ScanMePHP\Scanme;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RendererLimitsTest extends TestCase
{
    public function testPngOfExactlyTheMaximumWidthIsRendered(): void
    {
        // (21 modules + 2 × 2 quiet zone) × 800 = 20000 px
        $png = (new PngRenderer())->render(
            QrSymbols::fromMatrix(new Matrix(1)),
            new PngOptions(moduleSize: 800, quietZone: 2)
        );

        $this->assertSame(pack('NN', 20000, 20000), substr($png, 16, 8));
    }

    public function testLargeImageIsNotBuffered(): void
    {
        // version 40 at 19980 px: about 50 MB of raw scanlines
        $symbol = QrSymbols::fromMatrix(new Matrix(40));
        $symbol->rows();

        memory_reset_peak_usage();
        $before = memory_get_usage();
        (new PngRenderer())->render($symbol, new PngOptions(moduleSize: 108, quietZone: 4));

        $this->assertLessThan(10 * 1024 * 1024, memory_get_peak_usage() - $before);
    }

    /** @return iterable<string, array{string, RendererInterface, AbstractRenderOptions}> */
    public static function tooLargeOutputs(): iterable
    {
        foreach (['qrcode', 'code128', 'maxicode'] as $symbology) {
            yield "$symbology png module size" => [$symbology, new PngRenderer(), new PngOptions(moduleSize: 5000)];
            yield "$symbology png quiet zone" => [$symbology, new PngRenderer(), new PngOptions(quietZone: 100000)];
            yield "$symbology png overflow" => [$symbology, new PngRenderer(), new PngOptions(moduleSize: PHP_INT_MAX)];
            yield "$symbology svg module size" => [$symbology, new SvgRenderer(), new SvgOptions(moduleSize: 5000)];
            yield "$symbology svg overflow" => [$symbology, new SvgRenderer(), new SvgOptions(quietZone: PHP_INT_MAX)];
        }

        foreach ([HtmlMode::Div, HtmlMode::Table] as $mode) {
            yield "{$mode->value} module size" => ['qrcode', new HtmlRenderer($mode), new HtmlOptions(moduleSize: 3449)];
            yield "{$mode->value} overflow" => ['qrcode', new HtmlRenderer($mode), new HtmlOptions(quietZone: PHP_INT_MAX)];
        }

        foreach (AsciiStyle::cases() as $style) {
            foreach (['quiet zone' => 240, 'quiet zone overflow' => PHP_INT_MAX] as $name => $zone) {
                yield "{$style->value} $name" => ['qrcode', new AsciiRenderer($style), new AsciiOptions(quietZone: $zone)];
            }
            yield "{$style->value} side margin" => ['qrcode', new AsciiRenderer($style), new AsciiOptions(sideMargin: 240)];
            yield "{$style->value} bar height" => ['code128', new AsciiRenderer($style), new AsciiOptions(barHeight: 100000)];
        }
    }

    #[DataProvider('tooLargeOutputs')]
    public function testTooLargeOutputIsRefused(
        string $symbology,
        RendererInterface $renderer,
        AbstractRenderOptions $options
    ): void {
        $symbol = Scanme::create()->generate('12345', $symbology);

        $this->expectException(InvalidConfigurationException::class);
        $renderer->render($symbol, $options);
    }

    public function testLargestOutputsAreRendered(): void
    {
        $symbol = QrSymbols::fromMatrix(new Matrix(1));

        // 21 + 2 × 239 = 499 modules; (21 + 2 × 4) × 3448 = 99992 px
        $this->assertNotSame('', (new AsciiRenderer())->render($symbol, new AsciiOptions(quietZone: 239)));
        $this->assertNotSame('', (new SvgRenderer())->render($symbol, new SvgOptions(moduleSize: 3448)));
    }

    public function testASymbolWiderThanTheModuleLimitStillRendersAsText(): void
    {
        $symbol = Scanme::create()->generate(str_repeat('a', 60), 'code128');
        $this->assertGreaterThan(500, $symbol->getWidth());

        $this->assertNotSame('', (new AsciiRenderer())->render($symbol));
    }
}
