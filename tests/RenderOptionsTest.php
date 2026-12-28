<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Tests;

use CrazyGoat\ScanMePHP\Exception\InvalidConfigurationException;
use CrazyGoat\ScanMePHP\Exception\RenderException;
use CrazyGoat\ScanMePHP\Matrix;
use CrazyGoat\ScanMePHP\ModuleStyle;
use CrazyGoat\ScanMePHP\QRCodeConfig;
use CrazyGoat\ScanMePHP\Renderer\SvgRenderer;
use CrazyGoat\ScanMePHP\RenderOptions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RenderOptionsTest extends TestCase
{
    public function testConfigPassesEveryOptionToRenderOptions(): void
    {
        $config = new QRCodeConfig(
            label: 'x',
            margin: 7,
            foregroundColor: '#112233',
            backgroundColor: '#445566',
            moduleStyle: ModuleStyle::Dot,
            invert: true,
        );

        $this->assertEquals(
            new RenderOptions(7, 'x', '#112233', '#445566', ModuleStyle::Dot, true),
            $config->toRenderOptions()
        );
    }

    public function testInvertSwapsTheEffectiveColors(): void
    {
        foreach ([[false, '#112233', '#445566'], [true, '#445566', '#112233']] as [$invert, $foreground, $background]) {
            $options = new RenderOptions(foregroundColor: '#112233', backgroundColor: '#445566', invert: $invert);

            $this->assertSame($foreground, $options->getEffectiveForegroundColor());
            $this->assertSame($background, $options->getEffectiveBackgroundColor());
        }
    }

    /** The options keep any string; the renderer that uses the colour refuses it. */
    public function testMalformedColorIsRefusedByTheRenderer(): void
    {
        $options = (new QRCodeConfig(foregroundColor: '#GGG'))->toRenderOptions();

        $this->expectException(RenderException::class);
        $this->expectExceptionMessage('invalid color "#GGG", expected #RRGGBB');

        (new SvgRenderer())->render(new Matrix(1), $options);
    }

    /** @return iterable<string, array{class-string}> */
    public static function classProvider(): iterable
    {
        yield 'render options' => [RenderOptions::class];
        yield 'config' => [QRCodeConfig::class];
    }

    /** @param class-string $class */
    #[DataProvider('classProvider')]
    public function testNegativeMarginIsRefused(string $class): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('Margin must be 0 or greater, got -1');

        new $class(margin: -1);
    }

    /** @param class-string<RenderOptions|QRCodeConfig> $class */
    #[DataProvider('classProvider')]
    public function testZeroMarginIsAccepted(string $class): void
    {
        $this->assertSame(0, (new $class(margin: 0))->margin);
    }
}
