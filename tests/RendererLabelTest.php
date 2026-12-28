<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Tests;

use CrazyGoat\ScanMePHP\Exception\RenderException;
use CrazyGoat\ScanMePHP\Matrix;
use CrazyGoat\ScanMePHP\Renderer\HtmlDivRenderer;
use CrazyGoat\ScanMePHP\Renderer\HtmlTableRenderer;
use CrazyGoat\ScanMePHP\Renderer\SvgRenderer;
use CrazyGoat\ScanMePHP\RendererInterface;
use CrazyGoat\ScanMePHP\RenderOptions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RendererLabelTest extends TestCase
{
    /** @return iterable<string, array{RendererInterface}> */
    public static function renderers(): iterable
    {
        yield 'svg' => [new SvgRenderer()];
        yield 'html div' => [new HtmlDivRenderer()];
        yield 'html table' => [new HtmlTableRenderer()];
    }

    #[DataProvider('renderers')]
    public function testCharactersThatXmlForbidsAreRemoved(RendererInterface $renderer): void
    {
        $forbidden = "\x00\x01\x08\x0B\x0C\x0E\x1B\x1F\u{FFFE}\u{FFFF}";

        $output = $this->render($renderer, 'A' . $forbidden . "B\t\n\rC \u{7F}\u{D7FF}\u{E000}\u{FFFD}\u{1F600}");

        $this->assertStringContainsString(">AB\t\n\rC \u{7F}\u{D7FF}\u{E000}\u{FFFD}\u{1F600}<", $output);
    }

    #[DataProvider('renderers')]
    public function testInvalidUtf8IsReplacedAndTheRestOfTheLabelIsKept(RendererInterface $renderer): void
    {
        $output = $this->render($renderer, "A\xFFB\xED\xA0\x80C");

        $this->assertStringContainsString(">A\u{FFFD}B", $output);
        $this->assertStringContainsString('C<', $output);
        $this->assertSame(1, preg_match('//u', $output));
    }

    #[DataProvider('renderers')]
    public function testLabelOfMaximumLengthIsKept(RendererInterface $renderer): void
    {
        $label = str_repeat('a', 4096);

        $this->assertStringContainsString('>' . $label . '<', $this->render($renderer, $label));
    }

    #[DataProvider('renderers')]
    public function testTooLongLabelThrows(RendererInterface $renderer): void
    {
        $this->expectException(RenderException::class);
        $this->expectExceptionMessage('label is longer than 4096 bytes');

        $this->render($renderer, str_repeat('a', 4097));
    }

    public function testSvgOutputWithControlCharactersIsWellFormed(): void
    {
        $previous = libxml_use_internal_errors(true);
        try {
            $this->assertNotFalse(simplexml_load_string($this->render(new SvgRenderer(), "a\x01<\xFF&b")));
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    public function testSvgLabelUsesTheForegroundColor(): void
    {
        $matrix = new Matrix(1);
        $options = new RenderOptions(label: 'x', foregroundColor: '#112233', backgroundColor: '#445566');
        $inverted = new RenderOptions(label: 'x', foregroundColor: '#112233', backgroundColor: '#445566', invert: true);

        $this->assertStringContainsString('fill="#112233">x</text>', (new SvgRenderer())->render($matrix, $options));
        $this->assertStringContainsString('fill="#445566">x</text>', (new SvgRenderer())->render($matrix, $inverted));
    }

    private function render(RendererInterface $renderer, string $label): string
    {
        return $renderer->render(new Matrix(1), new RenderOptions(label: $label));
    }
}
