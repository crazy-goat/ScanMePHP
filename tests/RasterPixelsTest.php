<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Tests;

use CrazyGoat\ScanMePHP\Exception\IncompatibleRendererException;
use CrazyGoat\ScanMePHP\Generator\Ean\Composite;
use CrazyGoat\ScanMePHP\Renderer\GdRenderer;
use CrazyGoat\ScanMePHP\Renderer\ImagickRenderer;
use CrazyGoat\ScanMePHP\Renderer\Options\GdOptions;
use CrazyGoat\ScanMePHP\Renderer\Options\ImagickOptions;
use CrazyGoat\ScanMePHP\Renderer\Options\PngOptions;
use CrazyGoat\ScanMePHP\Renderer\PngRenderer;
use CrazyGoat\ScanMePHP\Renderer\RendererInterface;
use CrazyGoat\ScanMePHP\Scanme;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/**
 * GD and ImageMagick against PngRenderer, with symbols that are not a QR code:
 * bars, rows of different heights and text regions.
 */
class RasterPixelsTest extends TestCase
{
    #[TestWith(['code128', 'ScanMe-123'])]
    #[TestWith(['ean13', '5901234123457'])]
    #[TestWith(['rm4scc', 'LE28HS9Z'])]
    #[TestWith(['pdf417', 'ScanMe'])]
    #[TestWith(['databar-expanded-stacked', '(01)09501101530003(17)261231(10)ABC123'])]
    public function testPixelsMatchPngRenderer(string $symbology, string $data): void
    {
        $symbol = Scanme::create()->generate($data, $symbology);
        $expected = $this->pixels((new PngRenderer())->render(
            $symbol,
            new PngOptions(moduleSize: 3, barHeight: 20, showText: false)
        ));

        foreach ($this->renderers() as [$renderer, $class]) {
            $actual = $renderer->render($symbol, new $class(moduleSize: 3, barHeight: 20, showText: false));
            self::assertSame($expected, $this->pixels($actual), $renderer->getFormat());
        }
    }

    public function testTextOfACompositeSymbolIsDrawnAboveAndBelowTheBars(): void
    {
        $scanme = Scanme::create();
        $symbol = Composite::of(
            $scanme->generate('5901234123457', 'ean13'),
            $scanme->generate('52495', 'ean5')
        );

        foreach ($this->renderers() as [$renderer, $class]) {
            $bars = $this->pixels($renderer->render($symbol, new $class(moduleSize: 4, showText: false)));
            $text = $this->pixels($renderer->render($symbol, new $class(moduleSize: 4)));

            // The add-on digits are above its bars, the EAN-13 digits below.
            $width = \count($text[0]);
            $right = static fn (array $row): array => \array_slice($row, (int) ($width * 0.75), (int) ($width * 0.2));
            self::assertNotSame(
                array_map($right, \array_slice($bars, 0, 40)),
                array_map($right, \array_slice($text, 0, 40)),
                $renderer->getFormat() . ': no text above'
            );
            self::assertGreaterThan(
                0,
                array_sum(array_map(array_sum(...), \array_slice($text, -20))),
                $renderer->getFormat() . ': no text below'
            );
        }
    }

    public function testADirectCallRefusesHexagonalModules(): void
    {
        $symbol = Scanme::create()->generate('ScanMe', 'maxicode');

        foreach ([new GdRenderer(), new ImagickRenderer()] as $renderer) {
            try {
                $renderer->render($symbol);
                self::fail($renderer->getFormat() . ' drew hexagons as squares');
            } catch (IncompatibleRendererException $e) {
                self::assertStringContainsString('square modules only', $e->getMessage());
            }
        }
    }

    /** @return list<array{RendererInterface, class-string<GdOptions|ImagickOptions>}> */
    private function renderers(): array
    {
        $renderers = [];
        if (\extension_loaded('gd')) {
            $renderers[] = [new GdRenderer(), GdOptions::class];
        }
        if (\extension_loaded('imagick')) {
            $renderers[] = [new ImagickRenderer(), ImagickOptions::class];
        }
        if ($renderers === []) {
            self::markTestSkipped('needs ext-gd or ext-imagick');
        }

        return $renderers;
    }

    /** @return list<list<int>> 1 for a dark pixel */
    private function pixels(string $png): array
    {
        if (!\extension_loaded('gd')) {
            self::markTestSkipped('needs ext-gd to read pixels');
        }
        $image = imagecreatefromstring($png);
        self::assertNotFalse($image);

        $rows = [];
        for ($y = 0; $y < imagesy($image); $y++) {
            $row = [];
            for ($x = 0; $x < imagesx($image); $x++) {
                $colour = imagecolorsforindex($image, (int) imagecolorat($image, $x, $y));
                $row[] = $colour['red'] < 128 ? 1 : 0;
            }
            $rows[] = $row;
        }

        return $rows;
    }
}
