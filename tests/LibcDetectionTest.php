<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Tests;

use CrazyGoat\ScanMePHP\PlatformDetector;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/** The Linux libc detection on crafted input, so it runs on any host. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class LibcDetectionTest extends TestCase
{
    protected function setUp(): void
    {
        require __DIR__ . '/fixtures/detection-stubs.inc';
    }

    /** @return iterable<string, array{string|false|null, string}> */
    public static function lddOutputs(): iterable
    {
        yield 'glibc' => ['ldd (GNU libc) 2.39', 'glibc'];
        yield 'musl' => ["musl libc (x86_64)\nVersion 1.2.5", 'musl'];
        yield 'unknown' => ['sh: ldd: not found', 'glibc'];
        yield 'shell_exec() failed' => [false, 'glibc'];
        yield 'no output' => [null, 'glibc'];
    }

    #[DataProvider('lddOutputs')]
    public function testVariantFromLddOutput(string|false|null $output, string $variant): void
    {
        DetectionProbes::$lddOutput = $output;

        $this->assertSame($variant, PlatformDetector::getLinuxVariant());
    }

    /** @return iterable<string, array{string, string}> */
    public static function processMaps(): iterable
    {
        $line = static fn (string $path): string => "7f1c0000-7f1c1000 r-xp 00000000 00:2f 42    {$path}\n";

        yield 'glibc' => [$line('/usr/lib/x86_64-linux-gnu/libc.so.6'), 'glibc'];
        yield 'glibc before 2.34' => [$line('/lib/x86_64-linux-gnu/libc-2.31.so'), 'glibc'];
        yield 'musl loader' => [$line('/lib/ld-musl-aarch64.so.1'), 'musl'];
        yield 'musl libc name' => [$line('/lib/libc.musl-x86_64.so.1'), 'musl'];
        yield 'musl with a glibc shim' => [$line('/lib/libc.so.6') . $line('/lib/ld-musl-x86_64.so.1'), 'musl'];
    }

    #[DataProvider('processMaps')]
    public function testVariantFromTheMappedLibcStartsNoShell(string $maps, string $variant): void
    {
        DetectionProbes::$maps = $maps;
        DetectionProbes::$lddOutput = $variant === 'musl' ? 'ldd (GNU libc) 2.39' : 'musl libc';

        $this->assertSame($variant, PlatformDetector::getLinuxVariant());
        $this->assertSame(0, DetectionProbes::$shellExec);
    }

    public function testLddIsAskedWhenNoLibcIsMapped(): void
    {
        DetectionProbes::$maps = "00400000-00401000 r-xp 00000000 00:2f 42    /usr/local/bin/php\n";
        DetectionProbes::$lddOutput = 'musl libc (x86_64)';

        $this->assertSame('musl', PlatformDetector::getLinuxVariant());
        $this->assertSame(1, DetectionProbes::$shellExec);
    }

    public function testDisabledShellExecIsNotCalled(): void
    {
        DetectionProbes::$shellAvailable = false;

        $this->assertSame('glibc', PlatformDetector::getLinuxVariant());
        $this->assertSame(0, DetectionProbes::$shellExec);
    }
}
