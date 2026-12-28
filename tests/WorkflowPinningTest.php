<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Tests;

use PHPUnit\Framework\TestCase;

class WorkflowPinningTest extends TestCase
{
    public function testActionsArePinnedToACommitSha(): void
    {
        $unpinned = [];
        foreach ((array) glob(__DIR__ . '/../.github/workflows/*.yml') as $file) {
            preg_match_all('/^[\s-]*uses:\s*(\S+)(.*)$/m', (string) file_get_contents((string) $file), $matches, PREG_SET_ORDER);
            foreach ($matches as [, $action, $comment]) {
                // The reusable workflows of the organization follow main on purpose.
                if (str_starts_with($action, 'crazy-goat/.github/')) {
                    continue;
                }
                if (!preg_match('/@[0-9a-f]{40}$/', $action) || !preg_match('/#\s*v?\d+\.\d+\.\d+/', $comment)) {
                    $unpinned[] = basename((string) $file) . ': ' . $action;
                }
            }
        }

        $this->assertSame([], $unpinned);
    }

    public function testContainerImagesArePinnedToADigest(): void
    {
        $workflow = (string) file_get_contents(__DIR__ . '/../.github/workflows/release-build.yml');
        preg_match_all('/\bcontainer: \'?((?:ubuntu|alpine):[^\',\s}]+)/', $workflow, $matches);

        $this->assertNotSame([], $matches[1]);
        $this->assertSame([], preg_grep('/^[a-z]+:[\d.]+@sha256:[0-9a-f]{64}$/', $matches[1], PREG_GREP_INVERT));
    }

    public function testEveryDownloadedToolIsCheckedAgainstASha256(): void
    {
        $workflow = (string) file_get_contents(__DIR__ . '/../.github/workflows/ci.yml');

        $this->assertSame(
            preg_match_all('/\bcurl -/', $workflow),
            preg_match_all('/\becho "[0-9a-f]{64}  [^"]+" \| sha256sum -c -/', $workflow)
        );
    }
}
