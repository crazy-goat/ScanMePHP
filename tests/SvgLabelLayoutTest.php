<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Tests;

use CrazyGoat\ScanMePHP\Matrix;
use CrazyGoat\ScanMePHP\Renderer\SvgRenderer;
use CrazyGoat\ScanMePHP\RenderOptions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SvgLabelLayoutTest extends TestCase
{
    // Vertical metrics of Arial, as a share of the font size.
    private const float ASCENT = 0.905;
    private const float DESCENT = 0.212;

    /** @return iterable<string, array{int, int}> */
    public static function sizes(): iterable
    {
        foreach ([1, 2, 7, 10] as $moduleSize) {
            foreach ([0, 4] as $margin) {
                yield sprintf('module %d margin %d', $moduleSize, $margin) => [$moduleSize, $margin];
            }
        }
    }

    #[DataProvider('sizes')]
    public function testLabelIsBelowTheQuietZoneAndInsideTheViewBox(int $moduleSize, int $margin): void
    {
        $svg = simplexml_load_string((new SvgRenderer($moduleSize))->render(
            new Matrix(1),
            new RenderOptions(margin: $margin, label: 'Scan Me!'),
        ));
        $this->assertNotFalse($svg);

        $symbol = (21 + 2 * $margin) * $moduleSize;
        [, , $width, $height] = array_map(intval(...), explode(' ', (string) $svg['viewBox']));
        $y = (float) $svg->text['y'];
        $fontSize = (float) $svg->text['font-size'];

        $this->assertSame($symbol, $width);
        $this->assertGreaterThanOrEqual($symbol, $y - self::ASCENT * $fontSize);
        $this->assertLessThanOrEqual($height, $y + self::DESCENT * $fontSize);
        $this->assertSame($height, (int) $svg['height']);
        $this->assertSame($height, (int) $svg->rect[0]['height']);
    }

    public function testOutputWithoutALabelKeepsTheSquareCanvas(): void
    {
        $renderer = new SvgRenderer();
        $svg = $renderer->render(new Matrix(1), new RenderOptions());

        $this->assertStringContainsString('viewBox="0 0 290 290" width="290" height="290"', $svg);
        $this->assertStringContainsString('<rect width="290" height="290"', $svg);
        $this->assertSame($svg, $renderer->render(new Matrix(1), new RenderOptions(label: '')));
    }
}
