<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Exception;

use Exception;

class InvalidDataException extends Exception
{
    public static function emptyData(): self
    {
        return new self('Data cannot be empty');
    }

    /** @deprecated ScanMePHP does not throw this any more: QRCode accepts any non-empty data (#54). */
    public static function invalidUrl(string $url): self
    {
        return new self(sprintf('Invalid URL provided: "%s"', $url));
    }

    /** The message gives the length only: the data can be secret, binary or long. */
    public static function incompatibleMode(string $mode, string $data): self
    {
        return new self(sprintf(
            'Data of %d bytes is incompatible with forced encoding mode: %s',
            strlen($data),
            $mode
        ));
    }
}
