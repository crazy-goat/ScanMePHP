<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The release scripts in a scratch repository, with a fake gh in PATH.
 */
class ReleaseScriptsTest extends TestCase
{
    private const array ASSETS = [
        'libscanme_qr-linux-glibc-arm64.so',
        'libscanme_qr-linux-glibc-x86_64.so',
        'libscanme_qr-linux-musl-arm64.so',
        'libscanme_qr-linux-musl-x86_64.so',
        'php-ext-linux-glibc-arm64-php8.4.so',
        'php-ext-linux-glibc-arm64-php8.5.so',
        'php-ext-linux-glibc-arm64-php8.6.so',
        'php-ext-linux-glibc-x86_64-php8.4.so',
        'php-ext-linux-glibc-x86_64-php8.5.so',
        'php-ext-linux-glibc-x86_64-php8.6.so',
        'php-ext-linux-musl-arm64-php8.4.so',
        'php-ext-linux-musl-arm64-php8.5.so',
        'php-ext-linux-musl-arm64-php8.6.so',
        'php-ext-linux-musl-x86_64-php8.4.so',
        'php-ext-linux-musl-x86_64-php8.5.so',
        'php-ext-linux-musl-x86_64-php8.6.so',
        'php_scanmeqr-v1.2.3_php8.4-arm64-linux-glibc-nts.zip',
        'php_scanmeqr-v1.2.3_php8.5-arm64-linux-glibc-nts.zip',
        'php_scanmeqr-v1.2.3_php8.6-arm64-linux-glibc-nts.zip',
        'php_scanmeqr-v1.2.3_php8.4-x86_64-linux-glibc-nts.zip',
        'php_scanmeqr-v1.2.3_php8.5-x86_64-linux-glibc-nts.zip',
        'php_scanmeqr-v1.2.3_php8.6-x86_64-linux-glibc-nts.zip',
        'php_scanmeqr-v1.2.3_php8.4-arm64-linux-musl-nts.zip',
        'php_scanmeqr-v1.2.3_php8.5-arm64-linux-musl-nts.zip',
        'php_scanmeqr-v1.2.3_php8.6-arm64-linux-musl-nts.zip',
        'php_scanmeqr-v1.2.3_php8.4-x86_64-linux-musl-nts.zip',
        'php_scanmeqr-v1.2.3_php8.5-x86_64-linux-musl-nts.zip',
        'php_scanmeqr-v1.2.3_php8.6-x86_64-linux-musl-nts.zip',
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
        foreach (['release-assets.sh', 'pin-checksums.sh', 'verify-release.sh', 'publish-release.sh'] as $script) {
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
    "attestation verify")
        echo "$*" >> "$FAKE/attestations.log"
        [ "${3##*/}" != "$(cat "$FAKE/unattested" 2>/dev/null)" ] ;;
    "release view")
        [ -f "$FAKE/draft" ] && exec cat "$FAKE/draft"
        if [ -f "$FAKE/view-error" ]; then cat "$FAKE/view-error" >&2; else echo "release not found" >&2; fi
        exit 1 ;;
    "release upload" | "release edit" | "release create") echo "$*" >> "$FAKE/release.log" ;;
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
        $expected = self::ASSETS;
        sort($expected);
        $this->assertSame($expected, $files);

        $attestations = (array) file($this->dir . '/fake/attestations.log', FILE_IGNORE_NEW_LINES);
        $this->assertCount(\count(self::ASSETS), $attestations);
        $sha = trim($this->sh('git rev-parse HEAD')[1]);
        $this->assertStringContainsString(
            '--repo crazy-goat/ScanMePHP --signer-workflow crazy-goat/ScanMePHP/.github/workflows/release-build.yml '
                . '--source-digest ' . $sha . ' --deny-self-hosted-runners',
            (string) $attestations[0]
        );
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
            'another digest' => ['v1.2.3', 'echo x > ../fake/run/artifact0/libscanme_qr-linux-glibc-arm64.so', 'differ from checksums.json'],
            'a changed source' => ['v1.2.3', 'echo two > clib/encoder.cpp && ' . $commit, 'changed since'],
            'a changed build recipe' => [
                'v1.2.3',
                'mkdir -p .github/workflows && echo two > .github/workflows/release-build.yml && ' . $commit,
                'changed since',
            ],
            'a changed binary build script' => [
                'v1.2.3',
                'echo two > bin/build-ext-binary.sh && ' . $commit,
                'changed since',
            ],
            'a file without an attestation' => [
                'v1.2.3',
                'echo libscanme_qr-linux-musl-arm64.so > ../fake/unattested',
                'no build attestation',
            ],
            'a failed run' => ['v1.2.3', 'sed -i.bak s/success/failure/ ../fake/run.json', 'not a successful'],
        ];
    }

    /**
     * @param list<string> $calls
     */
    #[DataProvider('existingReleases')]
    public function testPublishing(string $tag, ?string $isDraft, array $calls): void
    {
        if ($isDraft !== null) {
            file_put_contents($this->dir . '/fake/draft', $isDraft . "\n");
        }
        $this->sh('mkdir ../out && echo a > ../out/a.so && echo notes > ../notes.md');

        [$code, $output] = $this->sh('bash bin/publish-release.sh ' . $tag . ' ../out ../notes.md');

        $this->assertSame(0, $code, $output);
        $log = $this->dir . '/fake/release.log';
        $this->assertSame($calls, is_file($log) ? file($log, FILE_IGNORE_NEW_LINES) : []);
    }

    /**
     * @return array<string, array{string, ?string, list<string>}>
     */
    public static function existingReleases(): array
    {
        $create = ' ../out/a.so --title %s --notes-file ../notes.md --verify-tag';

        return [
            'a published release' => ['v1.2.3', 'false', []],
            'a draft' => ['v1.2.3', 'true', [
                'release upload v1.2.3 ../out/a.so --clobber',
                'release edit v1.2.3 --draft=false',
            ]],
            'no release' => ['v1.2.3', null, ['release create v1.2.3' . sprintf($create, 'v1.2.3')]],
            'no release, a pre-release tag' => [
                'v1.2.3-rc.1',
                null,
                ['release create v1.2.3-rc.1' . sprintf($create, 'v1.2.3-rc.1') . ' --prerelease'],
            ],
        ];
    }

    public function testPublishingStopsWhenTheReleaseCannotBeRead(): void
    {
        file_put_contents($this->dir . '/fake/view-error', "HTTP 502: Bad Gateway\n");
        $this->sh('mkdir ../out && echo a > ../out/a.so && echo notes > ../notes.md');

        [$code, $output] = $this->sh('bash bin/publish-release.sh v1.2.3 ../out ../notes.md');

        $this->assertNotSame(0, $code, $output);
        $this->assertStringContainsString('HTTP 502', $output);
        $this->assertFileDoesNotExist($this->dir . '/fake/release.log');
    }

    #[DataProvider('failedMirrorReleases')]
    public function testASecondRunCompletesTheMirrorRelease(string $draft, string $secondRun): void
    {
        $this->assertSame(0, $this->pin()[0]);
        $this->prepareMirror();
        $this->sh('touch ../fake/fail-release');

        [$code, $output] = $this->sh('bash bin/build-ext-mirror.sh --push v1.2.3');
        $this->assertNotSame(0, $code, $output);
        $tag = $this->sh('git -C ../fake/mirror.git rev-parse v1.2.3')[1];

        $this->sh('mv ../fake/fail-release ../moved' . ($draft === '' ? '' : ' && echo ' . $draft . ' > ../fake/draft'));
        [$code, $output] = $this->sh('bash bin/build-ext-mirror.sh --push v1.2.3');

        $this->assertSame(0, $code, $output);
        $this->assertSame($tag, $this->sh('git -C ../fake/mirror.git rev-parse v1.2.3')[1]);
        $this->assertSame($secondRun, trim($this->sh('cat ../fake/released 2>/dev/null')[1]), $output);
        // new_dir() makes the work directory under ~/tmp here, and the script removes it
        $this->assertSame([], glob($this->dir . '/home/tmp/scanme-release.*/mirror'));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function failedMirrorReleases(): array
    {
        return [
            'no release yet' => ['', 'create'],
            'a draft left behind' => ['true', "upload\nedit"],
            'already published' => ['false', ''],
        ];
    }

    public function testAnErrorOfTheReleaseCheckDoesNotCreateAMirrorRelease(): void
    {
        $this->assertSame(0, $this->pin()[0]);
        $this->prepareMirror();
        $this->sh('echo "error connecting to api.github.com" > ../fake/view-error');

        [$code, $output] = $this->sh('bash bin/build-ext-mirror.sh --push v1.2.3');

        $this->assertNotSame(0, $code, $output);
        $this->assertStringContainsString('cannot read the release v1.2.3', $output);
        $this->assertFileDoesNotExist($this->dir . '/fake/released');
    }

    #[DataProvider('mirrorReleases')]
    public function testTheMirrorIsTaggedOnlyWithEveryZip(string $breakIt, bool $published): void
    {
        $this->assertSame(0, $this->pin()[0]);
        $this->prepareMirror();
        $this->sh($breakIt);

        [$code, $output] = $this->sh('bash bin/build-ext-mirror.sh --push v1.2.3');

        $this->assertSame($published, $code === 0, $output);
        $tags = trim($this->sh('git -C ../fake/mirror.git tag')[1]);
        $this->assertSame($published ? 'v1.2.3' : '', $tags, $output);
        $this->assertSame($published, is_file($this->dir . '/fake/released'), $output);
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function mirrorReleases(): array
    {
        return [
            'complete' => ['true', true],
            'a missing zip' => ['mv ../fake/assets/php_scanmeqr-v1.2.3_php8.5-arm64-linux-musl-nts.zip ../moved', false],
            'another zip' => ['echo x > ../fake/assets/php_scanmeqr-v1.2.3_php8.4-x86_64-linux-glibc-nts.zip', false],
        ];
    }

    /** A committed checkout with fake sources and build tools, a bare mirror and a ScanMePHP release */
    private function prepareMirror(): void
    {
        $files = [
            'php-ext/config.m4', 'php-ext/scanme_qr.c', 'php-ext/native_encoder.c', 'php-ext/native_encoder.h',
            'php-ext/tests/001.phpt', 'clib/src/encoder.cpp', 'clib/src/mask_kernel_avx512.cpp',
            'clib/src/encoder.hpp', 'clib/src/simd/kernel.hpp', 'clib/include/scanme_qr.h', 'LICENSE',
        ];
        foreach ([...$files, 'php-ext/composer.json', 'php-ext/php_scanme_qr.h', 'bin/build-ext-mirror.sh'] as $file) {
            if (!is_dir(\dirname($this->dir . '/repo/' . $file))) {
                mkdir(\dirname($this->dir . '/repo/' . $file), 0777, true);
            }
        }
        foreach ($files as $file) {
            file_put_contents($this->dir . '/repo/' . $file, "x\n");
        }
        file_put_contents($this->dir . '/repo/php-ext/composer.json', '{}');
        file_put_contents($this->dir . '/repo/php-ext/php_scanme_qr.h', "#define PHP_SCANME_QR_VERSION \"1.2.3\"\n");
        copy(__DIR__ . '/../bin/build-ext-mirror.sh', $this->dir . '/repo/bin/build-ext-mirror.sh');

        mkdir($this->dir . '/fake/assets');
        foreach (self::ASSETS as $asset) {
            file_put_contents($this->dir . '/fake/assets/' . $asset, 'binary ' . $asset);
        }
        $tools = [
            'phpize' => 'printf "#!/bin/sh\n" > configure; chmod +x configure',
            'make' => 'exit 0',
            'gh' => <<<'SH'
                case "$1 $2" in
                    "repo clone") git clone -q "$FAKE/mirror.git" "$4" ;;
                    "release download") cp "$FAKE/assets/$7" "$9/" ;;
                    "release view")
                        [ -f "$FAKE/draft" ] && exec cat "$FAKE/draft"
                        cat "$FAKE/view-error" 2>/dev/null || echo "release not found"
                        exit 1 ;;
                    "release create" | "release upload" | "release edit")
                        [ ! -e "$FAKE/fail-release" ] && echo "$2" >> "$FAKE/released" ;;
                    *) exit 1 ;;
                esac
                SH,
        ];
        foreach ($tools as $name => $body) {
            file_put_contents($this->dir . '/fake/bin/' . $name, "#!/usr/bin/env bash\n" . $body . "\n");
            chmod($this->dir . '/fake/bin/' . $name, 0755);
        }
        file_put_contents($this->dir . '/home/.gitconfig', "[user]\nname = t\nemail = t@t\n");
        $this->sh('git init -q --bare ../fake/mirror.git && git add -A && git commit -qm release');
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
