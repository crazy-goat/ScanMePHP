<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Tests;

use CrazyGoat\ScanMePHP\Encoder;
use CrazyGoat\ScanMePHP\ErrorCorrectionLevel;
use CrazyGoat\ScanMePHP\ModuleStyle;
use CrazyGoat\ScanMePHP\Renderer\FullBlocksRenderer;
use CrazyGoat\ScanMePHP\Renderer\HalfBlocksRenderer;
use CrazyGoat\ScanMePHP\Renderer\HtmlDivRenderer;
use CrazyGoat\ScanMePHP\Renderer\HtmlTableRenderer;
use CrazyGoat\ScanMePHP\Renderer\SimpleRenderer;
use CrazyGoat\ScanMePHP\Renderer\SvgRenderer;
use CrazyGoat\ScanMePHP\RendererInterface;
use CrazyGoat\ScanMePHP\RenderOptions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Compares the full renderer output with the files in tests/fixtures/golden/.
 * After an intended change, write them again and review the diff:
 *
 *     UPDATE_GOLDEN=1 vendor/bin/phpunit tests/GoldenTest.php
 */
class GoldenTest extends TestCase
{
    /** @return iterable<string, array{RendererInterface, RenderOptions, string}> */
    public static function goldenProvider(): iterable
    {
        $options = [
            'default' => new RenderOptions(),
            'custom' => new RenderOptions(
                margin: 1,
                label: 'Scan <me> & "go"',
                foregroundColor: '#1A237E',
                backgroundColor: '#FFD700',
                moduleStyle: ModuleStyle::Rounded,
                invert: true,
            ),
        ];
        $renderers = [
            'svg' => [new SvgRenderer(), 'svg'],
            'html-div' => [new HtmlDivRenderer(), 'html'],
            'html-table' => [new HtmlTableRenderer(fullHtml: true), 'html'],
            'full-blocks' => [new FullBlocksRenderer(), 'txt'],
            'half-blocks' => [new HalfBlocksRenderer(), 'txt'],
            'simple' => [new SimpleRenderer(), 'txt'],
        ];
        foreach ($renderers as $name => [$renderer, $extension]) {
            foreach ($options as $variant => $renderOptions) {
                yield "$name $variant" => [$renderer, $renderOptions, "$name-$variant.$extension"];
            }
        }
        yield 'svg dot' => [new SvgRenderer(), new RenderOptions(moduleStyle: ModuleStyle::Dot), 'svg-dot.svg'];
    }

    #[DataProvider('goldenProvider')]
    public function testOutputMatchesTheGoldenFile(RendererInterface $renderer, RenderOptions $options, string $file): void
    {
        $matrix = (new Encoder())->encode('https://example.com', ErrorCorrectionLevel::Medium);
        $output = $renderer->render($matrix, $options);
        $path = __DIR__ . '/fixtures/golden/' . $file;

        if (getenv('UPDATE_GOLDEN') === '1') {
            file_put_contents($path, $output);
        }

        $this->assertStringEqualsFile($path, $output);
    }
}
