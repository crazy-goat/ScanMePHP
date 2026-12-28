<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Tests;

use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

class BenchmarkScriptTest extends TestCase
{
    #[TestWith(['benchmark_encoder.php'])]
    #[TestWith(['benchmark_all.php'])]
    public function testEncoderBenchmarkFailsWithoutTheNativeLibrary(string $benchmark): void
    {
        $repository = dirname(__DIR__);
        $directory = sys_get_temp_dir() . '/scanme-bench-' . bin2hex(random_bytes(6));
        mkdir($directory . '/bench', 0700, true);
        mkdir($directory . '/src');
        mkdir($directory . '/vendor');

        $script = $directory . '/bench/' . $benchmark;
        $encoder = $directory . '/src/FfiEncoder.php';
        $autoload = $directory . '/vendor/autoload.php';

        try {
            // A copy of FfiEncoder looks for clib/build next to itself, where there is none.
            copy($repository . '/bench/' . $benchmark, $script);
            copy($repository . '/src/FfiEncoder.php', $encoder);
            file_put_contents($autoload, sprintf(
                "<?php\nrequire %s;\nrequire %s;\n",
                var_export($repository . '/vendor/autoload.php', true),
                var_export($encoder, true)
            ));

            exec(sprintf('%s %s 1 2>&1', escapeshellarg(PHP_BINARY), escapeshellarg($script)), $output, $status);

            self::assertSame(1, $status, implode("\n", $output));
            self::assertStringContainsString('FFI library not available', implode("\n", $output));
        } finally {
            foreach ([$script, $encoder, $autoload] as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
            rmdir($directory . '/bench');
            rmdir($directory . '/src');
            rmdir($directory . '/vendor');
            rmdir($directory);
        }
    }
}
