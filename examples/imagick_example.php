<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use CrazyGoat\ScanMePHP\Exception\RenderException;
use CrazyGoat\ScanMePHP\Renderer\ImagickFormat;
use CrazyGoat\ScanMePHP\Renderer\ImagickRenderer;
use CrazyGoat\ScanMePHP\Renderer\Options\ImagickOptions;
use CrazyGoat\ScanMePHP\Scanme;

echo "=== ScanMePHP - Imagick example (needs ext-imagick) ===\n\n";

if (!extension_loaded('imagick')) {
    echo "ext-imagick is not loaded, nothing to do.\n\nDone.\n";
    exit(0);
}

$symbol = Scanme::create()->generate('https://github.com/crazy-goat/ScanMePHP', 'qrcode');
$directory = __DIR__ . '/generated-assets';
if (!is_dir($directory)) {
    mkdir($directory);
}

foreach ([ImagickFormat::Png, ImagickFormat::Tiff, ImagickFormat::Pdf] as $format) {
    $file = 'qrcode_imagick.' . strtolower($format->name);
    $options = new ImagickOptions(foregroundColor: '#1A237E', label: 'ScanMePHP');
    try {
        file_put_contents($directory . '/' . $file, (new ImagickRenderer($format))->render($symbol, $options));
        echo "Saved to examples/generated-assets/{$file}\n";
    } catch (RenderException $e) {
        // Some ImageMagick packages disable PDF, and a label needs a font.
        echo "Skipped {$file}: {$e->getMessage()}\n";
    }
}

echo "\nDone.\n";
