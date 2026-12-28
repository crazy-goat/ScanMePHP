<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP;

use CrazyGoat\ScanMePHP\Encoding\Mode;
use CrazyGoat\ScanMePHP\Exception\FileWriteException;
use CrazyGoat\ScanMePHP\Exception\InvalidDataException;

class QRCode
{
    private readonly string $url;
    private readonly QRCodeConfig $config;
    private ?Matrix $matrix = null;
    private readonly EncoderInterface $encoder;

    /**
     * @param string $url Must pass filter_var() with FILTER_VALIDATE_URL.
     * @param EncoderInterface|null $encoder Null picks the fastest available one. A fixed
     *     QRCodeConfig::$version replaces any encoder other than Encoder with Encoder.
     *
     * @throws InvalidDataException when $url is empty or is not a URL
     */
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

    /**
     * @throws Exception\DataTooLargeException
     * @throws Exception\RenderException
     */
    public function render(): string
    {
        $matrix = $this->ensureMatrix();
        $renderOptions = $this->config->toRenderOptions();

        return $this->config->engine->render($matrix, $renderOptions);
    }

    /**
     * @throws Exception\DataTooLargeException
     * @throws Exception\RenderException
     * @throws FileWriteException
     */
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

    /**
     * @throws Exception\DataTooLargeException
     * @throws Exception\RenderException
     */
    public function getDataUri(): string
    {
        $content = $this->render();
        $base64 = base64_encode($content);
        $contentType = $this->config->engine->getContentType();

        return 'data:' . $contentType . ';base64,' . $base64;
    }

    /**
     * @throws Exception\DataTooLargeException
     * @throws Exception\RenderException
     */
    public function toBase64(): string
    {
        return base64_encode($this->render());
    }

    /**
     * Sends the Content-Type header and the output, then ends the script.
     *
     * @throws Exception\DataTooLargeException
     * @throws Exception\RenderException
     */
    public function toHttpResponse(): never
    {
        $content = $this->render();
        $contentType = $this->config->engine->getContentType();
        header('Content-Type: ' . $contentType);

        echo $content;
        exit;
    }

    /**
     * @throws Exception\DataTooLargeException
     */
    public function getMatrix(): Matrix
    {
        return $this->ensureMatrix();
    }

    /**
     * Encodes the data, but does not render it. Returns false for any \Exception from the encoder.
     */
    public function validate(): bool
    {
        try {
            $this->ensureMatrix();
            return true;
        } catch (\Exception) {
            return false;
        }
    }

    /**
     * @throws Exception\DataTooLargeException
     * @throws Exception\RenderException
     */
    public function __toString(): string
    {
        return $this->render();
    }

    /**
     * @param Mode|null $forcedMode Ignored: the result is for Byte mode.
     *
     * @throws Exception\DataTooLargeException
     */
    public static function getMinimumVersion(
        string $data,
        ErrorCorrectionLevel $level,
        ?Mode $forcedMode = null
    ): int {
        $encoder = new Encoder();
        return $encoder->getMinimumVersion($data, $level, $forcedMode);
    }
}
