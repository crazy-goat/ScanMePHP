<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The library lookup skips a file that other users can replace (#67).
 *
 * The lookup runs in a copy of FfiEncoder, with a ready FFI handle in place of a
 * real library, so only the permissions decide and no native build is needed.
 */
class FfiLibraryPermissionsTest extends TestCase
{
    private const string SCRIPT = <<<'PHP'
        <?php
        require __DIR__ . '/src/EncoderInterface.php';
        require __DIR__ . '/src/PlatformDetector.php';
        require __DIR__ . '/src/FfiEncoder.php';

        use CrazyGoat\ScanMePHP\FfiEncoder;

        $path = FfiEncoder::localBuildPath();
        try {
            (new ReflectionProperty(FfiEncoder::class, 'instances'))->setValue(null, [$path => FFI::cdef()]);
        } catch (FFI\Exception) {
            echo 'resolved=', FfiEncoder::resolveLibraryPath() === null ? 'no' : 'yes', "\n";
            exit;
        }
        echo 'resolved=', FfiEncoder::resolveLibraryPath() === null ? 'no' : 'yes', "\n";
        new FfiEncoder($path);
        echo "explicit=ok\n";
        PHP;

    private string $root;

    private string $library;

    protected function setUp(): void
    {
        if (!extension_loaded('ffi') || PHP_OS_FAMILY === 'Windows') {
            $this->markTestSkipped('requires ext-ffi and Unix file permissions');
        }

        $this->root = sys_get_temp_dir() . '/scanme_perms_' . bin2hex(random_bytes(6));
        foreach (['', '/src', '/clib', '/clib/build', '/elsewhere'] as $directory) {
            mkdir($this->root . $directory);
            chmod($this->root . $directory, 0755);
        }
        foreach (['EncoderInterface.php', 'PlatformDetector.php', 'FfiEncoder.php'] as $file) {
            copy(dirname(__DIR__) . '/src/' . $file, $this->root . '/src/' . $file);
        }

        $suffix = PHP_OS_FAMILY === 'Darwin' ? 'dylib' : 'so';
        $this->library = $this->root . '/clib/build/libscanme_qr.' . $suffix;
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
            $file->isDir() && !$file->isLink() ? rmdir((string) $path) : unlink((string) $path);
        }
        rmdir($this->root);
    }

    /** @return iterable<string, array{int, int, bool}> */
    public static function modes(): iterable
    {
        yield 'private' => [0644, 0755, true];
        yield 'group writable' => [0664, 0775, true];
        yield 'world-writable file' => [0646, 0755, false];
        yield 'world-writable directory' => [0644, 0777, false];
        yield 'sticky directory' => [0644, 01777, true];
        yield 'world-writable file in a sticky directory' => [0666, 01777, false];
    }

    #[DataProvider('modes')]
    public function testLookupDependsOnPermissions(int $fileMode, int $directoryMode, bool $used): void
    {
        file_put_contents($this->library, '');
        chmod($this->library, $fileMode);
        chmod(dirname($this->library), $directoryMode);

        $this->assertLookup($used);
    }

    public function testSymlinkIntoWorldWritableDirectoryIsSkipped(): void
    {
        $target = $this->root . '/elsewhere/library';
        file_put_contents($target, '');
        chmod($target, 0644);
        chmod(dirname($target), 0777);
        symlink($target, $this->library);

        $this->assertLookup(false);
    }

    public function testBlockedFfiSkipsWithoutLogging(): void
    {
        file_put_contents($this->library, '');
        chmod($this->library, 0666);

        [$output, $errors] = $this->runLookup(['-d', 'ffi.enable=0']);

        $this->assertSame("resolved=no\n", $output);
        $this->assertStringNotContainsString('is not used', $errors);
    }

    /**
     * @param list<string> $options
     *
     * @return array{string, string} stdout and stderr of the lookup script
     */
    private function runLookup(array $options = []): array
    {
        $process = proc_open(
            [PHP_BINARY, '-d', 'display_errors=1', '-d', 'log_errors=1', '-d', 'error_log=', ...$options, $this->root . '/index.php'],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
        );
        $this->assertIsResource($process);
        $output = (string) stream_get_contents($pipes[1]);
        $errors = (string) stream_get_contents($pipes[2]);
        $this->assertSame(0, proc_close($process), $output . $errors);

        return [$output, $errors];
    }

    private function assertLookup(bool $used): void
    {
        [$output, $errors] = $this->runLookup();

        $this->assertSame('resolved=' . ($used ? 'yes' : 'no') . "\nexplicit=ok\n", $output);
        if ($used) {
            $this->assertStringNotContainsString('is not used', $errors);
        } else {
            $this->assertStringContainsString('is not used, because other users can write to', $errors);
        }
    }
}
