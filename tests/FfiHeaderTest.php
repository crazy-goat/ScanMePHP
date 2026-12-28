<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Tests;

use PHPUnit\Framework\TestCase;

/** A copy of FfiEncoder without its header file, as a packaging mistake would leave it (#92). */
class FfiHeaderTest extends TestCase
{
    private const string SCRIPT = <<<'PHP'
        <?php
        require __DIR__ . '/src/EncoderInterface.php';
        require __DIR__ . '/src/PlatformDetector.php';
        require __DIR__ . '/src/FfiEncoder.php';

        use CrazyGoat\ScanMePHP\FfiEncoder;

        echo 'resolved=', FfiEncoder::resolveLibraryPath() ?? 'none', "\n";
        try {
            new FfiEncoder(FfiEncoder::localBuildPath());
        } catch (RuntimeException $e) {
            echo $e->getMessage(), "\n";
        }
        PHP;

    private string $root;

    protected function setUp(): void
    {
        if (!extension_loaded('ffi')) {
            $this->markTestSkipped('requires ext-ffi');
        }

        $this->root = sys_get_temp_dir() . '/scanme_header_' . bin2hex(random_bytes(6));
        foreach (['', '/src', '/clib', '/clib/build'] as $directory) {
            mkdir($this->root . $directory);
            chmod($this->root . $directory, 0755);
        }
        foreach (['EncoderInterface.php', 'PlatformDetector.php', 'FfiEncoder.php'] as $file) {
            copy(dirname(__DIR__) . '/src/' . $file, $this->root . '/src/' . $file);
        }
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

    public function testAMissingHeaderIsNamed(): void
    {
        $suffix = PHP_OS_FAMILY === 'Darwin' ? 'dylib' : 'so';
        $library = $this->root . '/clib/build/libscanme_qr.' . $suffix;
        file_put_contents($library, '');
        chmod($library, 0644);

        $process = proc_open(
            [PHP_BINARY, '-d', 'display_errors=1', '-d', 'log_errors=1', '-d', 'error_log=', $this->root . '/index.php'],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
        );
        $this->assertIsResource($process);
        $output = (string) stream_get_contents($pipes[1]);
        $errors = (string) stream_get_contents($pipes[2]);
        $this->assertSame(0, proc_close($process), $output . $errors);

        $message = 'FFI header file not found or not readable: ' . realpath($this->root) . '/src/ffi/scanme_qr.h';
        $this->assertSame("resolved=none\n" . $message . "\n", $output);
        // The automatic lookup falls back to PHP, but says why
        $this->assertStringContainsString($message, $errors);
    }
}
