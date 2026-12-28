<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Tests;

use CrazyGoat\ScanMePHP\Encoder;
use CrazyGoat\ScanMePHP\Encoding\Mode;
use CrazyGoat\ScanMePHP\ErrorCorrectionLevel;
use CrazyGoat\ScanMePHP\Exception\DataTooLargeException;
use CrazyGoat\ScanMePHP\Exception\InvalidConfigurationException;
use CrazyGoat\ScanMePHP\Exception\InvalidDataException;
use CrazyGoat\ScanMePHP\FfiEncoder;
use CrazyGoat\ScanMePHP\Matrix;
use CrazyGoat\ScanMePHP\NativeEncoder;
use CrazyGoat\ScanMePHP\Tests\Support\RequiresFfiLibrary;
use PHPUnit\Framework\TestCase;

class FfiEncoderTest extends TestCase
{
    use RequiresFfiLibrary;

    private string $libraryPath;

    protected function setUp(): void
    {
        $this->libraryPath = $this->requireFfiLibrary();
    }

    public function testEncodeReturnsMatrix(): void
    {
        $encoder = new FfiEncoder($this->libraryPath);
        $matrix = $encoder->encode('https://example.com', ErrorCorrectionLevel::Medium);

        $this->assertInstanceOf(Matrix::class, $matrix);
        $this->assertGreaterThan(0, $matrix->getSize());
        $this->assertGreaterThanOrEqual(1, $matrix->getVersion());
        $this->assertLessThanOrEqual(40, $matrix->getVersion());
    }

    public function testMatrixSizeMatchesVersion(): void
    {
        $encoder = new FfiEncoder($this->libraryPath);
        $matrix = $encoder->encode('https://example.com', ErrorCorrectionLevel::Medium);

        $expectedSize = 17 + 4 * $matrix->getVersion();
        $this->assertSame($expectedSize, $matrix->getSize());
    }

    public function testModulesAreBooleans(): void
    {
        $encoder = new FfiEncoder($this->libraryPath);
        $matrix = $encoder->encode('https://example.com', ErrorCorrectionLevel::Medium);
        $data = $matrix->getData();

        foreach ($data as $row) {
            foreach ($row as $module) {
                $this->assertContains($module, [true, false]);
            }
        }
    }

    public function testRejectsModesOtherThanByte(): void
    {
        $encoder = new FfiEncoder($this->libraryPath);

        $byte = $encoder->encode('123', ErrorCorrectionLevel::Low, 0, Mode::Byte);
        $this->assertSame(1, $byte->getVersion());

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('FfiEncoder encodes only Byte mode, got Numeric');
        $encoder->encode('123', ErrorCorrectionLevel::Low, 0, Mode::Numeric);
    }

    public function testHonoursRequestedVersion(): void
    {
        $encoder = new FfiEncoder($this->libraryPath);
        $matrix = $encoder->encode('HELLO', ErrorCorrectionLevel::Medium, 5);

        $this->assertSame(5, $matrix->getVersion());
        $this->assertSame(
            (new Encoder())->encode('HELLO', ErrorCorrectionLevel::Medium, 5)->getData(),
            $matrix->getData()
        );
    }

    public function testRejectsInvalidRequestedVersion(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        (new FfiEncoder($this->libraryPath))->encode('HELLO', ErrorCorrectionLevel::Medium, 41);
    }

    public function testRejectsRequestedVersionThatIsTooSmall(): void
    {
        $this->expectException(DataTooLargeException::class);
        (new FfiEncoder($this->libraryPath))->encode(str_repeat('a', 100), ErrorCorrectionLevel::Medium, 1);
    }

    public function testEncodeMatchesFastEncoder(): void
    {
        $fastEncoder = new \CrazyGoat\ScanMePHP\FastEncoder();
        $ffiEncoder = new FfiEncoder($this->libraryPath);

        $testCases = [
            ['https://example.com', ErrorCorrectionLevel::Medium],
            ['https://example.com', ErrorCorrectionLevel::Low],
            ['https://example.com', ErrorCorrectionLevel::High],
            ['https://example.com', ErrorCorrectionLevel::Quartile],
            ['https://scanmephp.example.com/very/long/url/path?query=value&other=123', ErrorCorrectionLevel::Medium],
            ['A', ErrorCorrectionLevel::Low],
            [str_repeat('X', 100), ErrorCorrectionLevel::Medium],
        ];

        foreach ($testCases as [$data, $ecl]) {
            $fastMatrix = $fastEncoder->encode($data, $ecl);
            $ffiMatrix = $ffiEncoder->encode($data, $ecl);

            $this->assertSame(
                $fastMatrix->getSize(),
                $ffiMatrix->getSize(),
                "Size mismatch for '$data' ECL={$ecl->name}"
            );
            $this->assertSame(
                $fastMatrix->getData(),
                $ffiMatrix->getData(),
                "Matrix data mismatch for '$data' ECL={$ecl->name}"
            );
        }
    }

    public function testEncodeEmptyThrows(): void
    {
        $encoder = new FfiEncoder($this->libraryPath);
        $this->expectException(InvalidDataException::class);
        $this->expectExceptionMessage('Data cannot be empty');
        $encoder->encode('', ErrorCorrectionLevel::Medium);
    }

