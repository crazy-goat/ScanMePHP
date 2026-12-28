<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Tests;

use CrazyGoat\ScanMePHP\BinaryDownloader;
use CrazyGoat\ScanMePHP\ChecksumManager;
use CrazyGoat\ScanMePHP\Exception\ChecksumMissingException;
use CrazyGoat\ScanMePHP\Exception\DownloadException;
use CrazyGoat\ScanMePHP\PlatformDetector;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

class BinaryDownloaderTest extends TestCase
{
    private string $tempDir;

    protected function setUp(): void
    {
        $this->tempDir = sys_get_temp_dir() . '/scanme_test_' . uniqid();
        mkdir($this->tempDir, 0777, true);
    }

    protected function tearDown(): void
    {
        if (is_dir($this->tempDir)) {
            array_map(unlink(...), glob($this->tempDir . '/*') ?: []);
            rmdir($this->tempDir);
        }
    }

    public function testConstructorSetsProperties(): void
    {
        $downloader = new BinaryDownloader(
            'crazy-goat/scanmephp',
            'v0.4.4',
            $this->tempDir
        );

        $this->assertInstanceOf(BinaryDownloader::class, $downloader);
    }

    public function testGeneratesDownloadUrl(): void
    {
        $downloader = new BinaryDownloader(
            'crazy-goat/scanmephp',
            'v0.4.4',
            $this->tempDir
        );

        $url = $downloader->getDownloadUrl('libscanme_qr-linux-glibc-x86_64.so');
        $this->assertEquals(
            'https://github.com/crazy-goat/scanmephp/releases/download/v0.4.4/libscanme_qr-linux-glibc-x86_64.so',
            $url
        );
    }

    public function testThrowsExceptionForInvalidVersion(): void
    {
        $this->expectException(DownloadException::class);
        $this->expectExceptionMessage('Invalid version format');

        new BinaryDownloader(
            'crazy-goat/scanmephp',
            'invalid',
            $this->tempDir
        );
    }

    public function testAnUncreatableDownloadDirectoryIsReportedByName(): void
    {
        // A file where a parent directory belongs stops mkdir() for every user, root included
        file_put_contents($this->tempDir . '/file', '');

        $this->expectException(DownloadException::class);
        $this->expectExceptionMessage('Failed to create the download directory ' . $this->tempDir . '/file/binaries');

        new BinaryDownloader('crazy-goat/scanmephp', '0.4.4', $this->tempDir . '/file/binaries');
    }

    /** @return iterable<string, array{string, bool}> */
    public static function versions(): iterable
    {
        yield 'plain' => ['1.2.3', true];
        yield 'v prefix' => ['v1.2.3', true];
        yield 'two prefixes' => ['vv1.2.3', false];
        yield 'two parts' => ['1.2', false];
        yield 'suffix' => ['1.2.3-beta', false];
        yield 'branch' => ['dev-main', false];
        yield 'path' => ['1.2.3/../../x', false];
        yield 'query' => ['1.2.3?x=1', false];
        yield 'trailing newline' => ["1.2.3\n", false];
    }

    #[DataProvider('versions')]
    public function testOnlyAReleaseVersionGetsIntoTheDownloadUrl(string $version, bool $valid): void
    {
        if (!$valid) {
            $this->expectException(DownloadException::class);
            $this->expectExceptionMessage('Invalid version format');
        }

        $url = (new BinaryDownloader('crazy-goat/scanmephp', $version, $this->tempDir))->getDownloadUrl('a.so');

        $this->assertSame('https://github.com/crazy-goat/scanmephp/releases/download/v1.2.3/a.so', $url);
    }

