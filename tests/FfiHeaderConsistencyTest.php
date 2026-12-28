<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Tests;

use PHPUnit\Framework\TestCase;

/**
 * FFI::cdef() reads a hand-written subset of the C header. A difference does not
 * fail cleanly: PHP reads the memory of the library with the wrong layout.
 */
class FfiHeaderConsistencyTest extends TestCase
{
    private const string STRUCT = '/typedef struct\{[^{}]*\}\w+;/';
    private const string PROTOTYPE = '/(?<=^|[;{}])[\w* ]+\([^()]*\);/';

    public function testFfiHeaderDeclaresOnlyStructsAndFunctions(): void
    {
        $header = $this->normalize('src/ffi/scanme_qr.h');

        self::assertNotEmpty($this->declarations(self::STRUCT, $header));
        self::assertNotEmpty($this->declarations(self::PROTOTYPE, $header));
        // Anything left over would not be compared with the C header at all.
        self::assertSame('', preg_replace([self::STRUCT, self::PROTOTYPE], '', $header));
    }

    public function testFfiHeaderMatchesTheCHeader(): void
    {
        $ffi = $this->normalize('src/ffi/scanme_qr.h');
        $c = $this->normalize('clib/include/scanme_qr.h');

        foreach ([self::STRUCT, self::PROTOTYPE] as $pattern) {
            foreach ($this->declarations($pattern, $ffi) as $declaration) {
                self::assertContains($declaration, $this->declarations($pattern, $c));
            }
        }
    }

    /**
     * @return list<string>
     */
    private function declarations(string $pattern, string $header): array
    {
        preg_match_all($pattern, $header, $matches);

        return $matches[0];
    }

    /**
     * Drops comments, preprocessor lines, the export macro and the spaces that
     * carry no meaning.
     */
    private function normalize(string $file): string
    {
        $header = (string) file_get_contents(dirname(__DIR__) . '/' . $file);
        $header = (string) preg_replace(
            ['#/\*.*?\*/#s', '#//[^\n]*#', '/^\s*#.*$/m', '/\bSCANME_QR_API\b/', '/extern "C" \{/', '/\s+/'],
            [' ', ' ', '', '', '', ' '],
            $header
        );

        return trim((string) preg_replace('/ ?([*(){};,]) ?/', '$1', $header));
    }
}
