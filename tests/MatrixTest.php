<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Tests;

use CrazyGoat\ScanMePHP\Exception\InvalidConfigurationException;
use CrazyGoat\ScanMePHP\Matrix;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Covers the three module representations Matrix accepts (bool[], 0/1 int[],
 * '0'/'1' string) and that they behave identically through the public API.
 */
final class MatrixTest extends TestCase
{
    /** @return array{Matrix, Matrix, Matrix, list<bool>} */
    private function equivalentMatrices(): array
    {
        $size = 21;
        $bools = [];
        $string = '';
        for ($i = 0; $i < $size * $size; $i++) {
            $dark = ($i * 7 + ($i >> 3)) % 3 === 0;
            $bools[] = $dark;
            $string .= $dark ? '1' : '0';
        }
        $ints = array_map(intval(...), $bools);

        return [
            new Matrix(1, $bools),
            new Matrix(1, $ints, normalized: false),
            Matrix::fromModuleString(1, $string),
            $bools,
        ];
    }

    public function testStringBackedMatrixReadsLikeBoolArray(): void
    {
        [$fromBools, $fromInts, $fromString, $bools] = $this->equivalentMatrices();
        $size = $fromBools->getSize();

        for ($y = 0; $y < $size; $y++) {
            for ($x = 0; $x < $size; $x++) {
                $expected = $bools[$y * $size + $x];
                $this->assertSame($expected, $fromString->get($x, $y), "get($x,$y)");
                $this->assertSame($expected, $fromString->fastGet($x, $y), "fastGet($x,$y)");
                $this->assertSame($expected, $fromInts->fastGet($x, $y), "int fastGet($x,$y)");
            }
        }

        $this->assertFalse($fromString->get(-1, 0));
        $this->assertFalse($fromString->get(0, $size));
    }

    public function testRawAndNestedGettersNormalizeToBools(): void
    {
        [$fromBools, $fromInts, $fromString, $bools] = $this->equivalentMatrices();

        $this->assertSame($bools, $fromString->getRawData());
        $this->assertSame($bools, $fromInts->getRawData());
        $this->assertSame($fromBools->getData(), $fromString->getData());
        $this->assertSame($fromBools->getPackedRows(), $fromString->getPackedRows());
        $this->assertSame($fromBools->getPackedCols(), $fromString->getPackedCols());
    }

    public function testWritesToStringBackedMatrixArePersisted(): void
    {
        [, , $matrix, $bools] = $this->equivalentMatrices();

        $before = $matrix->get(10, 10);
        $matrix->set(10, 10, !$before);
        $this->assertSame(!$before, $matrix->get(10, 10));

        $matrix->fastSet(3, 4, true);
        $this->assertTrue($matrix->fastGet(3, 4));
        $matrix->fastSet(3, 4, false);
        $this->assertFalse($matrix->fastGet(3, 4));

        $expected = $bools;
        $expected[10 * 21 + 10] = !$before;
        $expected[4 * 21 + 3] = false;
        $this->assertSame($expected, $matrix->getRawData());
    }

    public function testApplyXorMaskOnStringBackedMatrix(): void
    {
        [$fromBools, , $fromString] = $this->equivalentMatrices();
        $size = $fromBools->getSize();
        $xorRows = array_fill(0, $size, (1 << $size) - 1); // flip everything

        $fromBools->applyXorMask($xorRows);
        $fromString->applyXorMask($xorRows);

        $this->assertSame($fromBools->getRawData(), $fromString->getRawData());
    }

    public function testPackedRowsAndColsHoldEveryModuleUpToSize61(): void
    {
        $matrix = new Matrix(11);
        $matrix->set(0, 0, true);

        $this->assertSame(1 << 60, $matrix->getPackedRows()[0]);
        $this->assertSame(1 << 60, $matrix->getPackedCols()[0]);

        $xorRows = array_fill(0, 61, 0);
        $xorRows[0] = 1 << 60;
        $matrix->applyXorMask($xorRows);
        $this->assertFalse($matrix->get(0, 0));
    }

    /** @return iterable<string, array{int, string}> */
    public static function oversizedPackingCalls(): iterable
    {
        foreach ([12, 40] as $version) {
            foreach (['getPackedRows', 'getPackedCols', 'applyXorMask'] as $method) {
                yield "v$version $method" => [$version, $method];
            }
        }
    }

