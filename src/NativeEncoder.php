<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP;

/**
 * NativeEncoder - Hybrid implementation.
 */
if (extension_loaded('scanmeqr')) {
    // If the extension is loaded, extend the C class (NativeEncoderCore)
    // and implement the PHP interface.
    // This gives the speed of C and the type compatibility of PHP.
    final class NativeEncoder extends NativeEncoderCore implements EncoderInterface
    {
        /**
         * @throws Exception\InvalidDataException when $url is empty
         * @throws Exception\DataTooLargeException
         */
        public function encode(
            string $url,
            ErrorCorrectionLevel $errorCorrectionLevel,
        ): Matrix {
            if ($url === '') {
                throw Exception\InvalidDataException::emptyData();
            }

            // Delegate to NativeEncoderCore (defined in C)
            try {
                return parent::encodeMatrix($url, $errorCorrectionLevel);
            } catch (\Exception $e) {
                // The extension gives no reason. This throws DataTooLargeException, as the PHP encoder does.
                (new Encoder())->getMinimumVersion($url, $errorCorrectionLevel);
                throw $e;
            }
        }
    }
} else {
    // Fallback when the extension is not loaded
    final class NativeEncoder implements EncoderInterface
    {
        /**
         * @throws Exception\InvalidDataException when $url is empty
         * @throws Exception\DataTooLargeException
         * @throws \RuntimeException when no native library is available
         */
        public function encode(
            string $url,
            ErrorCorrectionLevel $errorCorrectionLevel,
        ): Matrix {
            $libraryPath = FfiEncoder::resolveLibraryPath()
                ?? throw new \RuntimeException(
                    'No native ScanMePHP library available: build the FFI library '
                    . '(cmake -S clib -B clib/build && cmake --build clib/build), '
                    . 'check that other users cannot write to it (see the PHP error log), '
                    . 'enable the ext-ffi extension and allow it with ffi.enable, '
                    . 'or install the scanmeqr PHP extension.'
                );

            return (new FfiEncoder($libraryPath))->encode($url, $errorCorrectionLevel);
        }
    }
}
