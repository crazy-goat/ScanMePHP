<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Generator;

use CrazyGoat\ScanMePHP\Dimension;
use CrazyGoat\ScanMePHP\Exception\DataTooLargeException;
use CrazyGoat\ScanMePHP\ModuleShape;

/**
 * What a symbology generator produces and accepts.
 *
 * The registry publishes these so a caller — or a UI, or a test — can ask what
 * is installed and what each entry needs, without instantiating anything or
 * hardcoding a list. The renderer-facing half (dimension, module shape,
 * whether human-readable text comes with the symbol) is what Compatibility
 * matches against RendererCapabilities.
 */
final readonly class GeneratorCapabilities
{
    /**
     * Input limit of the linear symbologies, which have no capacity of their
     * own. It is a choice: SVG, HTML and the image renderers draw at most 100000
     * modules, and no linear symbology here puts this many bytes into that width.
     * The ASCII renderers have no such limit.
     */
    public const int MAX_LINEAR_DATA_BYTES = 40000;

    /**
     * @param string $name Canonical registration name, e.g. 'qrcode'
     * @param list<string> $aliases Additional names resolving to this generator
     * @param string $title Human-readable symbology name, e.g. 'QR Code'
     * @param string $dataDescription What this symbology accepts, for error
     *        messages and introspection — canEncode() is the real check
     * @param list<string> $errorCorrectionLevels Level names this symbology
     *        offers; empty for symbologies without error correction
     * @param bool $providesText Whether generated symbols carry a
     *        human-readable interpretation a renderer is expected to print
     * @param class-string|null $optionsClass The GeneratorOptionsInterface
     *        implementation this generator accepts, if it takes options
     * @param int|null $maxDataBytes Longest input this generator reads at all.
     *        It is checked before any encoding work and is never below what a
     *        symbol can hold, so it is not the capacity. Null means no limit.
     */
    public function __construct(
        public string $name,
        public string $title,
        public Dimension $dimension,
        public ModuleShape $moduleShape = ModuleShape::Square,
        public array $aliases = [],
        public string $dataDescription = '',
        public array $errorCorrectionLevels = [],
        public bool $providesText = false,
        public ?string $optionsClass = null,
        public ?int $maxDataBytes = null,
    ) {
        if ($this->name === '') {
            throw new \InvalidArgumentException('A generator must declare a non-empty name');
        }
    }

    /** Whether the input is short enough to be worth reading; see $maxDataBytes. */
    public function accepts(string $data): bool
    {
        return $this->maxDataBytes === null || \strlen($data) <= $this->maxDataBytes;
    }

    /** @throws DataTooLargeException when the input is longer than $maxDataBytes */
    public function refuseTooLongData(string $data): void
    {
        if (!$this->accepts($data)) {
            throw DataTooLargeException::inputTooLong(\strlen($data), (int) $this->maxDataBytes, $this->title);
        }
    }

    /**
     * Canonical name plus every alias.
     *
     * @return list<string>
     */
    public function allNames(): array
    {
        return [$this->name, ...$this->aliases];
    }

    public function hasErrorCorrection(): bool
    {
        return $this->errorCorrectionLevels !== [];
    }
}
