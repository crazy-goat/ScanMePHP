<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Tests;

use CrazyGoat\ScanMePHP\Encoder;
use CrazyGoat\ScanMePHP\Encoding\ReedSolomon;
use PHPUnit\Framework\TestCase;

final class ReedSolomonTest extends TestCase
{
    public function testTotalDataCodewordsMatchEncoderTableForEveryVersionAndLevel(): void
    {
        $reedSolomon = new ReedSolomon();
        $totalCodewords = (new \ReflectionClassConstant(Encoder::class, 'TOTAL_CODEWORDS'))->getValue();
        $this->assertIsArray($totalCodewords);

        for ($version = 1; $version <= 40; $version++) {
            for ($level = 0; $level < 4; $level++) {
                $this->assertSame(
                    $totalCodewords[$version] - $reedSolomon->getEccCount($version, $level),
                    $reedSolomon->getTotalDataCodewords($version, $level),
                    "version $version, level $level"
                );
            }
        }
    }

    public function testTotalDataCodewordsRejectsInvalidVersion(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new ReedSolomon())->getTotalDataCodewords(41, 0);
    }
}
