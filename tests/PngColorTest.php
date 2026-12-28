<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Tests;

use CrazyGoat\ScanMePHP\Exception\RenderException;
use CrazyGoat\ScanMePHP\Matrix;
use CrazyGoat\ScanMePHP\Renderer\PngRenderer;
use CrazyGoat\ScanMePHP\RenderOptions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

class PngColorTest extends TestCase
{
    /** @return iterable<string, array{string, string, bool}> */
    public static function colorProvider(): iterable
    {
        yield 'custom' => ['#1a237E', '#FFD700', false];
        yield 'custom inverted' => ['#1a237E', '#FFD700', true];
        yield 'white on black' => ['#FFFFFF', '#000000', false];
        yield 'one colour changed' => ['#000000', '#EEEEEE', false];
    }

    #[RequiresPhpExtension('gd')]
    #[DataProvider('colorProvider')]
    public function testPixelsHaveTheConfiguredColors(string $foreground, string $background, bool $invert): void
    {
        $matrix = new Matrix(1);
        $matrix->set(0, 0, true);
        $options = new RenderOptions(margin: 1, foregroundColor: $foreground, backgroundColor: $background, invert: $invert);

        $image = imagecreatefromstring((new PngRenderer(moduleSize: 3))->render($matrix, $options));
        $this->assertNotFalse($image);
        $color = static function (int $x, int $y) use ($image): string {
            $rgb = imagecolorsforindex($image, (int) imagecolorat($image, $x, $y));

            return sprintf('#%02X%02X%02X', $rgb['red'], $rgb['green'], $rgb['blue']);
        };

        $this->assertSame(strtoupper($options->getEffectiveForegroundColor()), $color(3, 3));
        $this->assertSame(strtoupper($options->getEffectiveBackgroundColor()), $color(6, 3));
        $this->assertSame(strtoupper($options->getEffectiveBackgroundColor()), $color(0, 0));
        // The last pixel of a row that does not fill a whole byte.
        $this->assertSame(strtoupper($options->getEffectiveBackgroundColor()), $color(68, 68));
    }

    public function testDefaultColorsKeepTheGrayscaleImageWithoutAPalette(): void
    {
        $renderer = new PngRenderer();
        foreach ([false, true] as $invert) {
            $png = $renderer->render(new Matrix(1), new RenderOptions(invert: $invert));

            $this->assertSame("\x01\x00", substr($png, 24, 2), 'bit depth 1, grayscale');
            $this->assertStringNotContainsString('PLTE', $png);
        }
    }

    public function testCustomColorsUseAOneBitPalette(): void
    {
        $png = (new PngRenderer())->render(new Matrix(1), new RenderOptions(foregroundColor: '#112233'));

        $this->assertSame("\x01\x03", substr($png, 24, 2), 'bit depth 1, indexed colour');
        $plte = 'PLTE' . "\x11\x22\x33\xFF\xFF\xFF";
        $this->assertStringContainsString(pack('N', 6) . $plte . pack('N', crc32($plte)), $png);
    }

    /** @return iterable<string, array{RenderOptions, string}> */
    public static function invalidColorProvider(): iterable
    {
        yield 'foreground' => [new RenderOptions(foregroundColor: 'red'), 'red'];
        yield 'background' => [new RenderOptions(backgroundColor: '#FFF'), '#FFF'];
    }

    #[DataProvider('invalidColorProvider')]
    public function testInvalidColorThrows(RenderOptions $options, string $color): void
    {
        $this->expectException(RenderException::class);
        $this->expectExceptionMessage(sprintf('invalid color "%s", expected #RRGGBB', $color));

        (new PngRenderer())->render(new Matrix(1), $options);
    }
}
