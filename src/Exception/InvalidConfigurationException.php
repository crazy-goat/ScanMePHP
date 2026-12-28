<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Exception;

use Exception;

class InvalidConfigurationException extends Exception
{
    public static function invalidModuleSize(int $size): self
    {
        return new self(sprintf(
            'Module size must be greater than 0, got %d',
            $size
        ));
    }

    public static function imageTooLarge(int $maxWidth): self
    {
        return new self(sprintf(
            'Image would be wider than %d pixels, reduce the module size or the margin',
            $maxWidth
        ));
    }
}
