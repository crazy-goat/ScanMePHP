<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Tests;

use CrazyGoat\ScanMePHP\Encoder;
use CrazyGoat\ScanMePHP\ErrorCorrectionLevel;
use CrazyGoat\ScanMePHP\Exception\RenderException;
use CrazyGoat\ScanMePHP\Renderer\HtmlDivRenderer;
use CrazyGoat\ScanMePHP\Renderer\HtmlTableRenderer;
use CrazyGoat\ScanMePHP\Renderer\SvgRenderer;
use CrazyGoat\ScanMePHP\RendererInterface;
use CrazyGoat\ScanMePHP\RenderOptions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RendererColorTest extends TestCase
{
    /** @return iterable<string, array{RendererInterface}> */
    public static function rendererProvider(): iterable
    {
        yield 'svg' => [new SvgRenderer()];
        yield 'html div' => [new HtmlDivRenderer()];
        yield 'html table' => [new HtmlTableRenderer()];
    }

    /** @return iterable<string, array{RendererInterface, string, string}> */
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
        foreach (self::rendererProvider() as $name => [$renderer]) {
            foreach ($colors as $case => $color) {
                foreach (['foregroundColor', 'backgroundColor'] as $option) {
                    yield "$name, $option, $case" => [$renderer, $option, $color];
                }
            }
        }
    }

    #[DataProvider('invalidColorProvider')]
    public function testInvalidColorThrows(RendererInterface $renderer, string $option, string $color): void
    {
        $this->expectException(RenderException::class);
        $this->expectExceptionMessage(sprintf('invalid color "%s", expected #RRGGBB', $color));

        $options = $option === 'foregroundColor'
            ? new RenderOptions(foregroundColor: $color)
            : new RenderOptions(backgroundColor: $color);

        $this->render($renderer, $options);
    }

    #[DataProvider('rendererProvider')]
    public function testHexColorsOfAnyCaseAreWrittenUnchanged(RendererInterface $renderer): void
    {
        foreach ([false, true] as $invert) {
            $output = $this->render($renderer, new RenderOptions(
                foregroundColor: '#aBcDeF',
                backgroundColor: '#012345',
                invert: $invert,
            ));

            $this->assertStringContainsString('#aBcDeF', $output);
            $this->assertStringContainsString('#012345', $output);
        }
    }

    #[DataProvider('rendererProvider')]
    public function testLabelCannotAddMarkup(RendererInterface $renderer): void
    {
        $output = $this->render($renderer, new RenderOptions(label: '"\'></text></div><script>'));

        $this->assertStringNotContainsString('<script>', $output);
        $this->assertStringContainsString('&lt;/text&gt;&lt;/div&gt;&lt;script&gt;', $output);
    }

    private function render(RendererInterface $renderer, RenderOptions $options): string
    {
        $matrix = (new Encoder())->encode('https://example.com', ErrorCorrectionLevel::Medium);

        return $renderer->render($matrix, $options);
    }
}
