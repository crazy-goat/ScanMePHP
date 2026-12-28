<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Tests;

use CrazyGoat\ScanMePHP\Exception\RenderException;
use CrazyGoat\ScanMePHP\Generator\Qr\QrSymbols;
use CrazyGoat\ScanMePHP\Matrix;
use CrazyGoat\ScanMePHP\Renderer\AsciiRenderer;
use CrazyGoat\ScanMePHP\Renderer\AsciiStyle;
use CrazyGoat\ScanMePHP\Renderer\HtmlMode;
use CrazyGoat\ScanMePHP\Renderer\HtmlRenderer;
use CrazyGoat\ScanMePHP\Renderer\Options\AsciiOptions;
use CrazyGoat\ScanMePHP\Renderer\Options\HtmlOptions;
use CrazyGoat\ScanMePHP\Renderer\Options\SvgOptions;
use CrazyGoat\ScanMePHP\Renderer\RendererInterface;
use CrazyGoat\ScanMePHP\Renderer\SvgRenderer;
use CrazyGoat\ScanMePHP\Symbol;
use CrazyGoat\ScanMePHP\TextPlacement;
use CrazyGoat\ScanMePHP\TextRegion;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RendererTextSafetyTest extends TestCase
{
    /** @return iterable<string, array{AsciiStyle}> */
    public static function asciiStyles(): iterable
    {
        foreach (AsciiStyle::cases() as $style) {
            yield $style->value => [$style];
        }
    }

    #[DataProvider('asciiStyles')]
    public function testControlCharactersDoNotReachTheTerminal(AsciiStyle $style): void
    {
        $output = $this->ascii($style, "\x1b[31mA\x00\x07\x7f\u{9B}2JB\x9B\u{202E}\u{2066}");

        // "\n" is the only control character of a text renderer.
        $this->assertSame(0, preg_match('/[^\P{Cc}\n]|[\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', $output));
        $this->assertStringContainsString("[31mA2JB\u{FFFD}", $output);
    }

    #[DataProvider('asciiStyles')]
    public function testLineBreakInTheLabelKeepsTheLayout(AsciiStyle $style): void
    {
        $this->assertSame(
            $this->ascii($style, 'a b c d e f'),
            $this->ascii($style, "a\r\nb\nc\rd\te\u{2028}f")
        );
    }

    #[DataProvider('asciiStyles')]
    public function testLabelOfOnlyControlCharactersIsNoLabel(AsciiStyle $style): void
    {
        $this->assertSame($this->ascii($style, null), $this->ascii($style, "\x01\x02"));
    }

    #[DataProvider('asciiStyles')]
    public function testTheTextOfASymbolIsFilteredLikeALabel(AsciiStyle $style): void
    {
        $symbol = new Symbol(
            width: 2,
            height: 1,
            modules: '10',
            textRegions: [new TextRegion("A\x1b]0;x\x07B", TextPlacement::Below, 0, 2)],
        );

        $this->assertStringNotContainsString("\x1b", (new AsciiRenderer($style))->render($symbol));
    }

    /** @return iterable<string, array{RendererInterface, class-string<SvgOptions|HtmlOptions>}> */
    public static function markupRenderers(): iterable
    {
        yield 'svg' => [new SvgRenderer(), SvgOptions::class];
        yield 'html div' => [new HtmlRenderer(HtmlMode::Div), HtmlOptions::class];
        yield 'html table' => [new HtmlRenderer(HtmlMode::Table), HtmlOptions::class];
    }

    /** @param class-string<SvgOptions|HtmlOptions> $class */
    #[DataProvider('markupRenderers')]
    public function testCharactersThatXmlForbidsAreRemoved(RendererInterface $renderer, string $class): void
    {
        $forbidden = "\x00\x01\x08\x0B\x0C\x0E\x1B\x1F\u{FFFE}\u{FFFF}";
        $output = $renderer->render(
            $this->symbol(),
            new $class(label: 'A' . $forbidden . "B\t\n\rC \u{7F}\u{D7FF}\u{E000}\u{FFFD}\u{1F600}")
        );

        $this->assertStringContainsString(">AB\t\n\rC \u{7F}\u{D7FF}\u{E000}\u{FFFD}\u{1F600}<", $output);
    }

    /** @param class-string<SvgOptions|HtmlOptions> $class */
    #[DataProvider('markupRenderers')]
    public function testInvalidUtf8IsReplacedAndMarkupIsEscaped(RendererInterface $renderer, string $class): void
    {
        $output = $renderer->render($this->symbol(), new $class(label: "A\xFFB</text><script>"));

        $this->assertStringContainsString(">A\u{FFFD}B&lt;/text&gt;&lt;script&gt;<", $output);
    }

    /** @param class-string<SvgOptions|HtmlOptions> $class */
    #[DataProvider('markupRenderers')]
    public function testLabelLengthIsLimited(RendererInterface $renderer, string $class): void
    {
        $label = str_repeat('a', 4096);
        $this->assertStringContainsString(">$label<", $renderer->render($this->symbol(), new $class(label: $label)));

        $this->expectException(RenderException::class);
        $this->expectExceptionMessage('label is longer than 4096 bytes');
        $renderer->render($this->symbol(), new $class(label: $label . 'a'));
    }

    /** The package does not require ext-mbstring. */
    public function testSourcesDoNotCallMbstring(): void
    {
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(__DIR__ . '/../src', \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($files as $file) {
            $this->assertSame(0, preg_match('/\bmb_\w+\(/', (string) file_get_contents((string) $file)), (string) $file);
        }
    }

    private function ascii(AsciiStyle $style, ?string $label): string
    {
        return (new AsciiRenderer($style))->render($this->symbol(), new AsciiOptions(label: $label));
    }

    private function symbol(): Symbol
    {
        return QrSymbols::fromMatrix(new Matrix(1));
    }
}
