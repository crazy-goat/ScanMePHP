<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Tests;

use CrazyGoat\ScanMePHP\Generator\Aztec\AztecOptions;
use CrazyGoat\ScanMePHP\Generator\Pdf417\Pdf417Options;
use CrazyGoat\ScanMePHP\Generator\Qr\QrOptions;
use CrazyGoat\ScanMePHP\Renderer\Options\PngOptions;
use CrazyGoat\ScanMePHP\Renderer\Options\SvgOptions;
use CrazyGoat\ScanMePHP\Scanme;
use CrazyGoat\ScanMePHP\Tests\Support\RequiresFfiLibrary;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Runs every ```php block of README.md in its own process and an empty directory.
 *
 * Many blocks continue an earlier one, so each script gets the autoloader, a default $scanme and
 * the imports of CONTINUED_IMPORTS that the block does not have itself.
 */
final class ReadmeExamplesTest extends TestCase
{
    use RequiresFfiLibrary;

    private const array CONTINUED_IMPORTS = [
        Scanme::class, SvgOptions::class, PngOptions::class, QrOptions::class, AztecOptions::class, Pdf417Options::class,
    ];

    /** Blocks that cannot run by design: they show refused input, or need a class of the reader's application. */
    private const array FRAGMENTS = [
        "generate('(05)12345678901234'",
        'new Response(',
        'Compatibility::check(',
        'new MyPdfRenderer(',
    ];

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
        foreach (self::FRAGMENTS as $fragment) {
            if (str_contains($code, $fragment)) {
                self::markTestSkipped('the block is a fragment: ' . $fragment);
            }
        }
        // The example writes into the directory it runs in here.
        $code = str_replace("'/var/www/", "'", $code);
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
        $script = "<?php\nrequire " . var_export(dirname(__DIR__) . '/vendor/autoload.php', true) . ";\n";
        foreach (self::CONTINUED_IMPORTS as $class) {
            if (!str_contains($code, "use {$class};")) {
                $script .= "use {$class};\n";
            }
        }
        // The buffer keeps headers unsent, so toHttpResponse() can follow an echo.
        $script .= '$scanme = \\' . Scanme::class . "::create();\n" . $code;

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
