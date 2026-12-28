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

    /**
     * @param string $url any non-empty data: a URL, text, WiFi settings, a vCard or binary bytes
     *
     * @param EncoderInterface|null $encoder Null picks the fastest available one. A fixed
     *     QRCodeConfig::$version replaces any encoder other than Encoder with Encoder.
     *
     * @throws InvalidDataException when $url is empty
     */
    public function __construct(string $url, ?QRCodeConfig $config = null, ?EncoderInterface $encoder = null)
    {
        // `empty()` is wrong here: in PHP empty("0") is true, so the non-empty
        // payload "0" would be rejected (#75). Compare explicitly.
        if ($url === '') {
            throw InvalidDataException::emptyData();
        }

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

    private function ensureMatrix(): Matrix
    {
        if (!$this->matrix instanceof \CrazyGoat\ScanMePHP\Matrix) {
            $encoder = $this->encoder;

            // The interface has no version argument, so a fixed version goes to Encoder.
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
     * @throws DataTooLargeException
     * @throws Exception\RenderException when the renderer cannot draw with these options
     * @throws Exception\InvalidConfigurationException when the image would be too large
     */
    public function render(): string
    {
        // The URL and the config cannot change, so the first output stays valid.
        return $this->output ??= $this->config->engine->render(
            $this->ensureMatrix(),
            $this->config->toRenderOptions()
        );
    }

    /**
     * @throws DataTooLargeException
     * @throws Exception\RenderException when the renderer cannot draw with these options
     * @throws Exception\InvalidConfigurationException when the image would be too large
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
     * @throws DataTooLargeException
     * @throws Exception\RenderException when the renderer cannot draw with these options
     * @throws Exception\InvalidConfigurationException when the image would be too large
     */
    public function getDataUri(): string
    {
        $content = $this->render();
        $base64 = base64_encode($content);
        $contentType = $this->config->engine->getContentType();

        return 'data:' . $contentType . ';base64,' . $base64;
    }

    /**
     * @throws DataTooLargeException
     * @throws Exception\RenderException when the renderer cannot draw with these options
     * @throws Exception\InvalidConfigurationException when the image would be too large
     */
    public function toBase64(): string
    {
        return base64_encode($this->render());
    }

    /**
     * Sends the Content-Type header and the output, then ends the script.
     *
     * @throws DataTooLargeException
     * @throws Exception\RenderException when the renderer cannot draw with these options
     * @throws Exception\InvalidConfigurationException when the image would be too large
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
     * @throws DataTooLargeException
     */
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

    /**
     * @throws DataTooLargeException
     * @throws Exception\RenderException when the renderer cannot draw with these options
     * @throws Exception\InvalidConfigurationException when the image would be too large
     */
    public function __toString(): string
    {
        return $this->render();
    }

    /**
     * @param Mode|null $forcedMode Null means Byte mode.
     *
     * @throws InvalidDataException when $data has characters that $forcedMode cannot encode
     * @throws DataTooLargeException when $data does not fit in version 40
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
