<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Encoding;

use CrazyGoat\ScanMePHP\ErrorCorrectionLevel;
use CrazyGoat\ScanMePHP\Matrix;

/**
 * @internal Part of the QR encoding pipeline.
 *
 * The penalty rules run on strings ('0' = light, '1' = dark) so that the work per
 * mask happens in PHP's C string functions instead of per-module PHP opcodes.
 */
class MaskSelector
{
    public function selectBestMask(Matrix $matrix, ErrorCorrectionLevel $ecl): int
    {
        $bestMask = 0;
        $bestScore = PHP_INT_MAX;
        $layers = $this->buildLayers($matrix);

        for ($mask = 0; $mask < 8; $mask++) {
            $score = $this->evaluatePenalty($layers, $matrix->getSize(), $mask, $ecl);
            if ($score < $bestScore) {
                $bestScore = $score;
                $bestMask = $mask;
            }
        }

        return $bestMask;
    }

    public function evaluateMask(Matrix $matrix, int $maskPattern, ErrorCorrectionLevel $ecl): int
    {
        return $this->evaluatePenalty($this->buildLayers($matrix), $matrix->getSize(), $maskPattern, $ecl);
    }

    /**
     * Everything that does not depend on the mask: the modules row by row and
     * column by column, and for both orders a string holding "\1" at every module
     * that a mask may flip.
     *
     * @return array{string, string, string, string}
     */
    private function buildLayers(Matrix $matrix): array
    {
        $size = $matrix->getSize();
        $reserved = $matrix->getReservedBitmap();
        $rows = $matrix->toModuleString();
        $columns = '';
        $freeRows = '';
        $freeColumns = '';

        for ($a = 0; $a < $size; $a++) {
            for ($b = 0; $b < $size; $b++) {
                $columns .= $rows[$b * $size + $a];
                $freeRows .= $reserved[$a * $size + $b] ? "\0" : "\1";
                $freeColumns .= $reserved[$b * $size + $a] ? "\0" : "\1";
            }
        }

        return [$rows, $columns, $freeRows, $freeColumns];
    }

    /**
     * @param array{string, string, string, string} $layers
     * @param int<1, max> $size
     */
    private function evaluatePenalty(array $layers, int $size, int $maskPattern, ErrorCorrectionLevel $ecl): int
    {
        [$rows, $columns, $freeRows, $freeColumns] = $layers;

        // XOR with "\1" turns '0' into '1' and back.
        $rows ^= self::buildPattern($size, $maskPattern, false) & $freeRows;
        $columns ^= self::buildPattern($size, $maskPattern, true) & $freeColumns;
        $this->applyFormatInfo($rows, $columns, $size, $ecl, $maskPattern);

        $lines = [...str_split($rows, $size), ...str_split($columns, $size)];

        // Rule 1: a run of length n >= 5 costs n - 2.
        $rest = (string) preg_replace('/0{5,}|1{5,}/', '', implode("\n", $lines), -1, $runs);
        $penalty = 2 * $size * $size + 2 * $size - 1 - strlen($rest) - 2 * $runs;

        $penalty += $this->finderPenalty($lines, $size);
        $penalty += $this->blockPenalty($rows, $size);

        // Rule 4: Dark/light balance (nayuki integer formula)
        $totalModules = $size * $size;
        $darkCount = substr_count($rows, '1');
        $k = intdiv(abs($darkCount * 20 - $totalModules * 10) + $totalModules - 1, $totalModules) - 1;

        return $penalty + max($k, 0) * 10;
    }

    /**
     * The mask condition for every module, "\1" where the module is inverted.
     * All eight conditions repeat every 12 modules in both directions.
     * With $transposed the string goes column by column, not row by row.
     *
     * This is the only PHP copy of the mask formulas.
     *
     * @internal Shared with MatrixBuilder and FastEncoder.
     */
    public static function buildPattern(int $size, int $maskPattern, bool $transposed): string
    {
        $tiles = [];
        for ($a = 0; $a < 12; $a++) {
            $tile = '';
            for ($b = 0; $b < 12; $b++) {
                [$x, $y] = $transposed ? [$a, $b] : [$b, $a];
                $condition = match ($maskPattern) {
                    0 => ($x + $y) % 2 === 0,
                    1 => $y % 2 === 0,
                    2 => $x % 3 === 0,
                    3 => ($x + $y) % 3 === 0,
                    4 => (intdiv($y, 2) + intdiv($x, 3)) % 2 === 0,
                    5 => ($x * $y) % 2 + ($x * $y) % 3 === 0,
                    6 => (($x * $y) % 2 + ($x * $y) % 3) % 2 === 0,
                    7 => ((($x + $y) % 2) + ($x * $y) % 3) % 2 === 0,
                    default => false,
                };
                $tile .= $condition ? "\1" : "\0";
            }
            $tiles[] = substr(str_repeat($tile, intdiv($size, 12) + 1), 0, $size);
        }

        $pattern = '';
        for ($a = 0; $a < $size; $a++) {
            $pattern .= $tiles[$a % 12];
        }

        return $pattern;
    }

