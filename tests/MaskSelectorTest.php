<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Tests;

use CrazyGoat\ScanMePHP\Encoding\MaskSelector;
use CrazyGoat\ScanMePHP\Encoding\MatrixBuilder;
use CrazyGoat\ScanMePHP\ErrorCorrectionLevel;
use CrazyGoat\ScanMePHP\Matrix;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * MaskSelector scores the penalty rules with string functions (#101). These
 * tests compare it with a plain module-by-module version of the same rules.
 */
class MaskSelectorTest extends TestCase
{
    public static function matrixProvider(): \Generator
    {
        foreach ([1, 7, 27, 28, 40] as $version) {
            $size = 17 + 4 * $version;
            $modules = $size * $size;

            yield "v$version all light" => [$version, array_fill(0, $modules, false)];
            yield "v$version all dark" => [$version, array_fill(0, $modules, true)];

            mt_srand($version);
            $noise = [];
            for ($i = 0; $i < $modules; $i++) {
                $noise[] = mt_rand(0, 1) === 1;
            }
            yield "v$version noise" => [$version, $noise];

            // Finder-like stripes of several widths, so that rule 3 matches.
            foreach ([1, 2, 3] as $width) {
                $rows = [];
                $columns = [];
                for ($i = 0; $i < $modules; $i++) {
                    $rows[] = '000010111010000'[intdiv($i % $size, $width) % 15] === '1';
                    $columns[] = '000010111010000'[intdiv(intdiv($i, $size), $width) % 15] === '1';
                }
                yield "v$version vertical stripes x$width" => [$version, $rows];
                yield "v$version horizontal stripes x$width" => [$version, $columns];
            }
        }
    }

    /**
     * @param list<bool> $modules
     */
    #[DataProvider('matrixProvider')]
    public function testScoresFollowThePenaltyRules(int $version, array $modules): void
    {
        $matrix = new Matrix($version, $modules);
        $selector = new MaskSelector();
        $level = ErrorCorrectionLevel::Medium;
        $expected = [];
        $actual = [];

        for ($mask = 0; $mask < 8; $mask++) {
            $masked = $matrix->clone();
            (new MatrixBuilder())->applyMaskAndFormatInfo($masked, $level, $mask);

            $expected[] = $this->penalty($masked);
            $actual[] = $selector->evaluateMask($matrix, $mask, $level);
        }

        $this->assertSame($expected, $actual);
        $this->assertSame(array_search(min($expected), $expected, true), $selector->selectBestMask($matrix, $level));
    }

    private function penalty(Matrix $matrix): int
    {
        $size = $matrix->getSize();
        $grid = $matrix->getData();
        $lines = $grid;
        for ($x = 0; $x < $size; $x++) {
            $lines[] = array_column($grid, $x);
        }

        $penalty = 0;
        foreach ($lines as $line) {
            // Run lengths, alternating light and dark, starting and ending light.
            $runs = [0];
            $color = false;
            foreach ($line as $module) {
                if ($module !== $color) {
                    $runs[] = 0;
                    $color = $module;
                }
                $runs[count($runs) - 1]++;
            }
            foreach ($runs as $length) {
                $penalty += $length >= 5 ? $length - 2 : 0;
            }
            if ($color) {
                $runs[] = 0;
            }

            // The border counts as light.
            $runs[0] += $size;
            $runs[count($runs) - 1] += $size;

            for ($i = 1; $i + 4 < count($runs); $i += 2) {
                $n = $runs[$i];
                if (array_slice($runs, $i, 5) !== [$n, $n, 3 * $n, $n, $n]) {
                    continue;
                }
                $before = $runs[$i - 1];
                $after = $runs[$i + 5];
                $penalty += $before >= 4 * $n && $after >= $n ? 40 : 0;
                $penalty += $after >= 4 * $n && $before >= $n ? 40 : 0;
            }
        }

        $dark = 0;
        for ($y = 0; $y < $size; $y++) {
            for ($x = 0; $x < $size; $x++) {
                $dark += (int) $grid[$y][$x];
                if ($x + 1 < $size && $y + 1 < $size
                    && $grid[$y][$x] === $grid[$y][$x + 1]
                    && $grid[$y][$x] === $grid[$y + 1][$x]
                    && $grid[$y][$x] === $grid[$y + 1][$x + 1]) {
                    $penalty += 3;
                }
            }
        }

        $total = $size * $size;

        return $penalty + 10 * max(0, intdiv(abs($dark * 20 - $total * 10) + $total - 1, $total) - 1);
    }
}