    #[DataProvider('oversizedPackingCalls')]
    public function testPackedMethodsRejectSizesThatDoNotFitOneInt(int $version, string $method): void
    {
        $matrix = new Matrix($version);
        $arguments = $method === 'applyXorMask' ? [array_fill(0, $matrix->getSize(), -1)] : [];

        try {
            $matrix->{$method}(...$arguments);
            $this->fail("$method() must throw for version $version");
        } catch (\LengthException $e) {
            $this->assertStringContainsString((string) $matrix->getSize(), $e->getMessage());
        }

        $this->assertStringNotContainsString('1', $matrix->toModuleString(), 'matrix must stay untouched');
    }

    public function testCloneKeepsStringRepresentationIndependent(): void
    {
        [, , $matrix] = $this->equivalentMatrices();
        $clone = $matrix->clone();

        $clone->set(0, 0, !$matrix->get(0, 0));

        $this->assertNotSame($matrix->get(0, 0), $clone->get(0, 0));
        $this->assertSame($matrix->getPackedRows()[1], $clone->getPackedRows()[1]);
    }

    #[TestWith([1, 21])]
    #[TestWith([40, 177])]
    public function testConstructorAcceptsVersionAtRangeLimit(int $version, int $size): void
    {
        $this->assertSame($size, (new Matrix($version))->getSize());
    }

    #[TestWith([-1])]
    #[TestWith([0])]
    #[TestWith([41])]
    public function testConstructorRejectsVersionOutOfRange(int $version): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage(sprintf('QR version must be between 1 and 40, got %d', $version));

