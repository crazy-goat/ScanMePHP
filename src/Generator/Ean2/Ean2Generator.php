<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Generator\Ean2;

use CrazyGoat\ScanMePHP\Dimension;
use CrazyGoat\ScanMePHP\Generator\BackendInterface;
use CrazyGoat\ScanMePHP\Generator\BackendSelector;
use CrazyGoat\ScanMePHP\Generator\GeneratorCapabilities;
use CrazyGoat\ScanMePHP\Generator\GeneratorInterface;
use CrazyGoat\ScanMePHP\ModuleShape;
use CrazyGoat\ScanMePHP\Options\GeneratorOptionsInterface;
use CrazyGoat\ScanMePHP\Symbol;
use CrazyGoat\ScanMePHP\Symbology;

/**
 * EAN-2, the 2-digit add-on: the issue number of a magazine or periodical.
 *
 * Accepts exactly 2 digits. There is no check digit to supply, so
 * unlike the rest of the family there is nothing here to verify against — the
 * digits are the payload and the parity is derived from them.
 */
final readonly class Ean2Generator implements GeneratorInterface
{
    /** Well above the longest input of a fixed-length symbology. */
    private const int MAX_DATA_BYTES = 128;

    private BackendSelector $selector;

    public function __construct(?BackendSelector $selector = null)
    {
        $this->selector = $selector ?? new BackendSelector(new Backend\PhpBackend());
    }

    public function getCapabilities(): GeneratorCapabilities
    {
        return new GeneratorCapabilities(
            name: Symbology::Ean2->value,
            title: 'EAN-2',
            dimension: Dimension::Linear,
            moduleShape: ModuleShape::Square,
            aliases: ['ean-2'],
            dataDescription: 'exactly 2 digits, no check digit',
            errorCorrectionLevels: [],
            providesText: true,
            maxDataBytes: self::MAX_DATA_BYTES,
        );
    }

    public function canEncode(string $data, ?GeneratorOptionsInterface $options = null): bool
    {
        if (\strlen($data) > self::MAX_DATA_BYTES) {
            return false;
        }

        return preg_match('/^\d{' . Backend\PhpBackend::DIGITS . '}$/D', $data) === 1;
    }

    public function generate(string $data, ?GeneratorOptionsInterface $options = null): Symbol
    {
        $this->getCapabilities()->refuseTooLongData($data);

        return $this->selector->require($this->getCapabilities()->title)->encode($data, $options);
    }

    public function getActiveBackend(): ?BackendInterface
    {
        return $this->selector->select();
    }

    public function getBackendSelector(): BackendSelector
    {
        return $this->selector;
    }
}
