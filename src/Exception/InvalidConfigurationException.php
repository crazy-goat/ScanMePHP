<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Exception;

use CrazyGoat\ScanMePHP\Encoding\Mode;
use Exception;

class InvalidConfigurationException extends Exception
{
    public static function unsupportedMode(string $encoder, Mode $mode): self
    {
        return new self(sprintf('%s encodes only Byte mode, got %s', $encoder, $mode->name));
    }

    public static function invalidVersion(int $version): self
    {
        return new self(sprintf(
            'QR version must be between 0 (auto) and 40, got %d',
            $version
        ));
    }

    public static function invalidMatrixVersion(int $version): self
    {
        return new self(sprintf(
            'QR version must be between 1 and 40, got %d',
            $version
        ));
    }

    public static function conflictingVersion(int $version, int $size): self
    {
        return new self(sprintf(
            'version (%d) and its deprecated alias size (%d) differ; pass only version',
            $version,
            $size
        ));
    }

    public static function invalidModuleSize(int $size): self
    {
        return new self(sprintf(
            'Module size must be greater than 0, got %d',
            $size
        ));
    }

    public static function invalidMargin(int $margin): self
    {
        return new self(sprintf(
            'Margin must be 0 or greater, got %d',
            $margin
        ));
    }

    public static function tooManyModules(int $maxModules): self
    {
        return new self(sprintf(
            'Output would be wider or taller than %d modules, reduce the margin',
            $maxModules
        ));
    }

    public static function imageTooLarge(int $maxWidth): self
    {
        return new self(sprintf(
            'Image would be wider or taller than %d pixels, reduce the module size or the margin',
            $maxWidth
        ));
    }
}
