<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Tests;

use CrazyGoat\ScanMePHP\Encoder;
use CrazyGoat\ScanMePHP\Encoding\ReedSolomon;
use CrazyGoat\ScanMePHP\Encoding\ReedSolomon256;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ReedSolomonTest extends TestCase
{
    public function testTotalDataCodewordsMatchEncoderTableForEveryVersionAndLevel(): void
    {
        $reedSolomon = new ReedSolomon();
        $totalCodewords = (new \ReflectionClassConstant(Encoder::class, 'TOTAL_CODEWORDS'))->getValue();
        $this->assertIsArray($totalCodewords);

        for ($version = 1; $version <= 40; $version++) {
            for ($level = 0; $level < 4; $level++) {
                $this->assertSame(
                    $totalCodewords[$version] - $reedSolomon->getEccCount($version, $level),
                    $reedSolomon->getTotalDataCodewords($version, $level),
                    "version $version, level $level"
                );
            }
        }
    }

    /** @return iterable<string, array{string, string}> */
    public static function eccVectorProvider(): iterable
    {
        // ISO/IEC 18004, Annex I: "01234567" in a 1-M symbol.
        yield 'ISO 18004' => ['10200c566180ec11ec11ec11ec11ec11', 'a524d4c1ed36c7872c55'];
        // thonky.com QR code tutorial: "HELLO WORLD" in a 1-M symbol.
        yield 'HELLO WORLD' => ['205b0b78d172dc4d4340ec11ec11ec11', 'c4232777ebd7e7e25d17'];
    }

    #[DataProvider('eccVectorProvider')]
    public function testEncodeMatchesPublishedVectors(string $data, string $ecc): void
    {
        $codewords = array_values((array) unpack('C*', (string) hex2bin($data)));
        $actual = (new ReedSolomon())->encode($codewords, strlen($ecc) >> 1);

        $this->assertSame($ecc, bin2hex(pack('C*', ...$actual)));
    }

    /**
     * A Reed-Solomon codeword polynomial is zero at alpha^0 ... alpha^(n-1) in
     * GF(256) with the QR polynomial 0x11D. The arithmetic here is independent
     * of the encoder's log tables.
     */
    public function testCodewordsAreDivisibleByTheGeneratorForEveryEccLength(): void
    {
        $reedSolomon = new ReedSolomon();
        $data = range(0, 255, 7);

        foreach ([7, 10, 13, 15, 16, 17, 18, 20, 22, 24, 26, 28, 30] as $eccCount) {
            $codeword = [...$data, ...$reedSolomon->encode($data, $eccCount)];
            $root = 1;

            for ($i = 0; $i < $eccCount; $i++) {
                $value = 0;
                foreach ($codeword as $coefficient) {
                    $value = $this->multiply($value, $root) ^ $coefficient;
                }
                $this->assertSame(0, $value, "$eccCount ECC codewords, root alpha^$i");
                $root = $this->multiply($root, 2);
            }
        }
    }

    /** Version 5-Q has two blocks of 15 data codewords and two of 16, with 18 ECC codewords each. */
    public function testInterleavingTakesOneCodewordOfEveryBlockInTurn(): void
    {
        $reedSolomon = new ReedSolomon();
        $blocks = [range(0, 14), range(15, 29), range(30, 45), range(46, 61)];
        $expected = [];

        for ($i = 0; $i < 15; $i++) {
            array_push($expected, $i, 15 + $i, 30 + $i, 46 + $i);
        }
        array_push($expected, 45, 61);

        $ecc = array_map(static fn (array $block): array => $reedSolomon->encode($block, 18), $blocks);
        for ($i = 0; $i < 18; $i++) {
            array_push($expected, ...array_column($ecc, $i));
        }

        $this->assertSame($expected, $reedSolomon->encodeWithInterleaving(range(0, 61), 5, 2));
    }

    public function testFactorTablesAreSharedByAllInstances(): void
    {
        (new ReedSolomon())->encode([1, 2, 3], 7);

        $shared = (new \ReflectionProperty(ReedSolomon256::class, 'shared'))->getValue();

        $this->assertIsArray($shared);
        $this->assertSame(ReedSolomon256::forQr(), ReedSolomon256::forQr());
        $this->assertContains(ReedSolomon256::forQr(), $shared);
    }

    private function multiply(int $a, int $b): int
    {
        $product = 0;
        for ($i = 7; $i >= 0; $i--) {
            $product = ($product << 1) ^ (($product >> 7) * 0x11D);
            $product ^= (($b >> $i) & 1) * $a;
        }

        return $product;
    }

    public function testTotalDataCodewordsRejectsInvalidVersion(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new ReedSolomon())->getTotalDataCodewords(41, 0);
    }
}
