<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Tests;

use CrazyGoat\ScanMePHP\Exception\RenderException;
use CrazyGoat\ScanMePHP\Renderer\PngEncoder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

class PngEncoderFailureTest extends TestCase
{
    /**
     * zlib cannot be made to fail on demand, so a function of the same name in the
     * encoder's namespace returns false. A separate process keeps it away from other tests.
     */
    #[DataProvider('provideZlibFunctions')]
    #[RunInSeparateProcess]
    public function testZlibFailureThrowsRenderException(string $function): void
    {
        eval(sprintf(
            'namespace CrazyGoat\ScanMePHP\Renderer; function %s(mixed ...$arguments): bool { return false; }',
            $function
        ));

        $this->expectException(RenderException::class);
        $this->expectExceptionMessage($function . '() failed');

        (new PngEncoder())->encodeScanlines("\x00\x00", 8, 1);
    }

    /** @return iterable<string, array{string}> */
    public static function provideZlibFunctions(): iterable
    {
        yield 'deflate_init' => ['deflate_init'];
        yield 'deflate_add' => ['deflate_add'];
    }
}
