<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP;

use CrazyGoat\ScanMePHP\Exception\InvalidConfigurationException;

/**
 * The QR encoders' mutable working grid.
 *
 * @internal Not part of the public API: its packed-row and reserved-bitmap
 *           accessors exist for bitwise mask selection and are free to change
 *           with any optimisation pass. Public code receives a Symbol.
 */
class Matrix
{
    /**
     * Flat size*size module storage indexed as [y * size + x]; truthiness of
     * an element marks a dark module. Three representations share the same
     * read path (`(bool) $this->data[$i]`):
     *   - string of '0'/'1' — all encoders: one byte per module instead of a
     *                        16-byte zval per module;
     *   - bool[]           — `new Matrix()`, and after normalize();
     *   - int[] of 0/1     — accepted by the constructor.
     * set() and fastSet() write into a string in place. The raw and nested
     * accessors convert to bool[] first.
     *
     * @var array<int, bool|int>|string
     */
    private array|string $data;
    private int $version;
    /** @var int<1, max> */
    private int $size;
    /** @var bool[]|null Lazily computed reserved bitmap (flat) */
    private ?array $reserved = null;

    /** False while $data may still be a '0'/'1' string or hold 0/1 ints. */
    private bool $normalized;

    /** Cached toModuleString() result for array-backed data; reset on every write. */
    private ?string $moduleString = null;

    /**
     * @param array<int, bool|int>|null $data Prefilled flat module data (size*size
     *        entries, [y * size + x]); null allocates an all-light matrix.
     * @param bool $normalized Pass false when $data holds 0/1 ints instead of
     *        bools; the public raw getters then convert lazily on first use.
     * @throws InvalidConfigurationException for a version outside 1-40
     * @throws \InvalidArgumentException when $data does not hold size*size entries
     */
    public function __construct(int $version, ?array $data = null, bool $normalized = true)
    {
        $this->setVersion($version);

        if ($data !== null && \count($data) !== $this->size * $this->size) {
            throw new \InvalidArgumentException(sprintf(
                'Module data for version %d must hold %d entries, got %d',
                $version,
                $this->size * $this->size,
                \count($data)
            ));
        }

        if ($data !== null && !array_is_list($data)) {
            ksort($data); // toModuleString() reads in insertion order
        }

        $this->data = $data ?? array_fill(0, $this->size * $this->size, false);
        $this->normalized = $data === null || $normalized;
    }

    private function setVersion(int $version): void
    {
        if ($version < 1 || $version > 40) {
            throw InvalidConfigurationException::invalidMatrixVersion($version);
        }

        $this->version = $version;
        $this->size = 17 + ($version * 4);
    }

    /**
     * Build a matrix from one byte per module, '0' = light, '1' = dark,
     * ordered [y * size + x]. This is the zero-copy entry point for the
     * encoders: the string is stored as-is and only expanded to bool[] if a
     * caller asks for the raw or nested array, or applies a mask.
     *
     * @internal Used by the encoders.
     */
    public static function fromModuleString(int $version, string $modules): self
    {
        // Skips the constructor, which allocates or checks a module array that is not needed here.
        $matrix = (new \ReflectionClass(self::class))->newInstanceWithoutConstructor();
        $matrix->setVersion($version);
        if (\strlen($modules) !== $matrix->size * $matrix->size) {
            throw new \InvalidArgumentException(sprintf(
                'Module string for version %d must hold %d bytes, got %d',
                $version,
                $matrix->size * $matrix->size,
                \strlen($modules)
            ));
        }
        $matrix->data = $modules;
        $matrix->normalized = false;

        return $matrix;
    }

    /**
     * Ensure $data is strictly bool[] before exposing it as an array.
     * Renderers only go through toModuleString()/get() so they never pay this.
     *
     * @phpstan-assert array<int, bool> $this->data
     */
    private function normalize(): void
    {
        if ($this->normalized) {
            return;
        }
        if (\is_string($this->data)) {
            /** @var list<int> $ints */
            $ints = array_values((array) unpack('C*', strtr($this->data, '01', "\0\1")));
            $this->data = array_map(boolval(...), $ints);
        } else {
            $this->data = array_map(boolval(...), $this->data);
        }
        $this->normalized = true;
    }

