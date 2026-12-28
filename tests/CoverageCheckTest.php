<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * bin/check-coverage.php is the line coverage threshold of CI.
 */
class CoverageCheckTest extends TestCase
{
    /**
     * @return iterable<string, array{string, int}>
     */
    public static function reports(): iterable
    {
        $report = static fn (int $statements, int $covered): string => sprintf(
            '<coverage><project><metrics statements="%d" coveredstatements="%d"/></project></coverage>',
            $statements,
            $covered,
        );

        yield 'above the threshold' => [$report(200, 190), 0];
        yield 'at the threshold' => [$report(200, 180), 0];
        yield 'below the threshold' => [$report(200, 179), 1];
        yield 'no statements' => [$report(0, 0), 2];
        yield 'not a Clover report' => ['<coverage/>', 2];
        yield 'not XML' => ['', 2];
    }

    #[DataProvider('reports')]
    public function testExitCode(string $xml, int $expected): void
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'clover');
        try {
            file_put_contents($file, $xml);
            exec(sprintf(
                '%s %s %s 90 2>&1',
                escapeshellarg(PHP_BINARY),
                escapeshellarg(__DIR__ . '/../bin/check-coverage.php'),
                escapeshellarg($file),
            ), $output, $status);
        } finally {
            unlink($file);
        }

        $this->assertSame($expected, $status, implode("\n", $output));
    }
}
