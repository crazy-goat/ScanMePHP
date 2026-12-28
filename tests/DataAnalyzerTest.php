<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Tests;

use CrazyGoat\ScanMePHP\Encoding\DataAnalyzer;
use CrazyGoat\ScanMePHP\Encoding\Mode;
use PHPUnit\Framework\TestCase;

final class DataAnalyzerTest extends TestCase
{
    public function testBitsPerCharForEveryMode(): void
    {
        $analyzer = new DataAnalyzer();

        $this->assertSame(10 / 3, $analyzer->getBitsPerChar(Mode::Numeric));
        $this->assertSame(5.5, $analyzer->getBitsPerChar(Mode::Alphanumeric));
        $this->assertSame(8.0, $analyzer->getBitsPerChar(Mode::Byte));
        $this->assertSame(6.5, $analyzer->getBitsPerChar(Mode::Kanji));
    }
}
