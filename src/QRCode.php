<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP;

use CrazyGoat\ScanMePHP\Encoding\Mode;
use CrazyGoat\ScanMePHP\Exception\DataTooLargeException;
use CrazyGoat\ScanMePHP\Exception\FileWriteException;
use CrazyGoat\ScanMePHP\Exception\InvalidDataException;

class QRCode
{
    private readonly string $url;
    private readonly QRCodeConfig $config;
    private ?Matrix $matrix = null;
    private ?string $output = null;
    private readonly EncoderInterface $encoder;

    public function __construct(string $url, ?QRCodeConfig $config = null, ?EncoderInterface $encoder = null)
    {
        $this->validateUrl($url);
        $this->url = $url;
        $this->config = $config ?? new QRCodeConfig();
        $this->encoder = $encoder ?? $this->createDefaultEncoder();
    }

    private function createDefaultEncoder(): EncoderInterface
    {
        // Try NativeEncoder (PHP extension) first - fastest option
        if (extension_loaded('scanmeqr') && class_exists('CrazyGoat\\ScanMePHP\\NativeEncoder')) {
            return new NativeEncoder();
        }

        // Try FFI encoder: vendor binary first, then local build (single source
        // of truth in FfiEncoder::resolveLibraryPath()).
        $ffiLibrary = FfiEncoder::resolveLibraryPath();
        if ($ffiLibrary !== null) {
            return new FfiEncoder($ffiLibrary);
        }

        // Use FastEncoder on 64-bit PHP
        if (\PHP_INT_SIZE >= 8) {
            return new FastEncoder();
        }

        // Final fallback to portable Encoder
        return new Encoder();
    }

    private function validateUrl(string $url): void
    {
        // `empty()` is wrong here: in PHP empty("0") is true, so the non-empty
        // payload "0" would be reported as empty data instead of failing URL
        // validation below (#75). Compare explicitly.
        if ($url === '') {
            throw InvalidDataException::emptyData();
        }

        // Basic URL validation
        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            throw InvalidDataException::invalidUrl($url);
        }
    }

    private function ensureMatrix(): Matrix
    {
        if (!$this->matrix instanceof \CrazyGoat\ScanMePHP\Matrix) {
            $encoder = $this->encoder;

            // Only Encoder honours a fixed version. The other encoders would ignore it.
            if ($this->config->version !== 0 && !$encoder instanceof Encoder) {
                $encoder = new Encoder();
            }

            if ($encoder instanceof Encoder) {
                $this->matrix = $encoder->encode(
                    $this->url,
                    $this->config->errorCorrectionLevel,
                    $this->config->version
                );
            } else {
                $this->matrix = $encoder->encode(
                    $this->url,
                    $this->config->errorCorrectionLevel,
                );
            }
        }

        return $this->matrix;
    }

    public function render(): string
    {
        // The URL and the config cannot change, so the first output stays valid.
        return $this->output ??= $this->config->engine->render(
            $this->ensureMatrix(),
            $this->config->toRenderOptions()
        );
    }

    public function saveToFile(string $path): void
    {
        $directory = dirname($path);
        if (!is_dir($directory) || !is_writable($directory)) {
            throw FileWriteException::directoryNotWritable($directory);
        }

        $content = $this->render();
        $result = file_put_contents($path, $content, LOCK_EX);

        if ($result === false) {
            throw FileWriteException::cannotWriteToFile($path);
        }
    }

    public function getDataUri(): string
    {
        $content = $this->render();
        $base64 = base64_encode($content);
        $contentType = $this->config->engine->getContentType();

        return 'data:' . $contentType . ';base64,' . $base64;
    }

    public function toBase64(): string
    {
        return base64_encode($this->render());
    }

    public function toHttpResponse(): never
    {
        $content = $this->render();
        $contentType = $this->config->engine->getContentType();
        header('Content-Type: ' . $contentType);

        echo $content;
        exit;
    }

    public function getMatrix(): Matrix
    {
        return $this->ensureMatrix();
    }

    /**
     * False means that the data does not fit or is invalid. Any other failure, for example a
     * broken native backend, is not an answer about the data, so it is not caught.
     *
     * @throws \Throwable when the encoder fails for another reason, such as \FFI\Exception
     */
    public function validate(): bool
    {
        try {
            $this->ensureMatrix();
            return true;
        } catch (DataTooLargeException | InvalidDataException) {
            return false;
        }
    }

    public function __toString(): string
    {
        return $this->render();
    }

    public static function getMinimumVersion(
        string $data,
        ErrorCorrectionLevel $level,
        ?Mode $forcedMode = null
    ): int {
        $encoder = new Encoder();
        return $encoder->getMinimumVersion($data, $level, $forcedMode);
    }
}