    /**
     * One byte per module, '0' = light, '1' = dark, ordered [y * size + x].
     * This is the form the renderers consume: a row is a substr(), a glyph or
     * markup mapping is a strtr(), dark runs are a preg_match_all() — all C
     * loops instead of one method call per module. Free for matrices built by
     * the encoders; one pack()+strtr() pass (~5 µs at v10) for array data.
     */
    public function toModuleString(): string
    {
        if (\is_string($this->data)) {
            return $this->data;
        }
        // int[] of 0/1 implodes to '0'/'1' as-is (12 µs at
        // v10); bool[] needs pack() first, since false implodes to ''.
        $this->moduleString ??= $this->normalized
            ? strtr(pack('C*', ...$this->data), "\0\1", '01')
            : implode('', $this->data);

        return $this->moduleString;
    }

    /** @return int<1, max> */
    public function getSize(): int
    {
        return $this->size;
    }

    public function getVersion(): int
    {
        return $this->version;
    }

    public function get(int $x, int $y): bool
    {
        if ($x < 0 || $x >= $this->size || $y < 0 || $y >= $this->size) {
            return false;
        }
        return (bool) $this->data[$y * $this->size + $x];
    }

    public function set(int $x, int $y, bool $value): void
    {
        if ($x >= 0 && $x < $this->size && $y >= 0 && $y < $this->size) {
            if (\is_string($this->data)) {
                $this->data[$y * $this->size + $x] = $value ? '1' : '0';

                return;
            }
            $this->normalize();
            $this->moduleString = null;
            $this->data[$y * $this->size + $x] = $value;
        }
    }

    /**
     * Fast inline get — no bounds check. Caller must guarantee valid coords.
     */
    public function fastGet(int $x, int $y): bool
    {
        return (bool) $this->data[$y * $this->size + $x];
    }

    /**
     * Fast inline set — no bounds check. Caller must guarantee valid coords.
     * Writes into a module string in place; int[] data is normalized once.
     */
    public function fastSet(int $x, int $y, bool $value): void
    {
        if (\is_string($this->data)) {
            $this->data[$y * $this->size + $x] = $value ? '1' : '0';

            return;
        }
        if (!$this->normalized) {
            $this->normalize();
        }
        $this->moduleString = null;
        $this->data[$y * $this->size + $x] = $value;
    }

    /**
     * Get the raw flat data array. For high-performance iteration.
     *
     * @return list<bool>
     */
    public function getRawData(): array
    {
        $this->normalize();
        /** @var list<bool> $data */
        $data = $this->data;

        return $data;
    }

    /**
     * Set the raw flat data array. For high-performance bulk operations.
     * Each value is converted to bool.
     *
     * @param array<int, mixed> $data One value for each key [y * size + x], in any order
     */
    public function setRawData(array $data): void
    {
        if (!array_is_list($data)) {
            ksort($data); // toModuleString() reads in insertion order
        }
        $this->data = array_map(boolval(...), $data);
        $this->normalized = true;
        $this->moduleString = null;
    }

    /**
     * Replace all modules with a module string, in the format of fromModuleString().
     *
     * @internal Used by MatrixBuilder; the caller keeps the length.
     */
    public function setModuleString(string $modules): void
    {
        $this->data = $modules;
        $this->normalized = false;
        $this->moduleString = null;
    }

    /**
     * Pack internal data into int[] rows (one int per row, MSB = leftmost column).
     * Operates directly on internal $data — no COW copy.
     * @return int[]
     * @throws \LengthException when a row does not fit in one int (version 12 and above)
     */
    public function getPackedRows(): array
    {
        $this->assertPackable();
        $size = $this->size;
        $data = $this->data;
        $rows = [];
        for ($y = 0; $y < $size; $y++) {
            $val = 0;
            $rowOffset = $y * $size;
            for ($x = 0; $x < $size; $x++) {
                if ($data[$rowOffset + $x]) {
                    $val |= (1 << ($size - 1 - $x));
                }
            }
            $rows[$y] = $val;
        }
        return $rows;
    }

    /**
     * Pack internal data into int[] columns (one int per column, MSB = topmost row).
     * Operates directly on internal $data — no COW copy.
     * @return int[]
     * @throws \LengthException when a column does not fit in one int (version 12 and above)
     */
    public function getPackedCols(): array
    {
        $this->assertPackable();
        $size = $this->size;
        $data = $this->data;
        $cols = [];
        for ($x = 0; $x < $size; $x++) {
            $val = 0;
            for ($y = 0; $y < $size; $y++) {
                if ($data[$y * $size + $x]) {
                    $val |= (1 << ($size - 1 - $y));
                }
            }
            $cols[$x] = $val;
        }
        return $cols;
    }

