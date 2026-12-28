<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Exception;

use Exception;

class InvalidConfigurationException extends Exception
{
    public static function invalidVersion(int $version): self
    {
        return new self(sprintf(
            'QR version must be between 0 (auto) and 40, got %d',
            $version
        ));
    }

    public static function invalidModuleSize(int $size): self
    {
        return new self(sprintf(
            'Module size must be greater than 0, got %d',
            $size
        ));
    }
}