    public function testLibraryNotFoundThrows(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/not found/');
        new FfiEncoder('/nonexistent/libscanme_qr.so');
    }

    public function testAllErrorCorrectionLevels(): void
    {
        $encoder = new FfiEncoder($this->libraryPath);
        $data = 'https://example.com';

        foreach (ErrorCorrectionLevel::cases() as $ecl) {
            $matrix = $encoder->encode($data, $ecl);
            $this->assertInstanceOf(Matrix::class, $matrix);
            $this->assertGreaterThan(0, $matrix->getSize());
        }
    }

    public function testMaxVersionV40(): void
    {
        $encoder = new FfiEncoder($this->libraryPath);
        $data = str_repeat('A', 2953);
        $matrix = $encoder->encode($data, ErrorCorrectionLevel::Low);

        $this->assertSame(40, $matrix->getVersion());
        $this->assertSame(177, $matrix->getSize());
        $this->assertCount(177, $matrix->getData());
        $this->assertCount(177, $matrix->getData()[0]);
    }

    public function testDeterministic(): void
    {
        $encoder = new FfiEncoder($this->libraryPath);
        $data = 'https://example.com';
        $ecl = ErrorCorrectionLevel::Medium;

        $m1 = $encoder->encode($data, $ecl);
        $m2 = $encoder->encode($data, $ecl);

        $this->assertSame($m1->getData(), $m2->getData());
    }

    /**
     * Regression guard: FfiEncoder used to call FFI::cdef() once per instance.
     *
     * PHP frees a cdef's type table together with its FFI object, so a process
     * that created and dropped many bindings to the same library could end up
     * reading a cdata field through a freed type and die with SIGBUS
     * (EXC_BAD_ACCESS in zend_ffi_cdata_read_field). It surfaced once the
     * facade was built per test, but any worker generating symbols in a
     * long-lived process would have hit it.
     *
     * Nothing can assert "did not crash" from inside the crashing process —
     * completing this loop is the assertion. The identity check pins the cause.
     */
    public function testTheFfiBindingIsSharedSoDroppedInstancesCannotDangle(): void
    {
        $binding = static function (FfiEncoder $encoder): object {
            $property = new \ReflectionProperty(FfiEncoder::class, 'ffi');

            return $property->getValue($encoder);
        };

        $first = new FfiEncoder($this->libraryPath);
        $this->assertSame(
            $binding($first),
            $binding(new FfiEncoder($this->libraryPath)),
            'two encoders for one library must share the binding'
        );

        for ($i = 0; $i < 60; $i++) {
            $encoder = new FfiEncoder($this->libraryPath);
            $matrix = $encoder->encode('https://example.com/' . $i, ErrorCorrectionLevel::Medium);
            $this->assertSame(25, $matrix->getSize());
            unset($encoder, $matrix);
        }

        // Still usable after 60 instances have come and gone.
        $this->assertSame(
            25,
            $first->encode('https://example.com', ErrorCorrectionLevel::Medium)->getSize()
        );
    }

    public function testLibraryVersion(): void
    {
        $encoder = new FfiEncoder($this->libraryPath);
        $version = $encoder->getLibraryVersion();

        $this->assertNotEmpty($version);
        $this->assertMatchesRegularExpression('/^\d+\.\d+\.\d+$/', $version);
    }

    public function testEncodersShareOneLibraryHandle(): void
    {
        // Each encoder used to build its own FFI and free it on destruction, which
        // left PHP's per-opcode field cache dangling and crashed the suite (#201,
        // #254; see FfiEncoder::$instances). The FFI is shared now.
        $ffi = new \ReflectionProperty(FfiEncoder::class, 'ffi');
        $first = new FfiEncoder($this->libraryPath);
        $second = new FfiEncoder($this->libraryPath);

        $this->assertSame($ffi->getValue($first), $ffi->getValue($second));
    }

    public function testEncodingStillWorksAfterAnEncoderIsFreed(): void
    {
        $encoder = new FfiEncoder($this->libraryPath);
        $expected = $encoder->encode('HELLO', ErrorCorrectionLevel::Medium)->getData();
        unset($encoder);

        $actual = (new FfiEncoder($this->libraryPath))->encode('HELLO', ErrorCorrectionLevel::Medium);

        $this->assertSame($expected, $actual->getData());
    }

    public function testTooMuchDataThrowsDataTooLarge(): void
    {
        foreach (ErrorCorrectionLevel::cases() as $level) {
            $data = str_repeat('a', 2954);
            $expected = DataTooLargeException::dataExceedsMaximumCapacity(2954, $level);

            try {
                (new FfiEncoder($this->libraryPath))->encode($data, $level);
                $this->fail('No exception for level ' . $level->name);
            } catch (DataTooLargeException $e) {
                $this->assertSame($expected->getMessage(), $e->getMessage());
            }
        }
    }

    public function testNativeEncoderThrowsDataTooLarge(): void
    {
        foreach (ErrorCorrectionLevel::cases() as $level) {
            $data = str_repeat('a', 2954);
            $expected = DataTooLargeException::dataExceedsMaximumCapacity(2954, $level);

            try {
                (new NativeEncoder())->encode($data, $level);
                $this->fail('No exception for level ' . $level->name);
            } catch (DataTooLargeException $e) {
                $this->assertSame($expected->getMessage(), $e->getMessage());
            }
        }
    }
}
