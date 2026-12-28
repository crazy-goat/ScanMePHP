<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Tests;

use CrazyGoat\ScanMePHP\FfiEncoder;
use CrazyGoat\ScanMePHP\Generator\BackendSelector;
use CrazyGoat\ScanMePHP\Generator\Qr\Backend\BitsetBackend;
use CrazyGoat\ScanMePHP\Generator\Qr\Backend\FfiBackend;
use CrazyGoat\ScanMePHP\Generator\Qr\QrGenerator;
use CrazyGoat\ScanMePHP\PlatformDetector;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class EnvironmentDetectionTest extends TestCase
{
    protected function setUp(): void
    {
        require __DIR__ . '/fixtures/detection-stubs.inc';
    }

    public function testEnvironmentIsDetectedOncePerProcess(): void
    {
        $this->generateWithFreshBackends();
        $fileChecks = DetectionProbes::$fileExists;
        $this->generateWithFreshBackends();
        $this->generateWithFreshBackends();

        $this->assertSame(1, DetectionProbes::$shellExec);
        $this->assertSame($fileChecks, DetectionProbes::$fileExists);
        $this->assertNull(FfiEncoder::resolveLibraryPath());
    }

    public function testLinuxVariantIsProbedOncePerProcess(): void
    {
        PlatformDetector::getLinuxVariant();
        PlatformDetector::getLinuxVariant();

        $this->assertSame(1, DetectionProbes::$shellExec);
    }

    public function testResolvedLibraryPathIsReused(): void
    {
        if (!\extension_loaded('ffi')) {
            $this->markTestSkipped('requires ext-ffi');
        }

        DetectionProbes::$libraryExists = true;
        // There is no real file to load, so hand FfiEncoder a ready handle for the
        // first candidate, the vendor binary.
        $vendorBinary = dirname((string) (new \ReflectionClass(FfiEncoder::class))->getFileName(), 2)
            . '/../../crazy-goat/scanmephp/ffi-binaries/' . PlatformDetector::getCurrentPlatformBinaryName();
        (new \ReflectionProperty(FfiEncoder::class, 'instances'))->setValue(null, [$vendorBinary => \FFI::cdef()]);
        $path = FfiEncoder::resolveLibraryPath();
        $fileChecks = DetectionProbes::$fileExists;

        $this->assertNotNull($path);
        $this->assertSame($path, FfiEncoder::resolveLibraryPath());
        $this->assertSame($fileChecks, DetectionProbes::$fileExists);
    }

    /** New backend objects each time, so only the process-wide cache can spare a probe. */
    private function generateWithFreshBackends(): void
    {
        // Without the native backend: it asks the real runtime for the
        // extension and would win before FFI is ever probed.
        (new QrGenerator(new BackendSelector(new FfiBackend(), new BitsetBackend())))
            ->generate('https://example.com');
    }
}