    public function testDownloadThrowsChecksumMissingWhenNotConfigured(): void
    {
        $rootDir = sys_get_temp_dir() . '/scanme_checksum_missing_' . uniqid();
        mkdir($rootDir, 0777, true);

        try {
            file_put_contents($rootDir . '/composer.json', json_encode(['name' => 'test/project']));

            $downloader = new BinaryDownloader(
                'crazy-goat/scanmephp',
                '0.4.4',
                $this->tempDir,
                new ChecksumManager($rootDir)
            );

            try {
                $downloader->download('libscanme_qr-linux-glibc-x86_64.so');
                $this->fail('Expected DownloadException when no checksum is configured');
            } catch (DownloadException $e) {
                $this->assertStringContainsString('checksum', $e->getMessage());
            }

            $this->assertFileDoesNotExist($this->tempDir . '/libscanme_qr-linux-glibc-x86_64.so');
        } finally {
            if (is_dir($rootDir)) {
                unlink($rootDir . '/composer.json');
                rmdir($rootDir);
            }
        }
    }

    public function testDownloadThrowsChecksumMissingWithoutManagerAndNoExplicitChecksum(): void
    {
        $downloader = new BinaryDownloader(
            'crazy-goat/scanmephp',
            '0.4.4',
            $this->tempDir
        );

        $this->expectException(DownloadException::class);
        $this->expectExceptionMessage('checksum');

        $downloader->download('libscanme_qr-linux-glibc-x86_64.so');
    }

    public function testDownloadRequestsTheReleaseAssetWhenTheChecksumIsPinned(): void
    {
        $name = 'libscanme_qr-linux-glibc-x86_64.so';
        file_put_contents($this->tempDir . '/composer.json', json_encode([
            'extra' => ['scanmephp' => ['checksums' => ['0.4.4' => [$name => str_repeat('a', 64)]]]],
        ]));
        $downloader = new BinaryDownloader(
            'crazy-goat/scanmephp',
            '0.4.4',
            $this->tempDir,
            new ChecksumManager($this->tempDir)
        );

        // A proxy on a closed port: the request fails locally and never reaches the network.
        $previous = [];
        foreach (['https_proxy' => 'http://127.0.0.1:1', 'no_proxy' => '', 'NO_PROXY' => ''] as $variable => $value) {
            $previous[$variable] = getenv($variable);
            putenv($variable . '=' . $value);
        }

        try {
            $downloader->download($name);
            $this->fail('Expected DownloadException');
        } catch (DownloadException $e) {
            $this->assertStringContainsString(
                'Failed to download https://github.com/crazy-goat/scanmephp/releases/download/v0.4.4/' . $name,
                $e->getMessage()
            );
        } finally {
            foreach ($previous as $variable => $value) {
                putenv($value === false ? $variable : $variable . '=' . $value);
            }
        }

        $this->assertSame([$this->tempDir . '/composer.json'], glob($this->tempDir . '/*'));
    }

    public function testDownloadForCurrentPlatformAsksForThisPlatformsBinary(): void
    {
        $downloader = new BinaryDownloader('crazy-goat/scanmephp', '0.4.4', $this->tempDir);
        if (!$downloader->isFfiAvailable()) {
            $this->markTestSkipped('FFI extension is not loaded');
        }

        // No checksum, so it stops before any request and names the binary it wanted.
        $this->expectException(DownloadException::class);
        $this->expectExceptionMessage('binary ' . PlatformDetector::getCurrentPlatformBinaryName() . '.');
        $downloader->downloadForCurrentPlatform();
    }

    public function testDownloadForCurrentPlatformRequiresFfi(): void
    {
        $downloader = new class ('crazy-goat/scanmephp', '0.4.4', $this->tempDir) extends BinaryDownloader {
            public function isFfiAvailable(): bool
            {
                return false;
            }
        };

        $this->expectException(DownloadException::class);
        $this->expectExceptionMessage('FFI extension is not available');
        $downloader->downloadForCurrentPlatform(str_repeat('a', 64));
    }

    #[RunInSeparateProcess]
    public function testDownloadForCurrentPlatformReportsAnUnknownPlatform(): void
    {
        // Shadows php_uname() for PlatformDetector, only in this process.
        eval('namespace CrazyGoat\ScanMePHP; function php_uname(string $mode = "a"): string { return "sparc"; }');
        $downloader = new class ('crazy-goat/scanmephp', '0.4.4', $this->tempDir) extends BinaryDownloader {
            public function isFfiAvailable(): bool
            {
                return true;
            }
        };

        $this->expectException(DownloadException::class);
        $this->expectExceptionMessage('Unsupported architecture: sparc');
        $downloader->downloadForCurrentPlatform(str_repeat('a', 64));
    }