    private function applyFormatInfo(string &$rows, string &$columns, int $size, ErrorCorrectionLevel $ecl, int $maskPattern): void
    {
        $formatBits = $this->computeFormatBits($ecl, $maskPattern);

        // [x, y] of format bits 0-14, in both copies.
        $first = [
            [8, 0], [8, 1], [8, 2], [8, 3], [8, 4], [8, 5], [8, 7], [8, 8],
            [7, 8], [5, 8], [4, 8], [3, 8], [2, 8], [1, 8], [0, 8],
        ];

        foreach ($first as $i => [$x, $y]) {
            $bit = (($formatBits >> $i) & 1) === 1 ? '1' : '0';
            $second = $i < 8 ? [$size - 1 - $i, 8] : [8, $size - 15 + $i];

            foreach ([[$x, $y], $second] as [$column, $row]) {
                $rows[$row * $size + $column] = $bit;
                $columns[$column * $size + $row] = $bit;
            }
        }
    }

    /**
     * Rule 3: 40 points for every 1:1:3:1:1 pattern with four light units on one
     * side and one on the other. The symbol border counts as light.
     *
     * @param list<string> $lines all rows and all columns
     */
    private function finderPenalty(array $lines, int $size): int
    {
        // Wide enough for the widest light run a pattern can ask for, and for no
        // pattern to span two lines.
        $border = str_repeat('0', 4 * intdiv($size, 7));
        $penalty = 0;
        $cores = [];

        // One line at a time: the matches of all lines at once take about 1 MB at version 40.
        foreach ($lines as $line) {
            $text = $border . $line . $border;

            // The middle of a pattern is a run of exactly 3n dark modules.
            preg_match_all('/(?<=0)(?:111)++(?=0)/', $text, $matches, PREG_OFFSET_CAPTURE);
            $length = strlen($text);

            foreach ($matches[0] as [$middle, $at]) {
                $n = intdiv(strlen($middle), 3);
                // The light units around the core also make its outer dark runs exact.
                $core = $cores[$n] ??= str_repeat('0', $n) . str_repeat('1', $n) . str_repeat('0', $n)
                    . $middle . str_repeat('0', $n) . str_repeat('1', $n) . str_repeat('0', $n);
                $start = $at - 3 * $n;
                $end = $start + strlen($core);

                if ($start < 0 || $end > $length || substr_compare($text, $core, $start, strlen($core)) !== 0) {
                    continue;
                }
                // Four light units on a side: the one in the core and three more.
                if ($start >= 3 * $n && strspn($text, '0', $start - 3 * $n, 3 * $n) === 3 * $n) {
                    $penalty += 40;
                }
                if (strspn($text, '0', $end, 3 * $n) === 3 * $n) {
                    $penalty += 40;
                }
            }
        }

        return $penalty;
    }

    /**
     * Rule 2: 3 points for every 2x2 block of one color.
     */
    private function blockPenalty(string $rows, int $size): int
    {
        // A zero byte means "same color as the neighbour".
        $right = $rows ^ substr($rows, 1);
        $below = $rows ^ substr($rows, $size);
        // The last column has no right neighbour.
        $edge = str_repeat(str_repeat("\0", $size - 1) . "\1", $size - 1);
        $blocks = substr($below | substr($below, 1) | $right, 0, strlen($edge)) | $edge;

        return 3 * substr_count($blocks, "\0");
    }

    private function computeFormatBits(ErrorCorrectionLevel $ecl, int $maskPattern): int
    {
        $eccBits = match ($ecl) {
            ErrorCorrectionLevel::Low => 0b01,
            ErrorCorrectionLevel::Medium => 0b00,
            ErrorCorrectionLevel::Quartile => 0b11,
            ErrorCorrectionLevel::High => 0b10,
        };

        $data = ($eccBits << 3) | $maskPattern;
        $format = $data << 10;

        for ($i = 14; $i >= 10; $i--) {
            if (($format >> $i) & 1) {
                $format ^= 0x537 << ($i - 10);
            }
        }

        return (($data << 10) | $format) ^ 0x5412;
    }
}
