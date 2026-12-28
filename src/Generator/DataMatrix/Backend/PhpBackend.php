<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Generator\DataMatrix\Backend;

use CrazyGoat\ScanMePHP\Generator\BackendInterface;
use CrazyGoat\ScanMePHP\Generator\DataMatrix\AsciiEncodation;
use CrazyGoat\ScanMePHP\Generator\DataMatrix\DataMatrixOptions;
use CrazyGoat\ScanMePHP\Generator\DataMatrix\SymbolBuilder;
use CrazyGoat\ScanMePHP\Options\GeneratorOptionsInterface;
use CrazyGoat\ScanMePHP\Symbol;
use CrazyGoat\ScanMePHP\Symbology;

/**
 * Data Matrix ECC200 in pure PHP.
 *
 * Reuses the shared GF(2^8) Reed–Solomon encoder, configured with ECC200's own
 * primitive polynomial and generator base — the arithmetic is the same as QR's,
 * the parameters are not.
 */
final readonly class PhpBackend implements BackendInterface
{
    private SymbolBuilder $builder;

    public function __construct(?SymbolBuilder $builder = null)
    {
        $this->builder = $builder ?? new SymbolBuilder();
    }

    public function getName(): string
    {
        return 'php';
    }

    public function isAvailable(): bool
    {
        return true;
    }

    public function getPriority(): int
    {
        return 100;
    }

    public function encode(string $data, ?GeneratorOptionsInterface $options = null): Symbol
    {
        return $this->builder->build(
            AsciiEncodation::encode($data),
            $options instanceof DataMatrixOptions ? $options : new DataMatrixOptions(),
            Symbology::DataMatrix->value,
        );
    }
}
