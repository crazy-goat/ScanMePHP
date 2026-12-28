<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Tests;

use CrazyGoat\ScanMePHP\Defaults;
use CrazyGoat\ScanMePHP\Encoding\MaxiCode\Mode;
use CrazyGoat\ScanMePHP\ErrorCorrectionLevel;
use CrazyGoat\ScanMePHP\Exception\DataTooLargeException;
use CrazyGoat\ScanMePHP\Generator\Aztec\AztecOptions;
use CrazyGoat\ScanMePHP\Generator\MaxiCode\MaxiCodeOptions;
use CrazyGoat\ScanMePHP\Generator\MicroQr\MicroQrOptions;
use CrazyGoat\ScanMePHP\Generator\Pdf417\Pdf417Options;
use CrazyGoat\ScanMePHP\Generator\Qr\QrOptions;
use CrazyGoat\ScanMePHP\Generator\Rmqr\RmqrOptions;
use CrazyGoat\ScanMePHP\Options\GeneratorOptionsInterface;
use CrazyGoat\ScanMePHP\Scanme;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Every generator refuses long input before it starts to work on it (#362). */
class DataLimitTest extends TestCase
{
    public function testEveryGeneratorRefusesVeryLongDataAtOnce(): void
    {
        $registry = Defaults::registry();
        $scanme = new Scanme($registry);
        $inputs = [];
        foreach (['A', '1', "\x80", '(10)A'] as $unit) {
            $inputs[] = str_repeat($unit, intdiv(200000, \strlen($unit)));
        }

        foreach ($registry->generatorNames() as $name) {
            $generator = $registry->getGenerator($name);
            self::assertNotNull($generator->getCapabilities()->maxDataBytes, $name);

            foreach ($inputs as $data) {
                $start = hrtime(true);
                self::assertFalse($generator->canEncode($data), $name);
                foreach ([
                    static fn (): \CrazyGoat\ScanMePHP\Symbol => $scanme->generate($data, $name),
                    static fn (): \CrazyGoat\ScanMePHP\Symbol => $generator->generate($data),
                ] as $call) {
                    try {
                        $call();
                        self::fail($name . ' accepted 200000 bytes');
                    } catch (DataTooLargeException $e) {
                        self::assertStringContainsString('too long for', $e->getMessage(), $name);
                    }
                }
                self::assertLessThan(0.1, (hrtime(true) - $start) / 1e9, $name);
            }
        }
    }

    public function testTheLimitAllowsTheDigitCapacityOfPdf417(): void
    {
        $generator = Defaults::registry()->getGenerator('pdf417');
        $symbol = $generator->generate(str_repeat('1', 2710), new Pdf417Options(errorCorrectionLevel: 0, columns: 29));

        self::assertSame('pdf417', $symbol->getMetadataValue('symbology'));
    }

    /**
     * The most data that the symbology holds, or for a linear symbology the most
     * that a renderer can draw.
     *
     * @return iterable<string, array{string, string, ?GeneratorOptionsInterface}>
     */
    public static function largestProvider(): iterable
    {
        $low = ErrorCorrectionLevel::Low;

        yield 'qrcode' => ['qrcode', str_repeat('a', 2953), new QrOptions(errorCorrection: $low)];
        yield 'micro-qr' => ['micro-qr', str_repeat('1', 35), new MicroQrOptions(errorCorrection: $low)];
        yield 'rmqr' => ['rmqr', str_repeat('1', 361), new RmqrOptions(errorCorrection: ErrorCorrectionLevel::Medium)];
        yield 'maxicode' => ['maxicode', str_repeat('1', 138), new MaxiCodeOptions(mode: Mode::Standard)];
        yield 'aztec' => ['aztec', str_repeat('1', 3832), new AztecOptions(errorCorrectionPercent: 0)];
        yield 'data-matrix' => ['data-matrix', str_repeat('1', 3116), null];
        // canEncode() stops at 1108 bytes; the test below covers the direct call.
        yield 'pdf417' => ['pdf417', str_repeat('1', 1108), new Pdf417Options(errorCorrectionLevel: 0)];
        yield 'gs1-data-matrix' => ['gs1-data-matrix', str_repeat('(10)1', 519), null];
        yield 'gs1-qr' => ['gs1-qr', str_repeat('(10)1', 738), new QrOptions(errorCorrection: $low)];
        yield 'databar-expanded' => ['databar-expanded', '(01)09501101530003(10)' . str_repeat('1', 20), null];
        // 18000 digits in code set C are just under 100000 modules.
        yield 'code128' => ['code128', str_repeat('1', 18000), null];
        yield 'code93' => ['code93', str_repeat('1', 11000), null];
        yield 'code39' => ['code39', str_repeat('1', 7600), null];
        yield 'codabar' => ['codabar', str_repeat('1', 9000), null];
        yield 'itf' => ['itf', str_repeat('1', 14000), null];
        yield 'gs1-128' => ['gs1-128', str_repeat('(10)1', 3000), null];
    }

    #[DataProvider('largestProvider')]
    public function testTheLimitDoesNotRefuseDataThatFits(
        string $name,
        string $data,
        ?GeneratorOptionsInterface $options
    ): void {
        $scanme = Scanme::create();
        $arguments = $options instanceof \CrazyGoat\ScanMePHP\Options\GeneratorOptionsInterface ? [$options] : [];

        self::assertSame($name, $scanme->generate($data, $name, ...$arguments)->getMetadataValue('symbology'));
    }
}
