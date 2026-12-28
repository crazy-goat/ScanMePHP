<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Tests;

use CrazyGoat\ScanMePHP\Symbology;
use CrazyGoat\ScanMePHP\Tests\Support\Decoder;
use CrazyGoat\ScanMePHP\Tests\Support\ScansBack;
use PHPUnit\Framework\TestCase;

final class DecoderHelperTest extends TestCase
{
    use ScansBack;

    /**
     * A child process with its own temp directory, so that no other test can
     * add files to the directory that is checked.
     */
    public function testDecodingLeavesNoTemporaryFilesBehind(): void
    {
        $this->requireDecoder();

        $directory = sys_get_temp_dir() . '/scanme-leak-' . bin2hex(random_bytes(8));
        $input = $directory . '.input';
        mkdir($directory);

        try {
            file_put_contents($input, $this->renderForScanning('LEAK', Symbology::Code128->value));

            $code = sprintf(
                'require %s; echo %s::decode(file_get_contents(%s))[0]["text"];',
                var_export(Decoder::repositoryRoot() . '/vendor/autoload.php', true),
                Decoder::class,
                var_export($input, true),
            );
            exec(sprintf(
                '%s -d %s -r %s 2>&1',
                escapeshellarg(PHP_BINARY),
                escapeshellarg('sys_temp_dir=' . $directory),
                escapeshellarg($code),
            ), $output, $status);

            self::assertSame(0, $status, implode("\n", $output));
            self::assertSame(['LEAK'], $output);
            self::assertSame([], array_values(array_diff(scandir($directory) ?: [], ['.', '..'])));
        } finally {
            foreach (array_diff(scandir($directory) ?: [], ['.', '..']) as $file) {
                unlink($directory . '/' . $file);
            }

            rmdir($directory);
            @unlink($input);
        }
    }
}
