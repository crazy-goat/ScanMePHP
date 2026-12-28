<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Tests;

use CrazyGoat\ScanMePHP\Exception\UnsupportedDataException;
use CrazyGoat\ScanMePHP\Generator\Itf\ItfOptions;
use CrazyGoat\ScanMePHP\Scanme;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/** In a pattern, "$" without the D modifier also matches before a newline at the end. */
final class TrailingNewlineTest extends TestCase
{
    #[TestWith(['itf', '1234'])]
    #[TestWith(['itf14', '1234567890123'])]
    #[TestWith(['ean13', '590123412345'])]
    #[TestWith(['ean8', '9638507'])]
    #[TestWith(['ean5', '52495'])]
    #[TestWith(['ean2', '53'])]
    #[TestWith(['upc-a', '03600029145'])]
    #[TestWith(['upc-e', '0123456'])]
    #[TestWith(['databar-omni', '0123456789012'])]
    #[TestWith(['databar-limited', '0123456789012'])]
    public function testDigitsWithANewlineAreRefused(string $generator, string $digits): void
    {
        $scanme = Scanme::create();
        $scanme->generate($digits, $generator);

        $this->expectException(UnsupportedDataException::class);

        $scanme->generate($digits . "\n", $generator);
    }

    #[TestWith(["12\n"])]
    #[TestWith(["123\n"])]
    public function testItfWithOptionsRefusesANewlineWithoutAWarning(string $data): void
    {
        $this->expectException(UnsupportedDataException::class);

        Scanme::create()->generate($data, 'itf', new ItfOptions());
    }
}
