<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Tests;

use CrazyGoat\ScanMePHP\Format;
use CrazyGoat\ScanMePHP\Renderer\Options\AsciiOptions;
use CrazyGoat\ScanMePHP\Renderer\Options\HtmlOptions;
use CrazyGoat\ScanMePHP\Renderer\Options\SvgOptions;
use CrazyGoat\ScanMePHP\Scanme;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The text and markup renderers against committed files (#135), for a matrix symbol and a
 * linear one with text. SCANME_UPDATE_GOLDEN=1 writes the files again.
 */
final class GoldenTest extends TestCase
{
    /** @return iterable<string, array{string, string, Format}> */
    public static function outputs(): iterable
    {
        foreach (['qrcode' => 'HELLO', 'ean8' => '9638507'] as $symbology => $data) {
            foreach ([Format::Svg, Format::HtmlDiv, Format::HtmlTable, Format::AsciiBlocks, Format::AsciiHalfBlocks, Format::AsciiDots] as $format) {
                yield $symbology . ' ' . $format->value => [$symbology, $data, $format];
            }
        }
    }

    #[DataProvider('outputs')]
    public function testOutputMatchesTheGoldenFile(string $symbology, string $data, Format $format): void
    {
        $options = match ($format) {
            Format::Svg => new SvgOptions(label: 'A <b> & "c"'),
            Format::HtmlDiv, Format::HtmlTable => new HtmlOptions(label: 'A <b> & "c"'),
            default => new AsciiOptions(label: 'A <b> & "c"'),
        };
        $output = Scanme::create()->render($data, $symbology, $format, $options);
        $file = __DIR__ . '/fixtures/golden/' . $symbology . '-' . $format->value . '.txt';

        if (getenv('SCANME_UPDATE_GOLDEN') === '1') {
            file_put_contents($file, $output);
        }

        $this->assertStringEqualsFile($file, $output);
    }
}