    /**
     * Apply int-packed XOR mask rows directly to internal data — zero COW copy.
     * Each int in $xorRows has bits set where data modules should be flipped.
     * @param int[] $xorRows One int per row, MSB = leftmost column
     * @throws \LengthException when a row does not fit in one int (version 12 and above)
     */
    public function applyXorMask(array $xorRows): void
    {
        $this->assertPackable();
        $this->normalize();
        $this->moduleString = null;
        $size = $this->size;
        $sizeM1 = $size - 1;

        for ($y = 0; $y < $size; $y++) {
            $xorBits = $xorRows[$y];
            if ($xorBits === 0) {
                continue;
            }
            $rowOffset = $y * $size;
            for ($x = 0; $x < $size; $x++) {
                if (($xorBits >> ($sizeM1 - $x)) & 1) {
                    $this->data[$rowOffset + $x] = !$this->data[$rowOffset + $x];
                }
            }
        }
    }

    /**
     * A packed row or column uses one bit per module and must not reach the sign bit.
     */
    private function assertPackable(): void
    {
        if ($this->size > PHP_INT_SIZE * 8 - 1) {
            throw new \LengthException(sprintf(
                'Cannot pack a matrix of size %d into one int per line, the maximum is %d',
                $this->size,
                PHP_INT_SIZE * 8 - 1
            ));
        }
    }

    /**
     * Backward-compatible getData() — returns nested bool[][].
     * @return list<list<bool>>
     */
    public function getData(): array
    {
        $this->normalize();
        $result = [];
        $size = $this->size;
        for ($y = 0; $y < $size; $y++) {
            $offset = $y * $size;
            $row = [];
            for ($x = 0; $x < $size; $x++) {
                $row[] = $this->data[$offset + $x];
            }
            $result[] = $row;
        }
        return $result;
    }

    /**
     * Backward-compatible setData() — accepts nested bool[][]; other values are converted to bool.
     *
     * @throws \InvalidArgumentException when $data is not size rows of size modules
     *
     * @param array<mixed> $data
     */
    public function setData(array $data): void
    {
        $size = $this->size;
        $error = sprintf('Matrix data for version %d must hold %d rows of %d modules', $this->version, $size, $size);
        if (\count($data) !== $size) {
            throw new \InvalidArgumentException($error);
        }

        $flat = [];
        for ($y = 0; $y < $size; $y++) {
            $row = $data[$y] ?? null;
            if (!\is_array($row) || \count($row) !== $size) {
                throw new \InvalidArgumentException($error);
            }
            for ($x = 0; $x < $size; $x++) {
                $flat[] = (bool) ($row[$x] ?? throw new \InvalidArgumentException($error));
            }
        }
        $this->data = $flat;
        $this->normalized = true;
        $this->moduleString = null;
    }

    private const array ALIGNMENT_POSITIONS = [
        [],
        [],
        [6, 18],
        [6, 22],
        [6, 26],
        [6, 30],
        [6, 34],
        [6, 22, 38],
        [6, 24, 42],
        [6, 26, 46],
        [6, 28, 50],
        [6, 30, 54],
        [6, 32, 58],
        [6, 34, 62],
        [6, 26, 46, 66],
        [6, 26, 48, 70],
        [6, 26, 50, 74],
        [6, 30, 54, 78],
        [6, 30, 56, 82],
        [6, 30, 58, 86],
        [6, 34, 62, 90],
        [6, 28, 50, 72, 94],
        [6, 26, 50, 74, 98],
        [6, 30, 54, 78, 102],
        [6, 28, 54, 80, 106],
        [6, 32, 58, 84, 110],
        [6, 30, 58, 86, 114],
        [6, 34, 62, 90, 118],
        [6, 26, 50, 74, 98, 122],
        [6, 30, 54, 78, 102, 126],
        [6, 26, 52, 78, 104, 130],
        [6, 30, 56, 82, 108, 134],
        [6, 34, 60, 86, 112, 138],
        [6, 30, 58, 86, 114, 142],
        [6, 34, 62, 90, 118, 146],
        [6, 30, 54, 78, 102, 126, 150],
        [6, 24, 50, 76, 102, 128, 154],
        [6, 28, 54, 80, 106, 132, 158],
        [6, 32, 58, 84, 110, 136, 162],
        [6, 26, 54, 82, 110, 138, 166],
        [6, 30, 58, 86, 114, 142, 170],
    ];

