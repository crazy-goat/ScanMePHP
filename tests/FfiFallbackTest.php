<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Tests;

use PHPUnit\Framework\TestCase;

/**
 * A library file that FFI may not use, or cannot load, must not break QRCode (#295).
 *
 * The sources are copied to a temporary package root with a dummy file at the
 * local build path, so the tests need no native build and never touch clib/build.
 */
class FfiFallbackTest extends TestCase
{
    private const string SCRIPT = <<<'PHP'
        <?php
        spl_autoload_register(static function (string $class): void {
            require __DIR__ . '/src/' . str_replace('\\', '/', substr($class, strlen('CrazyGoat\\ScanMePHP\\'))) . '.php';
        });

        use CrazyGoat\ScanMePHP\ErrorCorrectionLevel;
        use CrazyGoat\ScanMePHP\FfiEncoder;
        use CrazyGoat\ScanMePHP\NativeEncoder;
        use CrazyGoat\ScanMePHP\QRCode;

        $qr = new QRCode('https://example.com');
        echo 'encoder=', (new ReflectionProperty($qr, 'encoder'))->getValue($qr)::class, "\n";
        echo 'size=', $qr->getMatrix()->getSize(), "\n";

        $explicit = [
            'ffi' => static fn () => new FfiEncoder(FfiEncoder::localBuildPath()),
            'native' => static fn () => (new NativeEncoder())->encode('https://example.com', ErrorCorrectionLevel::Medium),
        ];
        foreach ($explicit as $name => $call) {
            try {
                $call();
                echo $name, "=no error\n";
            } catch (\Throwable $e) {
                echo $name, '=', $e::class, ': ', $e->getMessage(), "\n";
            }
        }
        PHP;

    private string $root;

    protected function setUp(): void
    {
        if (!extension_loaded('ffi') || extension_loaded('scanmeqr') || PHP_INT_SIZE < 8) {
            $this->markTestSkipped('requires 64-bit PHP with ext-ffi and without the scanmeqr extension');
        }

        $this->root = sys_get_temp_dir() . '/scanme_ffi_' . bin2hex(random_bytes(6));
        mkdir($this->root . '/clib/build', 0777, true);
        $source = dirname(__DIR__) . '/src';
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($source, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST,
        );
        mkdir($this->root . '/src');
        foreach ($files as $path => $file) {
            $target = $this->root . '/src' . substr((string) $path, strlen($source));
            $file->isDir() ? mkdir($target) : copy((string) $path, $target);
        }

        $suffix = PHP_OS_FAMILY === 'Darwin' ? 'dylib' : 'so';
        file_put_contents($this->root . '/clib/build/libscanme_qr.' . $suffix, 'not a library');
        file_put_contents($this->root . '/index.php', self::SCRIPT);
    }

    protected function tearDown(): void
    {
        if (!isset($this->root)) {
            return;
        }

        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->root, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($files as $path => $file) {
            $file->isDir() ? rmdir((string) $path) : unlink((string) $path);
        }
        rmdir($this->root);
    }

    public function testFallsBackWhenFfiIsDisabled(): void
    {
        $this->assertFallback($this->runCli('0'), 'restricted');
    }

    public function testFallsBackWhenTheLibraryCannotBeLoaded(): void
    {
        $this->assertFallback($this->runCli('1'), 'Failed loading');
    }

    public function testFallsBackOnTheBuiltInServerWithFfiPreload(): void
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $this->assertIsResource($socket);
        $address = (string) stream_socket_get_name($socket, false);
        fclose($socket);

        $log = ['file', $this->root . '/server.log', 'a'];
        $server = proc_open(
            [PHP_BINARY, '-d', 'ffi.enable=preload', '-d', 'display_errors=1', '-S', $address, $this->root . '/index.php'],
            [1 => $log, 2 => $log],
            $pipes,
        );
        $this->assertIsResource($server);

        try {
            $output = false;
            for ($attempt = 0; $attempt < 100 && $output === false; ++$attempt) {
                usleep(50_000);
                $output = @file_get_contents('http://' . $address . '/');
            }
        } finally {
            proc_terminate($server);
            proc_close($server);
        }

        $this->assertIsString($output);
        $this->assertFallback($output, 'restricted');
    }

    private function runCli(string $ffiEnable): string
    {
        $process = proc_open(
            [PHP_BINARY, '-d', 'ffi.enable=' . $ffiEnable, '-d', 'display_errors=1', $this->root . '/index.php'],
            [1 => ['pipe', 'w']],
            $pipes,
        );
        $this->assertIsResource($process);
        $output = (string) stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $this->assertSame(0, proc_close($process), $output);

        return $output;
    }

    private function assertFallback(string $output, string $ffiError): void
    {
        $this->assertStringContainsString("encoder=CrazyGoat\\ScanMePHP\\FastEncoder\n", $output);
        $this->assertStringContainsString("size=25\n", $output);
        $this->assertMatchesRegularExpression('/^ffi=FFI\\\\Exception: .*' . $ffiError . '/m', $output);
        $this->assertStringContainsString('native=RuntimeException: No native ScanMePHP library available', $output);
    }
}
