<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Exception;

use CrazyGoat\ScanMePHP\ErrorCorrectionLevel;
use Exception;

class DataTooLargeException extends Exception
{
    public static function dataExceedsMaximumCapacity(
        int $dataLength,
        ErrorCorrectionLevel $level
    ): self {
        return new self(sprintf(
            'Data length (%d bytes) exceeds maximum capacity for error correction level %s even at version 40',
            $dataLength,
            $level->name
        ));
    }

    /**
     * For a caller that knows the capacity of the symbol, not the version and the
     * correction level.
     */
    public static function forSymbolSize(
        int $needed,
        int $capacity,
        string $symbolSize,
        string $unit = 'codewords'
    ): self {
        return new self(sprintf(
            'Data needs %d %s but %s holds %d',
            $needed,
            $unit,
            $symbolSize,
            $capacity
        ));
    }

    public static function dataDoesNotFitInVersion(
        int $dataLength,
        int $requestedVersion,
        ErrorCorrectionLevel $level,
        int $minimumRequiredVersion
    ): self {
        return new self(sprintf(
            'Data length (%d bytes) does not fit in version %d with error correction level %s. Minimum required version: %d',
            $dataLength,
            $requestedVersion,
            $level->name,
            $minimumRequiredVersion
        ));
    }
}
