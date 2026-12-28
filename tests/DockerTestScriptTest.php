<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * docker/test.sh with a fake docker in PATH.
 */
class DockerTestScriptTest extends TestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function phpVersions(): iterable
    {
        yield '8.4' => ['8.4', 'cli'];
        yield '8.5' => ['8.5', 'cli'];
        // The default tags of the official image are ZTS since 8.6, and CI is NTS
        yield '8.6' => ['8.6', 'nts'];
    }

    #[DataProvider('phpVersions')]
    public function testBuildAsksForANonThreadSafeImage(string $version, string $variant): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            $this->markTestSkipped('needs bash');
        }

        $dir = sys_get_temp_dir() . '/scanme_docker_test_' . uniqid();
        mkdir($dir);
        file_put_contents($dir . '/docker', "#!/bin/sh\necho \"$@\"\n");
        chmod($dir . '/docker', 0755);

        try {
            $output = (string) shell_exec(sprintf(
                'PATH=%s:"$PATH" SCANMEPHP_PHP=%s bash %s build 2>&1',
                escapeshellarg($dir),
                escapeshellarg($version),
                escapeshellarg(__DIR__ . '/../docker/test.sh')
            ));
        } finally {
            unlink($dir . '/docker');
            rmdir($dir);
        }

        $this->assertStringContainsString("--build-arg PHP_VERSION=$version ", $output);
        $this->assertStringContainsString("--build-arg PHP_VARIANT=$variant ", $output);
    }
}
