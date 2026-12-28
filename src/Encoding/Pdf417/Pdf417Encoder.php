<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Encoding\Pdf417;

use CrazyGoat\ScanMePHP\Exception\DataTooLargeException;

/**
 * PDF417 end to end: payload in, module rows out.
 *
 * The one decision worth explaining is the shape. A PDF417 symbol's proportions
 * are not determined by its contents: any grid with enough cells will hold the
 * codewords, and the leftovers become pad codewords. So the column count is a
 * preference, in the same way an Aztec symbol's size is, and it is a caller
 * option with a default rather than something derived and asserted. What *is*
 * determined, once the columns and the error correction level are fixed, is the
 * number of rows — the fewest that hold the data — and everything downstream of
 * that is exact.
 *
 * The error correction level is likewise a request. ISO/IEC 15438 recommends
 * one by data size and {@see Specs::recommendedLevel()} implements the
 * recommendation, but the standard's own table runs out past 863 data
 * codewords, and a caller printing on a label that will be scuffed has better
 * information than a table does.
 */
final readonly class Pdf417Encoder
{
    /** Data columns when the caller does not say; see chooseColumns(). */
    public const int DEFAULT_COLUMNS = 6;

    private HighLevelEncoder $highLevel;

    private ReedSolomonGf929 $reedSolomon;

    public function __construct()
    {
        $this->highLevel = new HighLevelEncoder();
        $this->reedSolomon = new ReedSolomonGf929();
    }

    /**
     * @param int|null $level Error correction level 0 to 8, or null for the
     *        level ISO/IEC 15438 recommends for this much data
     * @param int|null $columns Data columns, 1 to 30, or null for the default
     * @param int|null $rows The fewest rows to use; the symbol grows past this
     *        if the data needs it. Null lets the data decide entirely.
     * @return array{
     *     matrix: list<list<bool>>,
     *     rows: int,
     *     columns: int,
     *     level: int,
     *     dataCodewords: int,
     *     padCodewords: int,
     * }
     */
    public function encode(string $data, ?int $level = null, ?int $columns = null, ?int $rows = null): array
    {
        $codewords = $this->highLevel->encode($data);
        [$level, $columns, $rowsNeeded] = $this->shape(\count($codewords), $level, $columns, $rows);
        $checkWords = Specs::checkCodewords($level);
        $needed = \count($codewords) + 1 + $checkWords;

        $pads = $rowsNeeded * $columns - $needed;
        $region = [$rowsNeeded * $columns - $checkWords, ...$codewords, ...array_fill(0, $pads, HighLevelEncoder::LATCH_TEXT)];
        $stream = [...$region, ...$this->reedSolomon->encode($region, $checkWords)];

        return [
            'matrix' => (new Layout($rowsNeeded, $columns, $level))->build($stream),
            'rows' => $rowsNeeded,
            'columns' => $columns,
            'level' => $level,
            'dataCodewords' => \count($codewords) + 1,
            'padCodewords' => $pads,
        ];
    }

    /** Whether encode() takes $data with the same level, columns and rows. */
    public function canEncode(string $data, ?int $level = null, ?int $columns = null, ?int $rows = null): bool
    {
        if (\strlen($data) > self::MAX_PAYLOAD_BYTES) {
            return false;
        }

        try {
            $this->shape(\count($this->highLevel->encode($data)), $level, $columns, $rows);
        } catch (DataTooLargeException) {
            return false;
        }

        return true;
    }

    /**
     * No payload past this fits: digits are the densest compaction, and 924 of the 928
     * codewords hold at most 2710 of them.
     */
    private const int MAX_PAYLOAD_BYTES = 2710;

    /**
     * @param int $dataWords Codewords of the payload, without the length descriptor
     * @return array{int, int, int} error correction level, columns and rows
     * @throws DataTooLargeException when the symbol cannot have so many codewords
     */
    private function shape(int $dataWords, ?int $level, ?int $columns, ?int $rows): array
    {
        $level ??= Specs::recommendedLevel($dataWords + 1);
        $needed = $dataWords + 1 + Specs::checkCodewords($level);
        $columns ??= $this->chooseColumns($needed, $rows);
        $rowsNeeded = $this->rowsFor($needed, $columns, $rows);

        if (!$this->isValidShape($rowsNeeded, $columns)) {
            throw DataTooLargeException::forSymbolSize(
                $needed,
                min(Specs::MAX_CODEWORDS, Specs::MAX_ROWS * $columns),
                sprintf('%d columns at error correction level %d', $columns, $level),
            );
        }

        return [$level, $columns, $rowsNeeded];
    }

    private function rowsFor(int $needed, int $columns, ?int $rows): int
    {
        return max(Specs::MIN_ROWS, $rows ?? Specs::MIN_ROWS, (int) ceil($needed / $columns));
    }

    private function isValidShape(int $rows, int $columns): bool
    {
        return $rows <= Specs::MAX_ROWS && $rows * $columns <= Specs::MAX_CODEWORDS;
    }

    /**
     * The column count for a symbol nobody has specified a shape for.
     *
     * Six is the shape most PDF417 in the wild takes: wide enough that the
     * fixed overhead — start pattern, two row indicators, stop pattern, which
     * cost the width of four data columns in every single row — is a minority
     * of the symbol, and narrow enough to stay printable on a label. A symbol
     * with one data column spends four fifths of its area on structure.
     *
     * The choice narrows for data too small to fill six columns, so that a short
     * payload does not come out as one very wide row, and widens for data that
     * six columns cannot hold.
     */
    private function chooseColumns(int $codewords, ?int $rows): int
    {
        $columns = max(1, min(self::DEFAULT_COLUMNS, (int) ceil($codewords / Specs::MIN_ROWS)));

        while (
            $columns < Specs::MAX_COLUMNS
            && !$this->isValidShape($this->rowsFor($codewords, $columns, $rows), $columns)
        ) {
            $columns++;
        }

        return $columns;
    }
}
