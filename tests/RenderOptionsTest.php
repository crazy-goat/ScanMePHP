<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Tests;

use CrazyGoat\ScanMePHP\Exception\InvalidConfigurationException;
use CrazyGoat\ScanMePHP\QRCodeConfig;
use CrazyGoat\ScanMePHP\RenderOptions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RenderOptionsTest extends TestCase
{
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

    /** @param class-string $class */
    #[DataProvider('classProvider')]
    public function testZeroMarginIsAccepted(string $class): void
    {
        $this->assertSame(0, (new $class(margin: 0))->margin);
    }
}
