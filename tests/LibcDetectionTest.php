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

    public function testDisabledShellExecIsNotCalled(): void
    {
        DetectionProbes::$shellAvailable = false;

        $this->assertSame('glibc', PlatformDetector::getLinuxVariant());
        $this->assertSame(0, DetectionProbes::$shellExec);
    }
}
