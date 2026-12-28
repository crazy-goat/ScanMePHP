<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Tests;

use CrazyGoat\ScanMePHP\BinaryDownloader;
use CrazyGoat\ScanMePHP\Exception\DownloadException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Runs the transfer against a local HTTP server: a failed download must leave nothing behind.
 */
class BinaryDownloaderAtomicTest extends TestCase
{
    private const string NAME = 'libscanme_qr-test.so';
    private const string BODY = 'new-binary-content';

    private static string $serverDir;
    private static string $baseUrl;
    /** @var resource */
    private static $server;

    private string $dir;

    public static function setUpBeforeClass(): void
    {
        self::$serverDir = sys_get_temp_dir() . '/scanme_server_' . uniqid();
        mkdir(self::$serverDir);
        file_put_contents(self::$serverDir . '/router.php', sprintf(<<<'PHP'
            <?php
            if ($_SERVER['REQUEST_URI'] === '/ok') {
                echo '%1$s';
            } elseif ($_SERVER['REQUEST_URI'] === '/truncated') {
                header('Content-Length: 1000');
                echo '%1$s';
            } else {
                http_response_code(404);
                echo 'Not Found';
            }
            PHP, self::BODY));

        $log = self::$serverDir . '/server.log';
        $server = proc_open(
            [PHP_BINARY, '-S', '127.0.0.1:0', self::$serverDir . '/router.php'],
            [1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']],
            $pipes,
        );
        self::assertIsResource($server);
        self::$server = $server;

        for ($i = 0; $i < 500; ++$i) {
            if (preg_match('~\((http://127\.0\.0\.1:\d+)\) started~', (string) file_get_contents($log), $matches)) {
                self::$baseUrl = $matches[1];

                return;
            }
            usleep(10000);
        }

        self::fail('The local HTTP server did not start');
    }

    public static function tearDownAfterClass(): void
    {
        proc_terminate(self::$server);
        proc_close(self::$server);
        unlink(self::$serverDir . '/router.php');
        unlink(self::$serverDir . '/server.log');
        rmdir(self::$serverDir);
    }

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/scanme_atomic_' . uniqid();
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        foreach ($this->files() as $file) {
            $path = $this->dir . '/' . $file;
            is_dir($path) ? rmdir($path) : unlink($path);
        }
        rmdir($this->dir);
    }

    public function testSuccessfulDownloadReplacesTheFileWithMode0644(): void
    {
        file_put_contents($this->dir . '/' . self::NAME, 'old');

        $this->fetch(self::$baseUrl . '/ok');

        $this->assertSame([self::NAME], $this->files());
        $this->assertStringEqualsFile($this->dir . '/' . self::NAME, self::BODY);
        if (PHP_OS_FAMILY !== 'Windows') {
            $this->assertSame(0644, fileperms($this->dir . '/' . self::NAME) & 0777);
        }
    }

