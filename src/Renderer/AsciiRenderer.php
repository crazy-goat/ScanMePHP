<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Renderer;

use CrazyGoat\ScanMePHP\Exception\InvalidConfigurationException;
use CrazyGoat\ScanMePHP\ModuleShape;
use CrazyGoat\ScanMePHP\Options\RenderOptionsInterface;
use CrazyGoat\ScanMePHP\Renderer\Options\AsciiOptions;
use CrazyGoat\ScanMePHP\Symbol;
use CrazyGoat\ScanMePHP\TextRegion;

/**
 * Renders a symbol as a block of text for terminals and logs.
 *
 * Colours are ignored — a character cell is the module and the terminal owns
 * the palette — but inversion is not: a symbol printed dark-on-light in a dark
 * terminal is unscannable, so the quiet zone flips with it.
 */
final readonly class AsciiRenderer implements RendererInterface
{
    use EscapesLabel;
    use LimitsSize;

    /** Indexed by top bit | bottom bit << 1, i.e. the digits '0'..'3'. */
    private const array HALF_GLYPHS = [' ', '▀', '▄', '█'];

    private const array HALF_GLYPHS_INVERTED = ['█', '▄', '▀', ' '];

    public function __construct(
        private AsciiStyle $style = AsciiStyle::Blocks,
    ) {
    }

    public function getFormat(): string
    {
        return $this->style->value;
    }

    public function getContentType(): string
    {
        return 'text/plain';
    }

    public function getCapabilities(): RendererCapabilities
    {
        return new RendererCapabilities(
            moduleShapes: [ModuleShape::Square],
            text: true,
            color: false,
            nonUniformRows: true,
            positionedText: true,
            optionsClass: AsciiOptions::class,
        );
    }

    /**
     * @throws InvalidConfigurationException when the output would be over 500 modules per side
     *     and the symbology does not need that size by itself
     */
    public function render(Symbol $symbol, ?RenderOptionsInterface $options = null): string
    {
        $options = $options instanceof AsciiOptions ? $options : new AsciiOptions();
        $layout = Layout::of($symbol, $options);
        $invert = $options->invert;
        $this->limitModules($symbol, $layout, $options->sideMargin);

        $rows = $this->expandRows($symbol, $layout);
        $block = $this->style === AsciiStyle::HalfBlocks
            ? $this->halfBlocks($rows, $layout->width, $invert)
            : $this->fullRows($rows, $invert);

        $background = $this->backgroundChar($invert);
        $lineHeight = $this->style === AsciiStyle::HalfBlocks ? 2 : 1;

        return $this->assemble($block, $layout, $options, $this->plainTextLines($symbol, $options), $background, $lineHeight);
    }

    /**
     * The text lines without characters that could control the terminal. A region with
     * nothing left is dropped, together with its band when the band is then empty.
     *
     * @return array{above: list<list<TextRegion>>, below: list<list<TextRegion>>}
     */
    private function plainTextLines(Symbol $symbol, AsciiOptions $options): array
    {
        $plain = ['above' => [], 'below' => []];
        foreach ($options->resolveTextLines($symbol) as $placement => $bands) {
            foreach ($bands as $band) {
                $regions = [];
                foreach ($band as $region) {
                    $text = $this->plainLabel($region->text);
                    if ($text !== '') {
                        $regions[] = new TextRegion($text, $region->placement, $region->x, $region->width);
                    }
                }
                if ($regions !== []) {
                    $plain[$placement][] = $regions;
                }
            }
        }

        return $plain;
    }

    /**
     * The symbol's module rows, each repeated to its rendered height.
     *
     * Linear symbologies carry their bar height in the row heights, so a
     * Code128 symbol is one module row that becomes dozens of text lines.
     *
     * @return list<string>
     */
    private function expandRows(Symbol $symbol, Layout $layout): array
    {
        $rows = $symbol->rows();
        if ($layout->uniformRows) {
            return $rows;
        }

        $expanded = [];
        foreach ($rows as $index => $row) {
            for ($repeat = 0, $height = $layout->rowHeights[$index]; $repeat < $height; $repeat++) {
                $expanded[] = $row;
            }
        }

        return $expanded;
    }

    /**
     * Replace every module byte with its glyph in one or two passes over the
     * whole symbol instead of one method call per module.
     *
     * @param list<string> $rows
     */
    private function fullRows(array $rows, bool $invert): string
    {
        $dark = $this->style === AsciiStyle::Dots ? '●' : '█';
        $block = implode("\n", $rows);

        // Inverted, the glyphs swap: light modules carry the glyph and dark
        // ones are blank. Flipping only the quiet zone would leave a symbol no
        // scanner reads. The single-byte blank goes through the byte-table
        // strtr(), which is ~100× cheaper than a str_replace() pass.
        [$glyph, $blank] = $invert ? ['0', '1'] : ['1', '0'];

        return str_replace($glyph, $dark, strtr($block, $blank, ' '));
    }

    /**
     * Merge row pairs into half-height blocks.
     *
     * @param list<string> $rows
     */
    private function halfBlocks(array $rows, int $width, bool $invert): string
    {
        $blank = str_repeat('0', $width);
        $top = [];
        $bottom = [];
        for ($index = 0, $count = \count($rows); $index < $count; $index += 2) {
            $top[] = $rows[$index];
            $bottom[] = $rows[$index + 1] ?? $blank;
        }

        // Byte-wise OR merges both halves into one digit per column:
        // '0'|'0'='0', '1'|'0'='1', '0'|'2'='2', '1'|'2'='3' ("\n"|"\n"="\n").
        $pairs = implode("\n", $top) | strtr(implode("\n", $bottom), '1', '2');

        $glyphs = $invert ? self::HALF_GLYPHS_INVERTED : self::HALF_GLYPHS;
        // The space glyph is one byte, so its pass can use the byte-table strtr().
        $space = $invert ? '3' : '0';
        $pairs = strtr($pairs, $space, ' ');
        $digits = ['0', '1', '2', '3'];
        unset($digits[(int) $space], $glyphs[(int) $space]);

        return str_replace(array_values($digits), array_values($glyphs), $pairs);
    }

    /**
     * Wrap the symbol block in its quiet zone, side margin and text lines.
     *
     * @param array{above: list<list<TextRegion>>, below: list<list<TextRegion>>} $textLines
     * @param int $lineHeight Module rows represented by one text line
     */
    private function assemble(
        string $block,
        Layout $layout,
        AsciiOptions $options,
        array $textLines,
        string $background,
        int $lineHeight
    ): string {
        $left = str_repeat($background, $layout->quietZone->left + $options->sideMargin);
        $right = str_repeat($background, $layout->quietZone->right + $options->sideMargin);
        if ($left !== '' || $right !== '') {
            $block = $left . str_replace("\n", $right . "\n" . $left, $block) . $right;
        }

        $totalWidth = $layout->totalWidth + (2 * $options->sideMargin);
        $blankLine = str_repeat($background, $totalWidth);

        $lines = [];
        foreach ($textLines['above'] as $band) {
            $lines[] = $this->band($band, $layout, $options, $totalWidth, $background);
            $lines[] = $blankLine;
        }

        for ($row = 0; $row < $layout->quietZone->top; $row += $lineHeight) {
            $lines[] = $blankLine;
        }
        $lines[] = $block;

        foreach ($textLines['below'] as $band) {
            $lines[] = $blankLine;
            $lines[] = $this->band($band, $layout, $options, $totalWidth, $background);
        }

        for ($row = 0; $row < $layout->quietZone->bottom; $row += $lineHeight) {
            $lines[] = $blankLine;
        }

        return implode("\n", $lines);
    }

    /**
     * One band of text, each line over the columns it belongs to.
     *
     * A single full-width line lands centred, which is what this renderer did
     * before positioning existed. A character cell is far wider than a module,
     * so an add-on's digits cannot sit exactly over its bars here the way they
     * do in a raster — they land as close as whole cells allow.
     *
     * @param list<TextRegion> $regions
     */
    private function band(
        array $regions,
        Layout $layout,
        AsciiOptions $options,
        int $totalWidth,
        string $background
    ): string {
        if (\count($regions) === 1 && $regions[0]->width === $layout->width) {
            return $this->centre(' ' . $regions[0]->text . ' ', $totalWidth, $background);
        }

        $line = str_repeat($background, $totalWidth);

        foreach ($regions as $region) {
            $text = ' ' . $region->text . ' ';
            $centre = $layout->columnOffset($region->centre()) + $options->sideMargin;
            $characters = $this->characters($text);
            $length = \count($characters);
            $at = max(0, min($totalWidth - $length, $centre - intdiv($length, 2)));

            $cells = $this->characters($line);
            array_splice($cells, $at, $length, $characters);
            $line = implode('', $cells);
        }

        return $line;
    }

    private function centre(string $text, int $width, string $fill): string
    {
        $length = \count($this->characters($text));
        if ($length >= $width) {
            return $text;
        }

        $leftPad = intdiv($width - $length, 2);

        return str_repeat($fill, $leftPad) . $text . str_repeat($fill, $width - $length - $leftPad);
    }

    /**
     * ext-mbstring is not a requirement of the package.
     *
     * @return list<string> The characters of valid UTF-8 text
     */
    private function characters(string $text): array
    {
        return preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    private function backgroundChar(bool $invert): string
    {
        if (!$invert) {
            return ' ';
        }

        return $this->style === AsciiStyle::Dots ? '●' : '█';
    }
}