    public function testRefusalWithoutAChecksumHasItsOwnExceptionType(): void
    {
        $downloader = new BinaryDownloader('crazy-goat/scanmephp', '0.4.4', $this->tempDir);

        $this->expectException(ChecksumMissingException::class);
        $downloader->download('lib.so');
    }

    public function testMissingCurlExtensionIsNamedInTheException(): void
    {
        // disable_functions removes curl_init(), as a PHP without ext-curl does
        $code = sprintf(
            'require %s; try { (new %s("a/b", "1.0.0", %s))->download("lib.so", str_repeat("a", 64)); }'
            . ' catch (%s $e) { echo $e->getMessage(); }',
            var_export(dirname(__DIR__) . '/vendor/autoload.php', true),
            BinaryDownloader::class,
            var_export($this->tempDir, true),
            DownloadException::class
        );

        exec(
            escapeshellarg(PHP_BINARY) . ' -d disable_functions=curl_init -r ' . escapeshellarg($code) . ' 2>&1',
            $output,
            $exitCode
        );

        $this->assertSame(0, $exitCode, implode("\n", $output));
        $this->assertStringContainsString('the PHP curl extension is not available', implode("\n", $output));
    }

    public function testDownloaderDoesNotCallDeprecatedCurlClose(): void
    {
        $source = file_get_contents(__DIR__ . '/../src/BinaryDownloader.php');
        $this->assertIsString($source);

        foreach (token_get_all($source) as $token) {
            if (is_array($token) && $token[0] === T_STRING) {
                $this->assertNotSame('curl_close', strtolower($token[1]));
            }
        }
    }

    public function testCurlOptionsRestrictRedirectsAndProtocols(): void
    {
        $options = $this->curlOptions();

        $this->assertTrue($options[CURLOPT_FOLLOWLOCATION]);
        $this->assertSame(3, $options[CURLOPT_MAXREDIRS]);
        $this->assertSame(CURLPROTO_HTTPS, $options[CURLOPT_PROTOCOLS]);
        $this->assertSame(CURLPROTO_HTTPS, $options[CURLOPT_REDIR_PROTOCOLS]);
        $this->assertSame(10, $options[CURLOPT_CONNECTTIMEOUT]);
        $this->assertTrue($options[CURLOPT_SSL_VERIFYPEER]);
        $this->assertSame(2, $options[CURLOPT_SSL_VERIFYHOST]);
    }

    public function testCurlOptionsCannotBeOverridden(): void
    {
        $this->assertTrue((new \ReflectionMethod(BinaryDownloader::class, 'curlOptions'))->isPrivate());
    }

    public function testRejectedCurlOptionAbortsTheDownload(): void
    {
        $ch = curl_init('https://example.com');
        $this->assertInstanceOf(\CurlHandle::class, $ch);

        // libcurl rejects a MAXREDIRS below -1, so curl_setopt_array() returns false.
        $rejected = [CURLOPT_MAXREDIRS => -5];
        if (@curl_setopt_array($ch, $rejected)) {
            $this->markTestSkipped('This libcurl accepts MAXREDIRS -5, so no option can be rejected.');
        }

        $this->expectException(DownloadException::class);
        $this->expectExceptionMessage('Failed to set cURL options');
        $this->invokePrivate('applyCurlOptions', $ch, $rejected, 'https://example.com');
    }

    /**
     * @return array<int, bool|int>
     */
    private function curlOptions(): array
    {
        /** @var array<int, bool|int> $options */
        $options = $this->invokePrivate('curlOptions');

        return $options;
    }

    private function invokePrivate(string $method, mixed ...$args): mixed
    {
        $downloader = new BinaryDownloader('crazy-goat/scanmephp', '0.4.4', $this->tempDir);

        return (new \ReflectionMethod(BinaryDownloader::class, $method))->invoke($downloader, ...$args);
    }
}
