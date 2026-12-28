<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Tests;

use CrazyGoat\ScanMePHP\Exception\InvalidConfigurationException;
use CrazyGoat\ScanMePHP\Matrix;
use CrazyGoat\ScanMePHP\Renderer\HtmlDivRenderer;
use CrazyGoat\ScanMePHP\Renderer\HtmlTableRenderer;
use CrazyGoat\ScanMePHP\Renderer\PngRenderer;
use CrazyGoat\ScanMePHP\Renderer\SvgRenderer;
use CrazyGoat\ScanMePHP\RenderOptions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RendererLimitsTest extends TestCase
{
    /** @return iterable<string, array{class-string, int}> */
    public static function invalidModuleSizes(): iterable
    {
        foreach ([PngRenderer::class, SvgRenderer::class, HtmlDivRenderer::class, HtmlTableRenderer::class] as $class) {
            yield "$class 0" => [$class, 0];
            yield "$class -1" => [$class, -1];
        }
    }

    /** @param class-string $class */
    #[DataProvider('invalidModuleSizes')]
    public function testModuleSizeBelowOneIsRefused(string $class, int $moduleSize): void
    {
        $this->expectException(InvalidConfigurationException::class);

        new $class(moduleSize: $moduleSize);
    }

    public function testPngOfExactlyTheMaximumWidthIsRendered(): void
    {
        // (21 modules + 2 × 2 margin) × 800 = 20000 px
        $png = (new PngRenderer(moduleSize: 800))->render(new Matrix(1), new RenderOptions(margin: 2));

        $this->assertSame(pack('NN', 20000, 20000), substr($png, 16, 8));
    }

    /** @return iterable<string, array{int, int, int}> Version, module size, margin */
    public static function tooLargeImages(): iterable
    {
        yield 'one pixel over' => [1, 339, 19];
        yield 'v40 with a huge module' => [40, 1000, 4];
        yield 'huge margin' => [1, 10, 100000];
        yield 'module size overflow' => [1, PHP_INT_MAX, 4];
        yield 'margin overflow' => [1, 10, PHP_INT_MAX];
    }

    #[DataProvider('tooLargeImages')]
    public function testTooLargePngIsRefusedBeforeItIsAllocated(int $version, int $moduleSize, int $margin): void
    {
        $renderer = new PngRenderer(moduleSize: $moduleSize);
        $matrix = new Matrix($version);
        $options = new RenderOptions(margin: $margin);

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('20000');

        $renderer->render($matrix, $options);
    }
}
