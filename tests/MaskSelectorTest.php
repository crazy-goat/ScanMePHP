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

            $expected[] = array_sum($this->penalties($masked->getData()));
            $actual[] = $selector->evaluateMask($matrix, $mask, $level);
        }

        $this->assertSame($expected, $actual);
        $this->assertSame(array_search(min($expected), $expected, true), $selector->selectBestMask($matrix, $level));
    }

    /**
     * Grids counted by hand, so that the plain version above is not only
     * compared with the code under test.
     *
     * @return iterable<string, array{list<string>, array<int, int>}>
     */
    public static function handCountedProvider(): iterable
    {
        yield 'checkerboard' => [['101010', '010101', '101010', '010101', '101010', '010101'], [0, 0, 0, 0]];
        yield 'all light' => [array_fill(0, 5, '00000'), [30, 48, 0, 90]];
        yield 'all dark' => [array_fill(0, 6, '111111'), [48, 75, 0, 90]];

        $light = array_fill(0, 10, '00000000000');
        yield 'finder pattern, light on both sides' => [['10111010000', ...$light], [2 => 80]];
        yield 'finder pattern, light on one side' => [['10111010001', ...$light], [2 => 40]];

        yield '63 dark modules of 100' => [
            [...array_fill(0, 6, '1111111111'), '1110000000', ...array_fill(0, 3, '0000000000')],
            [3 => 20],
        ];
    }

    /**
     * @param list<string> $rows
     * @param array<int, int> $expected points by rule, counted from 0
     */
    #[DataProvider('handCountedProvider')]
    public function testPlainRulesOnHandCountedGrids(array $rows, array $expected): void
    {
        $grid = array_map(
            static fn (string $row): array => array_map(static fn (string $module): bool => $module === '1', str_split($row)),
            $rows
        );

        $this->assertSame($expected, array_intersect_key($this->penalties($grid), $expected));
    }

    /**
     * @param list<list<bool>> $grid
     *
     * @return array{int, int, int, int} points of rules 1 to 4
     */
    private function penalties(array $grid): array
    {
        $size = count($grid);
        $lines = $grid;
        for ($x = 0; $x < $size; $x++) {
            $lines[] = array_column($grid, $x);
        }

        $runPoints = $blockPoints = $finderPoints = 0;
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
                $runPoints += $length >= 5 ? $length - 2 : 0;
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
                $finderPoints += $before >= 4 * $n && $after >= $n ? 40 : 0;
                $finderPoints += $after >= 4 * $n && $before >= $n ? 40 : 0;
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
                    $blockPoints += 3;
                }
            }
        }

        $total = $size * $size;

        $balancePoints = 10 * max(0, intdiv(abs($dark * 20 - $total * 10) + $total - 1, $total) - 1);

        return [$runPoints, $blockPoints, $finderPoints, $balancePoints];
    }
}
