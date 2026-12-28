<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Exception;

/** A download refused because no SHA-256 checksum is known for the binary. */
class ChecksumMissingException extends DownloadException
{
}
