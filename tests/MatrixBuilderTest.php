<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Tests;

use CrazyGoat\ScanMePHP\Encoding\MatrixBuilder;
use CrazyGoat\ScanMePHP\ErrorCorrectionLevel;
use CrazyGoat\ScanMePHP\Matrix;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Positions and bit strings come from ISO/IEC 18004 (Annexes C, D and E). */
final class MatrixBuilderTest extends TestCase
{
    /** @return iterable<string, array{int, list<int>}> version and alignment coordinates */
    public static function versionProvider(): iterable
    {
        yield 'v1' => [1, []];
        yield 'v2' => [2, [6, 18]];
        yield 'v7' => [7, [6, 22, 38]];
        yield 'v14' => [14, [6, 26, 46, 66]];
        yield 'v32' => [32, [6, 34, 60, 86, 112, 138]];
        yield 'v40' => [40, [6, 30, 58, 86, 114, 142, 170]];
    }

    /** @param list<int> $alignment */
    #[DataProvider('versionProvider')]
    public function testFunctionPatterns(int $version, array $alignment): void
    {
        $matrix = (new MatrixBuilder())->buildUnmasked($version, [], []);
        $size = 17 + 4 * $version;

        foreach ([[3, 3], [$size - 4, 3], [3, $size - 4]] as [$x, $y]) {
            // Includes the light separator, where it is inside the symbol.
            $this->assertRings($matrix, $x, $y, 4, [2, 4]);
        }

        for ($i = 8; $i < $size - 8; $i++) {
            $this->assertSame($i % 2 === 0, $matrix->get($i, 6), "horizontal timing at $i");
            $this->assertSame($i % 2 === 0, $matrix->get(6, $i), "vertical timing at $i");
        }

        $this->assertTrue($matrix->get(8, 4 * $version + 9), 'dark module');

        $last = $size - 7;
        foreach ($alignment as $x) {
            foreach ($alignment as $y) {
                if (!in_array([$x, $y], [[6, 6], [6, $last], [$last, 6]], true)) {
                    $this->assertRings($matrix, $x, $y, 2, [1]);
                }
            }
        }
    }

    /** @return iterable<string, array{int, string}> most significant bit first */
    public static function versionInfoProvider(): iterable
    {
        yield 'v7' => [7, '000111110010010100'];
        yield 'v40' => [40, '101000110001101001'];
    }

    #[DataProvider('versionInfoProvider')]
    public function testVersionInformation(int $version, string $bits): void
    {
        $matrix = (new MatrixBuilder())->buildUnmasked($version, [], []);
        $size = $matrix->getSize();
        $topRight = $bottomLeft = '';

        for ($i = 17; $i >= 0; $i--) {
            $topRight .= (int) $matrix->get($size - 11 + $i % 3, intdiv($i, 3));
            $bottomLeft .= (int) $matrix->get(intdiv($i, 3), $size - 11 + $i % 3);
        }

        $this->assertSame($bits, $topRight);
        $this->assertSame($bits, $bottomLeft);
    }

    /** @return iterable<string, array{ErrorCorrectionLevel, int, string}> most significant bit first */
    public static function formatInfoProvider(): iterable
    {
        yield 'L, mask 0' => [ErrorCorrectionLevel::Low, 0, '111011111000100'];
        yield 'M, mask 0' => [ErrorCorrectionLevel::Medium, 0, '101010000010010'];
        yield 'M, mask 5' => [ErrorCorrectionLevel::Medium, 5, '100000011001110'];
        yield 'Q, mask 0' => [ErrorCorrectionLevel::Quartile, 0, '011010101011111'];
        yield 'H, mask 0' => [ErrorCorrectionLevel::High, 0, '001011010001001'];
        yield 'H, mask 7' => [ErrorCorrectionLevel::High, 7, '000100000111011'];
    }

    #[DataProvider('formatInfoProvider')]
    public function testFormatInformation(ErrorCorrectionLevel $level, int $mask, string $bits): void
    {
        $matrix = new Matrix(1);
        (new MatrixBuilder())->applyMaskAndFormatInfo($matrix, $level, $mask);
        $size = $matrix->getSize();

        // [x, y] of bits 14 down to 0, in both copies.
        $first = [[0, 8], [1, 8], [2, 8], [3, 8], [4, 8], [5, 8], [7, 8], [8, 8], [8, 7], [8, 5], [8, 4], [8, 3], [8, 2], [8, 1], [8, 0]];
        $second = [];
        for ($y = $size - 1; $y >= $size - 7; $y--) {
            $second[] = [8, $y];
        }
        for ($x = $size - 8; $x < $size; $x++) {
            $second[] = [$x, 8];
        }

        foreach (['first' => $first, 'second' => $second] as $copy => $positions) {
            $actual = '';
            foreach ($positions as [$x, $y]) {
                $actual .= (int) $matrix->get($x, $y);
            }
            $this->assertSame($bits, $actual, "$copy copy");
        }
    }

    /**
     * Square rings around a center: the rings at the given distances are light,
     * all other modules are dark. Modules outside the symbol are skipped.
     *
     * @param list<int> $light
     */
    private function assertRings(Matrix $matrix, int $cx, int $cy, int $radius, array $light): void
    {
        $size = $matrix->getSize();
        for ($y = max(0, $cy - $radius); $y <= min($size - 1, $cy + $radius); $y++) {
            for ($x = max(0, $cx - $radius); $x <= min($size - 1, $cx + $radius); $x++) {
                $ring = max(abs($x - $cx), abs($y - $cy));
                $this->assertSame(!in_array($ring, $light, true), $matrix->get($x, $y), "module ($x, $y)");
            }
        }
    }
}
