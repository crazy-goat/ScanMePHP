<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Tests\Integration;

use CrazyGoat\ScanMePHP\BinaryDownloader;
use CrazyGoat\ScanMePHP\ChecksumManager;
use CrazyGoat\ScanMePHP\Exception\DownloadException;
use CrazyGoat\ScanMePHP\PlatformDetector;
use PHPUnit\Framework\TestCase;

/**
 * The binary of this platform, pinned in a composer.json, from a local release server.
 *
 * download() accepts only HTTPS, which `php -S` cannot serve. So the test does the steps of
 * download() itself and calls the private fetch() with HTTP allowed.
 */
class BinaryDownloadIntegrationTest extends TestCase
{
    private const string VERSION = 'v1.2.3';
    private const string BODY = 'release binary';

    private string $dir;

    /** @var resource */
    private $server;
    private string $serverUrl;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/scanme_integration_' . uniqid();
        mkdir($this->dir . '/release', 0777, true);
        mkdir($this->dir . '/target');

        // Serves only the asset path of the GitHub release
        file_put_contents($this->dir . '/release/router.php', sprintf(
            <<<'PHP'
                <?php
                if ($_SERVER['REQUEST_URI'] === %s) {
                    echo %s;
                } else {
                    http_response_code(404);
                }
                PHP,
            var_export($this->assetPath(), true),
            var_export(self::BODY, true),
        ));

        $log = $this->dir . '/release/server.log';
        $server = proc_open(
            [PHP_BINARY, '-S', '127.0.0.1:0', $this->dir . '/release/router.php'],
            [1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']],
            $pipes,
        );
        self::assertIsResource($server);
        $this->server = $server;

        for ($i = 0; $i < 500; ++$i) {
            if (preg_match('~\((http://127\.0\.0\.1:\d+)\) started~', (string) file_get_contents($log), $matches)) {
                $this->serverUrl = $matches[1];

                return;
            }
            usleep(10000);
        }

        self::fail('The local HTTP server did not start');
    }

    protected function tearDown(): void
    {
        proc_terminate($this->server);
        proc_close($this->server);
        foreach (['release', 'target'] as $directory) {
            array_map(unlink(...), glob($this->dir . '/' . $directory . '/*') ?: []);
            rmdir($this->dir . '/' . $directory);
        }
        unlink($this->dir . '/composer.json');
        rmdir($this->dir);
    }

    public function testDownloadsThePinnedBinaryOfThisPlatform(): void
    {
        $path = $this->download(hash('sha256', self::BODY));

        $this->assertSame(self::BODY, file_get_contents($path));
    }

    public function testKeepsNothingWhenThePinDoesNotMatch(): void
    {
        try {
            $this->download(hash('sha256', 'another file'));
            $this->fail('Expected DownloadException was not thrown');
        } catch (DownloadException $e) {
            $this->assertStringContainsString('Checksum verification failed', $e->getMessage());
        }

        $this->assertSame([], glob($this->dir . '/target/*'));
    }

    private function assetPath(): string
    {
        return '/crazy-goat/scanmephp/releases/download/' . self::VERSION . '/' . PlatformDetector::getCurrentPlatformBinaryName();
    }

    private function download(string $pin): string
    {
        $name = PlatformDetector::getCurrentPlatformBinaryName();
        file_put_contents($this->dir . '/composer.json', json_encode(
            ['extra' => ['scanmephp' => ['checksums' => [self::VERSION => [$name => $pin]]]]],
            JSON_THROW_ON_ERROR,
        ));
        $checksums = new ChecksumManager($this->dir);
        $downloader = new BinaryDownloader('crazy-goat/scanmephp', self::VERSION, $this->dir . '/target', $checksums);

        $curlOptions = (new \ReflectionMethod(BinaryDownloader::class, 'curlOptions'))->invoke($downloader);
        $target = $this->dir . '/target/' . $name;
        (new \ReflectionMethod(BinaryDownloader::class, 'fetch'))->invoke(
            $downloader,
            $this->serverUrl . parse_url($downloader->getDownloadUrl($name), PHP_URL_PATH),
            $name,
            $target,
            $checksums->getChecksum(self::VERSION, $name),
            [CURLOPT_PROTOCOLS => CURLPROTO_HTTP, CURLOPT_PROXY => ''] + $curlOptions,
        );

        return $target;
    }
}
