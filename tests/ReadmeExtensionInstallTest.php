<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * Pin the README extension install steps to what the release publishes and what
 * PHP can load. See GitHub issue #144.
 */
class ReadmeExtensionInstallTest extends TestCase
{
    public function testExtensionBinaryNamesMatchTheReleaseAssets(): void
    {
        preg_match_all('/php-ext-(?:linux|macos)-[A-Za-z0-9_.-]+?\.so/', $this->readme(), $matches);

        $this->assertNotEmpty($matches[0]);
        foreach ($matches[0] as $name) {
            // release-build.yml names the assets with a dotted PHP version.
            $this->assertMatchesRegularExpression('/-php\d+\.\d+\.so$/', $name);
        }
    }

    public function testManualInstallCopiesTheBinaryUnderTheNamePhpLoads(): void
    {
        $this->assertMatchesRegularExpression(
            '/cp php-ext-\S+\.so "\$\(php-config --extension-dir\)\/scanmeqr\.so"/',
            $this->readme()
        );
    }

    private function readme(): string
    {
        return (string) file_get_contents(dirname(__DIR__) . '/README.md');
    }
}