    public function testTemporaryFileIsPrivateDuringTheTransfer(): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            $this->markTestSkipped('Windows has no Unix file modes');
        }

        $modes = [];
        $previous = umask(0);

        try {
            $this->fetch(self::$baseUrl . '/ok', options: [
                CURLOPT_HEADERFUNCTION => function (\CurlHandle $ch, string $header) use (&$modes): int {
                    foreach ((array) glob($this->dir . '/*.tmp') as $file) {
                        $modes[] = fileperms((string) $file) & 0777;
                    }

                    return strlen($header);
                },
            ]);
            $umaskAfter = umask();
        } finally {
            umask($previous);
        }

        $this->assertNotSame([], $modes);
        $this->assertSame([0600], array_values(array_unique($modes)));
        $this->assertSame(0, $umaskAfter);
        $this->assertSame(0644, fileperms($this->dir . '/' . self::NAME) & 0777);
    }

    /**
     * @return iterable<string, array{string, string, array<int, mixed>, string}>
     */
    public static function failures(): iterable
    {
        yield 'HTTP error' => ['/missing', self::BODY, [], 'HTTP 404'];
        yield 'cURL error' => ['/truncated', self::BODY, [], 'Failed to download'];
        yield 'write error' => [
            '/ok',
            self::BODY,
            [CURLOPT_WRITEFUNCTION => static fn (\CurlHandle $ch, string $data): int => 0],
            'Failed to download',
        ];
        yield 'checksum mismatch' => ['/ok', 'something else', [], 'Checksum verification failed'];
        yield 'rejected cURL option' => ['/ok', self::BODY, [CURLOPT_MAXREDIRS => -5], 'Failed to set cURL options'];
    }

    /**
     * @param array<int, mixed> $options
     */
    #[DataProvider('failures')]
    public function testFailedDownloadLeavesNoFile(string $path, string $content, array $options, string $message): void
    {
        try {
            $this->fetch(self::$baseUrl . $path, $content, $options);
            $this->fail('Expected DownloadException');
        } catch (DownloadException $e) {
            $this->assertStringContainsString($message, $e->getMessage());
        }

        $this->assertSame([], $this->files());
    }

    /**
     * @param array<int, mixed> $options
     */
    #[DataProvider('failures')]
    public function testFailedDownloadKeepsTheExistingFile(string $path, string $content, array $options, string $message): void
    {
        file_put_contents($this->dir . '/' . self::NAME, 'valid');

        try {
            $this->fetch(self::$baseUrl . $path, $content, $options);
            $this->fail('Expected DownloadException');
        } catch (DownloadException $e) {
            $this->assertStringContainsString($message, $e->getMessage());
        }

        $this->assertSame([self::NAME], $this->files());
        $this->assertStringEqualsFile($this->dir . '/' . self::NAME, 'valid');
    }

    public function testFailedRenameRemovesTheTemporaryFile(): void
    {
        mkdir($this->dir . '/' . self::NAME);

        try {
            $this->fetch(self::$baseUrl . '/ok');
            $this->fail('Expected DownloadException');
        } catch (DownloadException $e) {
            $this->assertStringContainsString('Failed to move', $e->getMessage());
        }

        $this->assertSame([self::NAME], $this->files());
    }

    public function testConnectionTimeoutLeavesNoFile(): void
    {
        // Listens but never accepts: TCP connects, the TLS handshake gets no answer.
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $this->assertIsResource($socket);

        try {
            $this->fetch('https://' . stream_socket_get_name($socket, false) . '/ok', options: [
                CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
                CURLOPT_CONNECTTIMEOUT => 1,
                // Only a safety net: the test fails on its message if this one fires.
                CURLOPT_TIMEOUT => 5,
            ]);
            $this->fail('Expected DownloadException');
        } catch (DownloadException $e) {
            $this->assertMatchesRegularExpression('/(Connection|SSL connection) time(d out|out)/', $e->getMessage());
        } finally {
            fclose($socket);
        }

        $this->assertSame([], $this->files());
    }

    public function testUnwritableTargetDirectoryIsNamedInTheException(): void
    {
        chmod($this->dir, 0500);

        try {
            if (is_writable($this->dir)) {
                $this->markTestSkipped('The directory stays writable (Windows or root)');
            }

            $downloader = new BinaryDownloader('crazy-goat/scanmephp', '0.4.4', $this->dir);

            // Fails before any request is made.
            $this->expectException(DownloadException::class);
            $this->expectExceptionMessage('Failed to open target file in ' . $this->dir);
            $downloader->download(self::NAME, hash('sha256', self::BODY));
        } finally {
            chmod($this->dir, 0700);
        }
    }

    /**
     * @param array<int, mixed> $options
     */
    private function fetch(string $url, string $content = self::BODY, array $options = []): void
    {
        $downloader = new BinaryDownloader('crazy-goat/scanmephp', '0.4.4', $this->dir);
        $defaults = (new \ReflectionMethod(BinaryDownloader::class, 'curlOptions'))->invoke($downloader);
        $options += [CURLOPT_PROTOCOLS => CURLPROTO_HTTP, CURLOPT_PROXY => ''] + $defaults;

        // A rejected option also raises a warning; the exception is what is under test.
        @(new \ReflectionMethod(BinaryDownloader::class, 'fetch'))->invoke(
            $downloader,
            $url,
            self::NAME,
            $this->dir . '/' . self::NAME,
            hash('sha256', $content),
            $options,
        );
    }

    /**
     * @return list<string>
     */
    private function files(): array
    {
        $entries = scandir($this->dir);
        self::assertIsArray($entries);

        return array_values(array_diff($entries, ['.', '..']));
    }
}
