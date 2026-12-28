<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Tests;

use CrazyGoat\ScanMePHP\QRCode;
use CrazyGoat\ScanMePHP\QRCodeConfig;
use CrazyGoat\ScanMePHP\Renderer\FullBlocksRenderer;
use CrazyGoat\ScanMePHP\Renderer\SvgRenderer;
use CrazyGoat\ScanMePHP\Tests\Support\RequiresFfiLibrary;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Runs every ```php block of README.md in its own process and an empty directory.
 *
 * Many blocks continue an earlier one, so each script gets the autoloader, a default $config and
 * the imports of CONTINUED_IMPORTS that the block does not have itself.
 */
final class ReadmeExamplesTest extends TestCase
{
    use RequiresFfiLibrary;

    private const array CONTINUED_IMPORTS = [QRCode::class, QRCodeConfig::class, FullBlocksRenderer::class, SvgRenderer::class];

    /** @return iterable<string, array{string}> */
    public static function examples(): iterable
    {
        $readme = (string) file_get_contents(__DIR__ . '/../README.md');
        preg_match_all('/^```php\n(.*?)^```$/ms', $readme, $blocks, PREG_OFFSET_CAPTURE);

        foreach ($blocks[1] as [$code, $offset]) {
            yield 'README.md line ' . (substr_count($readme, "\n", 0, $offset) + 1) => [$code];
        }
    }

    #[DataProvider('examples')]
    public function testExampleRuns(string $code): void
    {
        foreach (['GdRenderer' => 'gd', 'ImagickRenderer' => 'imagick', 'FfiEncoder' => 'ffi'] as $class => $extension) {
            if (str_contains($code, $class) && !extension_loaded($extension)) {
                self::markTestSkipped("the example needs ext-{$extension}");
            }
        }
        // ext-gd can be built without WebP, for example in the test image of docker/.
        if (str_contains($code, 'GdFormat::Webp') && !function_exists('imagewebp')) {
            self::markTestSkipped('the example needs ext-gd with WebP support');
        }
        if (str_contains($code, 'FfiEncoder')) {
            $code = str_replace("'/path/to/libscanme_qr.so'", var_export($this->requireFfiLibrary(), true), $code);
        }
        // It exits, so it must be the last statement or the rest of the block does not run.
        if (str_contains($code, '$qr->toHttpResponse();')) {
            $code = str_replace('$qr->toHttpResponse();', '', $code) . '$qr->toHttpResponse();';
        }

        $script = "<?php\nrequire " . var_export(dirname(__DIR__) . '/vendor/autoload.php', true) . ";\n";
        foreach (self::CONTINUED_IMPORTS as $class) {
            if (!str_contains($code, "use {$class};")) {
                $script .= "use {$class};\n";
            }
        }
        // The buffer keeps headers unsent, so toHttpResponse() can follow an echo.
        $script .= "ob_start();\n" . '$config = new \\' . QRCodeConfig::class . "();\n" . $code;

        [$status, $errors] = $this->runInEmptyDirectory($script);

        self::assertSame('', $errors);
        self::assertSame(0, $status);
    }

    /** @return array{int, string} exit status and standard error */
    private function runInEmptyDirectory(string $script): array
    {
        $directory = sys_get_temp_dir() . '/scanme-readme-' . bin2hex(random_bytes(6));
        mkdir($directory, 0700);
        // The script is read from standard input, so the directory stays empty for the example.
        $descriptors = [['pipe', 'r'], ['file', '/dev/null', 'w'], ['pipe', 'w']];
        $command = [PHP_BINARY, '-d', 'display_errors=stderr', '-d', 'error_reporting=-1', '-d', 'log_errors=0'];

        try {
            $process = proc_open($command, $descriptors, $pipes, $directory);
            self::assertIsResource($process);
            fwrite($pipes[0], $script);
            fclose($pipes[0]);
            $errors = (string) stream_get_contents($pipes[2]);
            fclose($pipes[2]);

            return [proc_close($process), $errors];
        } finally {
            foreach ((array) glob($directory . '/*') as $file) {
                unlink((string) $file);
            }
            rmdir($directory);
        }
    }
}
