<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Tests\Support;

/**
 * Runs tools/decode.py (zxing-cpp), an independent decoder.
 *
 * SCANME_DECODER_PYTHON overrides the interpreter. SCANME_REQUIRE_DECODER=1
 * (CI) turns a missing decoder into a failure, see DecoderRoundTripTest.
 */
final class Decoder
{
    /** null until probed, false when no interpreter can decode */
    private static string|false|null $python = null;

    public static function isAvailable(): bool
    {
        return self::python() !== false;
    }

    public static function unavailableReason(): string
    {
        return 'zxing-cpp decoder unavailable; run `composer decoders:install` '
            . '(or set SCANME_DECODER_PYTHON to an interpreter that has zxing-cpp and pillow)';
    }

    /** @return list<array{format: string, bytes: list<int>, valid: bool}> */
    public static function decode(string $png): array
    {
        $python = self::python();
        if ($python === false) {
            throw new \RuntimeException(self::unavailableReason());
        }

        $file = tempnam(sys_get_temp_dir(), 'scanme-rt-');
        file_put_contents($file, $png);

        try {
            $command = sprintf(
                '%s %s %s 2>&1',
                escapeshellarg($python),
                escapeshellarg(\dirname(__DIR__, 2) . '/tools/decode.py'),
                escapeshellarg($file)
            );
            exec($command, $lines, $status);
            $raw = implode("\n", $lines);

            /** @var array{symbols?: list<array{format: string, bytes: list<int>, valid: bool}>}|null $decoded */
            $decoded = json_decode($raw, true);
            if ($status !== 0 || !isset($decoded['symbols'])) {
                throw new \RuntimeException("decoder failed (exit {$status}): {$raw}");
            }

            return $decoded['symbols'];
        } finally {
            unlink($file);
        }
    }

    private static function python(): string|false
    {
        if (self::$python !== null) {
            return self::$python;
        }

        // An explicit override is not silently replaced by another interpreter.
        $override = getenv('SCANME_DECODER_PYTHON');
        $candidates = \is_string($override) && $override !== ''
            ? [$override]
            : [\dirname(__DIR__, 2) . '/.decoders/bin/python', 'python3'];

        foreach ($candidates as $candidate) {
            $output = [];
            exec(escapeshellarg($candidate) . " -c 'import zxingcpp, PIL' 2>/dev/null", $output, $status);
            if ($status === 0) {
                return self::$python = $candidate;
            }
        }

        return self::$python = false;
    }
}
