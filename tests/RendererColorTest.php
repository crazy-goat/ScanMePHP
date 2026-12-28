<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Tests;

use CrazyGoat\ScanMePHP\Exception\RenderException;
use CrazyGoat\ScanMePHP\Generator\Qr\QrSymbols;
use CrazyGoat\ScanMePHP\Matrix;
use CrazyGoat\ScanMePHP\Renderer\HtmlMode;
use CrazyGoat\ScanMePHP\Renderer\HtmlRenderer;
use CrazyGoat\ScanMePHP\Renderer\Options\HtmlOptions;
use CrazyGoat\ScanMePHP\Renderer\Options\PngOptions;
use CrazyGoat\ScanMePHP\Renderer\Options\SvgOptions;
use CrazyGoat\ScanMePHP\Renderer\PngRenderer;
use CrazyGoat\ScanMePHP\Renderer\RendererInterface;
use CrazyGoat\ScanMePHP\Renderer\SvgRenderer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RendererColorTest extends TestCase
{
    /** @return iterable<string, array{RendererInterface, class-string<SvgOptions|HtmlOptions|PngOptions>}> */
    public static function rendererProvider(): iterable
    {
        yield 'svg' => [new SvgRenderer(), SvgOptions::class];
        yield 'html div' => [new HtmlRenderer(HtmlMode::Div), HtmlOptions::class];
        yield 'html table' => [new HtmlRenderer(HtmlMode::Table), HtmlOptions::class];
        yield 'png' => [new PngRenderer(), PngOptions::class];
    }

    /** @return iterable<string, array{RendererInterface, class-string<SvgOptions|HtmlOptions|PngOptions>, bool, string}> */
    public static function invalidColorProvider(): iterable
    {
        $colors = [
            'empty' => '',
            'name' => 'red',
            'short' => '#FFF',
            'alpha' => '#FF0000FF',
            'no hash' => 'FF0000',
            'not hex' => '#GG0000',
            'space' => ' #000000',
            'trailing newline' => "#000000\n",
            'attribute breakout' => '#000000"/><script>alert(1)</script>',
        ];

        foreach (self::rendererProvider() as $name => [$renderer, $options]) {
            foreach ($colors as $case => $color) {
                yield "$name, foreground, $case" => [$renderer, $options, false, $color];
                yield "$name, background, $case" => [$renderer, $options, true, $color];
            }
        }
    }

    /** @param class-string<SvgOptions|HtmlOptions|PngOptions> $class */
    #[DataProvider('invalidColorProvider')]
    public function testInvalidColorThrows(RendererInterface $renderer, string $class, bool $background, string $color): void
    {
        $options = $background ? new $class(backgroundColor: $color) : new $class(foregroundColor: $color);

        $this->expectException(RenderException::class);
        $this->expectExceptionMessage(sprintf('invalid color "%s", expected #RRGGBB', $color));
        $renderer->render(QrSymbols::fromMatrix(new Matrix(1)), $options);
    }
}
