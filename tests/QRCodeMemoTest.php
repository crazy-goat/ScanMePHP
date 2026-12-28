<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Tests;

use CrazyGoat\ScanMePHP\Matrix;
use CrazyGoat\ScanMePHP\QRCode;
use CrazyGoat\ScanMePHP\QRCodeConfig;
use CrazyGoat\ScanMePHP\RendererInterface;
use CrazyGoat\ScanMePHP\RenderOptions;
use PHPUnit\Framework\TestCase;

class QRCodeMemoTest extends TestCase
{
    public function testRendererRunsOncePerInstance(): void
    {
        $renderer = $this->createMock(RendererInterface::class);
        $renderer->expects($this->exactly(2))
            ->method('render')
            ->willReturnCallback(static fn (Matrix $matrix, RenderOptions $options): string => 'out ' . $options->margin);
        $renderer->method('getContentType')->willReturn('text/plain');

        $first = new QRCode('https://example.com', new QRCodeConfig(engine: $renderer));
        $second = new QRCode('https://example.com', new QRCodeConfig(engine: $renderer, margin: 1));
        $file = (string) tempnam(sys_get_temp_dir(), 'qr');

        try {
            $this->assertSame('out 4', $first->render());
            $this->assertSame('out 4', (string) $first);
            $this->assertSame(base64_encode('out 4'), $first->toBase64());
            $this->assertSame('data:text/plain;base64,' . base64_encode('out 4'), $first->getDataUri());
            $first->saveToFile($file);
            $this->assertStringEqualsFile($file, 'out 4');
            // Another instance with the same renderer and other options renders again.
            $this->assertSame('out 1', $second->render());
            $this->assertSame(base64_encode('out 1'), $second->toBase64());
        } finally {
            unlink($file);
        }
    }
}
