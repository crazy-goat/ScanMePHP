<?php

declare(strict_types=1);

use CrazyGoat\ScanMePHP\Exception\InvalidConfigurationException;
use CrazyGoat\ScanMePHP\Matrix;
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

class RendererTextSafetyTest extends TestCase
{
    /** @return iterable<string, array{RendererInterface}> */
    public static function textRenderers(): iterable
    {
        yield 'full blocks' => [new FullBlocksRenderer()];
        yield 'half blocks' => [new HalfBlocksRenderer()];
        yield 'simple' => [new SimpleRenderer()];
    }

    #[DataProvider('textRenderers')]
    public function testControlCharactersDoNotReachTheOutput(RendererInterface $renderer): void
    {
        $output = $renderer->render(new Matrix(1), new RenderOptions(label: "\x1b[31mA\x00\x07\x7f\u{9B}2JB\x9B"));

        // "\n" is the only control character of a text renderer.
        $this->assertSame(0, preg_match('/[^\P{Cc}\n]/u', $output));
        $this->assertStringContainsString("[31mA2JB\u{FFFD}", $output);
    }

    #[DataProvider('textRenderers')]
    public function testBidiControlsDoNotReachTheOutput(RendererInterface $renderer): void
    {
        $label = "a\u{202A}\u{202B}\u{202C}\u{202D}\u{202E}\u{2066}\u{2067}\u{2068}\u{2069}b";
        $output = $renderer->render(new Matrix(1), new RenderOptions(label: $label));

        $this->assertSame(0, preg_match('/[\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', $output));
        $this->assertStringContainsString(' ab ', $output);
    }

    #[DataProvider('textRenderers')]
    public function testLineBreakInTheLabelKeepsTheLayout(RendererInterface $renderer): void
    {
        $matrix = new Matrix(1);

        $this->assertSame(
            $renderer->render($matrix, new RenderOptions(label: 'a b c d e f')),
            $renderer->render($matrix, new RenderOptions(label: "a\r\nb\nc\rd\te\u{2028}f")),
        );
    }

    #[DataProvider('textRenderers')]
    public function testLabelOfOnlyControlCharactersIsNoLabel(RendererInterface $renderer): void
    {
        $matrix = new Matrix(1);

        $this->assertSame(
            $renderer->render($matrix, new RenderOptions()),
            $renderer->render($matrix, new RenderOptions(label: "\x01\x02")),
        );
    }

    /** The package does not require ext-mbstring. */
    public function testSourcesDoNotCallMbstring(): void
    {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__ . '/../src', FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            $this->assertSame(0, preg_match('/\bmb_\w+\(/', (string) file_get_contents((string) $file)), (string) $file);
        }
    }

    /** @return iterable<string, array{RendererInterface, int}> */
    public static function tooLargeOutputs(): iterable
    {
        foreach ([FullBlocksRenderer::class, HalfBlocksRenderer::class, SimpleRenderer::class, HtmlDivRenderer::class, HtmlTableRenderer::class] as $class) {
            yield "$class margin" => [new $class(), 240];
            yield "$class margin overflow" => [new $class(), PHP_INT_MAX];
        }
        foreach ([FullBlocksRenderer::class, HalfBlocksRenderer::class, SimpleRenderer::class] as $class) {
            yield "$class side margin" => [new $class(sideMargin: 240), 4];
            yield "$class side margin overflow" => [new $class(sideMargin: PHP_INT_MAX), 4];
        }
        foreach ([SvgRenderer::class, HtmlDivRenderer::class, HtmlTableRenderer::class] as $class) {
            // (21 + 2 × 4) × 3449 = 100021 px
            yield "$class module size" => [new $class(moduleSize: 3449), 4];
            yield "$class module size overflow" => [new $class(moduleSize: PHP_INT_MAX), 4];
        }
        yield 'svg margin' => [new SvgRenderer(), 5000];
        yield 'svg margin overflow' => [new SvgRenderer(), PHP_INT_MAX];
    }

    #[DataProvider('tooLargeOutputs')]
    public function testTooLargeOutputIsRefused(RendererInterface $renderer, int $margin): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $renderer->render(new Matrix(1), new RenderOptions(margin: $margin));
    }

    /** @return iterable<string, array{RendererInterface, int}> */
    public static function largestOutputs(): iterable
    {
        // 21 + 2 × 239 = 499 modules
        yield 'text' => [new FullBlocksRenderer(), 239];
        yield 'html' => [new HtmlDivRenderer(), 239];
        // (21 + 2 × 4) × 3448 = 99992 px
        yield 'svg' => [new SvgRenderer(moduleSize: 3448), 4];
    }

    #[DataProvider('largestOutputs')]
    public function testLargestOutputIsRendered(RendererInterface $renderer, int $margin): void
    {
        $this->assertNotSame('', $renderer->render(new Matrix(1), new RenderOptions(margin: $margin)));
    }
}
