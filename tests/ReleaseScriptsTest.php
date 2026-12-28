<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * bin/pin-checksums.sh and bin/verify-release.sh in a scratch repository, with a fake gh in PATH.
 */
class ReleaseScriptsTest extends TestCase
{
    private const ASSETS = [
        'libscanme_qr-linux-glibc-x86_64.so',
        'libscanme_qr-linux-musl-x86_64.so',
        'libscanme_qr-macos-arm64.dylib',
        'libscanme_qr-macos-x86_64.dylib',
        'php-ext-linux-glibc-x86_64-php8.4.so',
        'php-ext-linux-musl-x86_64-php8.4.so',
        'php-ext-macos-arm64-php8.4.so',
        'php-ext-macos-x86_64-php8.4.so',
    ];

    private string $dir;

    protected function setUp(): void
    {
        if (PHP_OS_FAMILY === 'Windows' || shell_exec('command -v jq') === null) {
            $this->markTestSkipped('needs bash, git and jq');
        }

        $this->dir = sys_get_temp_dir() . '/scanme_release_test_' . uniqid();
        foreach (['repo/bin', 'repo/clib', 'fake/bin', 'fake/run', 'home'] as $path) {
            mkdir($this->dir . '/' . $path, 0777, true);
        }
        foreach (['release-assets.sh', 'pin-checksums.sh', 'verify-release.sh'] as $script) {
            copy(__DIR__ . '/../bin/' . $script, $this->dir . '/repo/bin/' . $script);
        }
        // One directory per artifact, as `gh run download` writes them
        foreach (self::ASSETS as $i => $asset) {
            mkdir($this->dir . '/fake/run/artifact' . $i);
            file_put_contents($this->dir . '/fake/run/artifact' . $i . '/' . $asset, 'binary ' . $asset);
        }
        file_put_contents($this->dir . '/repo/clib/encoder.cpp', "one\n");
        $this->sh('git init -q . && git add -A && git -c user.name=t -c user.email=t@t commit -qm build');
        $this->writeRun(trim($this->sh('git rev-parse HEAD')[1]));
        file_put_contents($this->dir . '/fake/bin/gh', <<<'SH'
#!/usr/bin/env bash
case "$1 $2" in
    "api "*) cat "$FAKE/run.json" ;;
    "run download") cp -R "$FAKE/run/." "$5" ;;
    *) exit 1 ;;
esac
SH);
        chmod($this->dir . '/fake/bin/gh', 0755);
    }

    protected function tearDown(): void
    {
        if (isset($this->dir)) {
            exec('rm -rf ' . escapeshellarg($this->dir));
        }
    }

    public function testPinnedChecksumsPassTheReleaseCheck(): void
    {
        [$code, $output] = $this->pin();

        $this->assertSame(0, $code, $output);
        $json = json_decode((string) file_get_contents($this->dir . '/repo/checksums.json'), true);
        $this->assertSame('1.2.3', $json['version']);
        $this->assertSame(42, $json['run']);
        $this->assertSame(self::ASSETS, array_keys($json['sha256']));
        $this->assertSame(hash('sha256', 'binary ' . self::ASSETS[0]), $json['sha256'][self::ASSETS[0]]);

        [$code, $output] = $this->verify('v1.2.3');

        $this->assertSame(0, $code, $output);
        $files = array_values(array_diff((array) scandir($this->dir . '/out'), ['.', '..']));
        sort($files);
        $this->assertSame(self::ASSETS, $files);
    }

    public function testPinningFailsWhenAnAssetIsMissing(): void
    {
        unlink($this->dir . '/fake/run/artifact0/' . self::ASSETS[0]);

        [$code, $output] = $this->pin();

        $this->assertNotSame(0, $code, $output);
        $this->assertFileDoesNotExist($this->dir . '/repo/checksums.json');
    }

    #[DataProvider('brokenReleases')]
    public function testTheReleaseCheckFails(string $tag, string $breakIt, string $message): void
    {
        $this->assertSame(0, $this->pin()[0]);
        $this->sh($breakIt);

        [$code, $output] = $this->verify($tag);

        $this->assertNotSame(0, $code, $output);
        $this->assertStringContainsString($message, $output);
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function brokenReleases(): array
    {
        $commit = 'git add -A && git -c user.name=t -c user.email=t@t commit -qm change';

        return [
            'another version' => ['v1.2.4', 'true', 'is for version 1.2.3'],
            'no checksums.json' => ['v1.2.3', 'mv checksums.json ../moved', 'checksums.json'],
            'a missing file' => ['v1.2.3', 'mv ../fake/run/artifact0 ../moved', 'do not have the expected files'],
            'an extra file' => ['v1.2.3', 'echo x > ../fake/run/artifact0/extra.so', 'do not have the expected files'],
            'another digest' => ['v1.2.3', 'echo x > ../fake/run/artifact0/libscanme_qr-linux-glibc-x86_64.so', 'differ from checksums.json'],
            'a changed source' => ['v1.2.3', 'echo two > clib/encoder.cpp && ' . $commit, 'changed since'],
            'a changed build recipe' => [
                'v1.2.3',
                'mkdir -p .github/workflows && echo two > .github/workflows/release-build.yml && ' . $commit,
                'changed since',
            ],
            'a failed run' => ['v1.2.3', 'sed -i.bak s/success/failure/ ../fake/run.json', 'not a successful'],
        ];
    }

    private function writeRun(string $sha): void
    {
        file_put_contents($this->dir . '/fake/run.json', json_encode([
            'head_sha' => $sha,
            'conclusion' => 'success',
            'event' => 'workflow_dispatch',
            'path' => '.github/workflows/release-build.yml',
        ], JSON_THROW_ON_ERROR));
    }

    /**
     * @return array{int, string}
     */
    private function pin(): array
    {
        return $this->sh('bash bin/pin-checksums.sh 42 1.2.3');
    }

    /**
     * @return array{int, string}
     */
    private function verify(string $tag): array
    {
        return $this->sh('bash bin/verify-release.sh ' . $tag . ' ../out');
    }

    /**
     * @return array{int, string}
     */
    private function sh(string $command): array
    {
        $env = sprintf(
            // As on a CI runner: no TMPDIR and no ~/tmp
            'unset TMPDIR; export PATH=%s:"$PATH" FAKE=%s HOME=%s;',
            escapeshellarg($this->dir . '/fake/bin'),
            escapeshellarg($this->dir . '/fake'),
            escapeshellarg($this->dir . '/home')
        );
        exec('cd ' . escapeshellarg($this->dir . '/repo') . ' && { ' . $env . ' ' . $command . '; } 2>&1', $output, $code);

        return [$code, implode("\n", $output)];
    }
}
