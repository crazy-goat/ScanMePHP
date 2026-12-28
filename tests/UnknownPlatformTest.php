<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Tests;

use CrazyGoat\ScanMePHP\FfiEncoder;
use CrazyGoat\ScanMePHP\Scanme;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/** A platform without prebuilt binaries (#350). */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class UnknownPlatformTest extends TestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function unknownPlatforms(): iterable
    {
        yield 'processor' => ['Linux', 'riscv64'];
        yield 'system' => ['BSD', 'amd64'];
    }

    #[DataProvider('unknownPlatforms')]
    public function testQrCodeFallsBackToThePhpEncoder(string $osFamily, string $machine): void
    {
        $this->fakePlatform($osFamily, $machine);

        $this->assertNotSame('', Scanme::create()->render('x', 'qrcode', 'svg'));
        $this->assertNull(FfiEncoder::resolveLibraryPath());
    }

    #[DataProvider('unknownPlatforms')]
    public function testLocalBuildIsStillUsed(string $osFamily, string $machine): void
    {
        if (!\extension_loaded('ffi')) {
            $this->markTestSkipped('requires ext-ffi');
        }

        $this->fakePlatform($osFamily, $machine);
        DetectionProbes::$libraryExists = true;
        // There is no real file to load, so hand FfiEncoder a ready handle for the local build
        $localBuild = FfiEncoder::localBuildPath();
        (new \ReflectionProperty(FfiEncoder::class, 'instances'))->setValue(null, [$localBuild => \FFI::cdef()]);

        $this->assertSame($localBuild, FfiEncoder::resolveLibraryPath());
    }

    private function fakePlatform(string $osFamily, string $machine): void
    {
        DetectionProbes::$osFamily = $osFamily;
        DetectionProbes::$machine = $machine;
        require __DIR__ . '/fixtures/detection-stubs.inc';
    }
}