        new Matrix($version);
    }

    #[TestWith([0])]
    #[TestWith([440])]
    #[TestWith([442])]
    public function testConstructorRejectsDataOfTheWrongLength(int $length): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(sprintf('Module data for version 1 must hold 441 entries, got %d', $length));

        new Matrix(1, array_fill(0, $length, false));
    }

    /** @return iterable<string, array{array<mixed>}> */
    public static function wrongGrids(): iterable
    {
        $row = array_fill(0, 21, true);

        yield 'too few rows' => [array_fill(0, 20, $row)];
        yield 'too many rows' => [array_fill(0, 22, $row)];
        yield 'short row' => [[...array_fill(0, 20, $row), array_fill(0, 20, true)]];
        yield 'long row' => [[...array_fill(0, 20, $row), array_fill(0, 22, true)]];
        yield 'row that is not an array' => [[...array_fill(0, 20, $row), true]];
        yield 'rows with other keys' => [array_fill(1, 21, $row)];
        yield 'columns with other keys' => [array_fill(0, 21, array_fill(1, 21, true))];
    }

    /** @param array<mixed> $data */
    #[DataProvider('wrongGrids')]
    public function testSetDataRejectsAWrongGridAndKeepsTheMatrix(array $data): void
    {
        $matrix = Matrix::fromModuleString(1, str_repeat('0', 441));

        try {
            $matrix->setData($data);
            self::fail('setData() accepted a wrong grid');
        } catch (\InvalidArgumentException $e) {
            self::assertSame('Matrix data for version 1 must hold 21 rows of 21 modules', $e->getMessage());
        }

        self::assertSame(str_repeat('0', 441), $matrix->toModuleString());
    }

    public function testSetDataAndSetRawDataConvertValuesToBool(): void
    {
        $row = array_merge([1, 'a', 0, '', '0'], array_fill(0, 16, false));
        $nested = new Matrix(1);
        $nested->setData(array_fill(0, 21, $row));
        $raw = new Matrix(1);
        $raw->setRawData(array_merge(...array_fill(0, 21, $row)));

        $expected = array_merge([true, true, false, false, false], array_fill(0, 16, false));
        foreach ([$nested, $raw] as $matrix) {
            self::assertSame($expected, $matrix->getData()[0]);
            self::assertSame(array_merge(...array_fill(0, 21, $expected)), $matrix->getRawData());
            self::assertSame(str_repeat('11' . str_repeat('0', 19), 21), $matrix->toModuleString());
        }
    }

    public function testRawDataKeepsItsKeysInAnyInsertionOrder(): void
    {
        $data = [];
        for ($x = 0; $x < 21; $x++) {
            for ($y = 0; $y < 21; $y++) {
                $data[$y * 21 + $x] = $x === 3 && $y === 0;
            }
        }
        $set = new Matrix(1);
        $set->setRawData($data);

        foreach ([$set, new Matrix(1, $data)] as $matrix) {
            self::assertTrue($matrix->get(3, 0));
            self::assertTrue($matrix->getRawData()[3]);
            self::assertFalse($matrix->getRawData()[3 * 21]);
            self::assertSame(3, strpos($matrix->toModuleString(), '1'));
        }
    }

    public function testCloneOfASubclassIsAPlainMatrix(): void
    {
        $matrix = new class (1) extends Matrix {
            public function __clone()
            {
                throw new \LogicException('clone() must not run __clone() of a subclass');
            }
        };
        $matrix->set(3, 4, true);

        $clone = $matrix->clone();
        $clone->set(5, 6, true);

        self::assertSame(Matrix::class, $clone::class);
        self::assertTrue($clone->get(3, 4));
        self::assertFalse($matrix->get(5, 6));
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function everyVersion(): iterable
    {
        foreach (range(1, 40) as $version) {
            yield "v$version" => [$version];
        }
    }

    #[DataProvider('everyVersion')]
    public function testSizeFollowsTheVersion(int $version): void
    {
        $matrix = new Matrix($version);

        $this->assertSame($version, $matrix->getVersion());
        $this->assertSame(17 + 4 * $version, $matrix->getSize());
    }

    public function testSetAndGetUseTheSameCoordinates(): void
    {
        $matrix = new Matrix(1);
        $matrix->set(5, 2, true);

        $this->assertTrue($matrix->get(5, 2));
        $this->assertFalse($matrix->get(2, 5));
        $this->assertTrue($matrix->getData()[2][5]);
    }

    public function testSetOutOfRangeIsIgnored(): void
    {
        $matrix = new Matrix(1);

        // (21, 0) and (-1, 1) would hit other modules through the flat index.
        foreach ([[21, 0], [-1, 1], [0, -1], [0, 21]] as [$x, $y]) {
            $matrix->set($x, $y, true);

            $this->assertFalse($matrix->get($x, $y), "get($x,$y)");
            $this->assertFalse($matrix->isReserved($x, $y), "isReserved($x,$y)");
        }

        $this->assertSame(str_repeat('0', 21 * 21), $matrix->toModuleString());
    }

    #[TestWith([1])]
    #[TestWith([11])]
    public function testPackedRowsMatchGetData(int $version): void
    {
        $matrix = $this->randomMatrix($version);

        $expected = array_map(
            static fn (array $row): int => (int) bindec(implode('', array_map(intval(...), $row))),
            $matrix->getData()
        );

        $this->assertSame($expected, $matrix->getPackedRows());
    }

    public function testApplyingTheSameXorMaskTwiceRestoresTheMatrix(): void
    {
        $matrix = $this->randomMatrix(2);
        $before = $matrix->toModuleString();
        $xorRows = [];
        for ($y = 0; $y < $matrix->getSize(); $y++) {
            $xorRows[] = 0x1555555 & ((1 << $matrix->getSize()) - 1);
        }

        $matrix->applyXorMask($xorRows);
        $this->assertNotSame($before, $matrix->toModuleString());
        $matrix->applyXorMask($xorRows);
        $this->assertSame($before, $matrix->toModuleString());
    }

    private function randomMatrix(int $version): Matrix
    {
        $randomizer = new Randomizer(new Mt19937($version));
        $size = 17 + 4 * $version;
        $modules = [];
        for ($i = 0; $i < $size * $size; $i++) {
            $modules[] = $randomizer->getInt(0, 1) === 1;
        }

        return new Matrix($version, $modules);
    }

    public function testFromModuleStringRejectsWrongLength(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Matrix::fromModuleString(1, str_repeat('0', 21 * 21 - 1));
    }

    public function testToModuleStringIsSharedByAllRepresentationsAndTracksWrites(): void
    {
        [$fromBools, $fromInts, $fromString] = $this->equivalentMatrices();
        $expected = $fromString->toModuleString();

        $this->assertSame($expected, $fromBools->toModuleString());
        $this->assertSame($expected, $fromInts->toModuleString());
        $this->assertSame($fromBools->getSize() ** 2, \strlen($expected));

        foreach ([$fromBools, $fromInts, $fromString] as $matrix) {
            $matrix->set(3, 2, !$matrix->get(3, 2));
            $this->assertSame(!(bool) $expected[2 * $matrix->getSize() + 3], $matrix->get(3, 2));
            $this->assertSame(
                implode('', array_map(intval(...), $matrix->getRawData())),
                $matrix->toModuleString(),
                'cache must be invalidated by set()'
            );
        }

        $clone = $fromBools->clone();
        $clone->fastSet(0, 0, !$clone->fastGet(0, 0));
        $this->assertNotSame($fromBools->toModuleString(), $clone->toModuleString());
        $this->assertNotSame($fromBools->toModuleString()[0], $clone->toModuleString()[0]);
    }
}