    /**
     * Get pre-computed reserved bitmap. Computed once, cached.
     * @return bool[] Flat array — true means module is reserved (function pattern)
     */
    public function getReservedBitmap(): array
    {
        $this->reserved ??= $this->computeReservedBitmap();
        return $this->reserved;
    }

    /**
     * @return bool[]
     */
    private function computeReservedBitmap(): array
    {
        $size = $this->size;
        $version = $this->version;
        $reserved = array_fill(0, $size * $size, false);

        // Finder patterns + separators (top-left, top-right, bottom-left) — 9×9 regions
        for ($y = 0; $y < 9; $y++) {
            for ($x = 0; $x < 9; $x++) {
                $reserved[$y * $size + $x] = true; // top-left
            }
            for ($x = $size - 8; $x < $size; $x++) {
                $reserved[$y * $size + $x] = true; // top-right
            }
        }
        for ($y = $size - 8; $y < $size; $y++) {
            for ($x = 0; $x < 9; $x++) {
                $reserved[$y * $size + $x] = true; // bottom-left
            }
        }

        // Timing patterns (row 6 and column 6)
        for ($i = 8; $i < $size - 8; $i++) {
            $reserved[6 * $size + $i] = true; // horizontal
            $reserved[$i * $size + 6] = true; // vertical
        }

        // Dark module
        $reserved[(4 * $version + 9) * $size + 8] = true;

        // Format info areas
        // Already covered by the 9×9 finder regions above, but let's be explicit
        // for the edge cases that might not be covered:
        for ($i = 0; $i < 9; $i++) {
            $reserved[8 * $size + $i] = true;       // row 8, cols 0-8
            $reserved[$i * $size + 8] = true;        // col 8, rows 0-8
        }
        for ($i = $size - 8; $i < $size; $i++) {
            $reserved[8 * $size + $i] = true;        // row 8, right side
            $reserved[$i * $size + 8] = true;         // col 8, bottom side
        }

        // Version info (versions >= 7)
        if ($version >= 7) {
            for ($i = 0; $i < 6; $i++) {
                for ($j = $size - 11; $j < $size - 8; $j++) {
                    $reserved[$j * $size + $i] = true;  // bottom-left block
                    $reserved[$i * $size + $j] = true;   // top-right block
                }
            }
        }

        // Alignment patterns
        if ($version >= 2) {
            $positions = self::ALIGNMENT_POSITIONS[$version];
            $sizeM8 = $size - 8;
            foreach ($positions as $cy) {
                foreach ($positions as $cx) {
                    // Skip if overlaps finder pattern
                    if ($cx <= 8 && $cy <= 8) {
                        continue;
                    }
                    if ($cx >= $sizeM8 && $cy <= 8) {
                        continue;
                    }
                    if ($cx <= 8 && $cy >= $sizeM8) {
                        continue;
                    }

                    for ($dy = -2; $dy <= 2; $dy++) {
                        $rowOffset = ($cy + $dy) * $size;
                        for ($dx = -2; $dx <= 2; $dx++) {
                            $reserved[$rowOffset + $cx + $dx] = true;
                        }
                    }
                }
            }
        }

        return $reserved;
    }

    /**
     * Legacy isReserved — delegates to pre-computed bitmap.
     */
    public function isReserved(int $x, int $y): bool
    {
        $bitmap = $this->getReservedBitmap();
        if ($x < 0 || $x >= $this->size || $y < 0 || $y >= $this->size) {
            return false;
        }
        return $bitmap[$y * $this->size + $x];
    }

    public function clone(): self
    {
        // Always a plain Matrix, without a new module array and without __clone() of a subclass.
        $clone = (new \ReflectionClass(self::class))->newInstanceWithoutConstructor();
        $clone->version = $this->version;
        $clone->size = $this->size;
        $clone->data = $this->data;
        $clone->normalized = $this->normalized;
        $clone->moduleString = $this->moduleString;
        $clone->reserved = $this->reserved;

        return $clone;
    }
}
