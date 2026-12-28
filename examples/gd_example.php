<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use CrazyGoat\ScanMePHP\Renderer\GdFormat;
use CrazyGoat\ScanMePHP\Renderer\GdRenderer;
use CrazyGoat\ScanMePHP\Renderer\Options\GdOptions;
use CrazyGoat\ScanMePHP\Scanme;

echo "=== ScanMePHP - GD example (needs ext-gd) ===\n\n";

if (!extension_loaded('gd')) {
    echo "ext-gd is not loaded, nothing to do.\n\nDone.\n";
    exit(0);
}

$symbol = Scanme::create()->generate('https://github.com/crazy-goat/ScanMePHP', 'qrcode');
$directory = __DIR__ . '/generated-assets';
if (!is_dir($directory)) {
    mkdir($directory);
}

foreach ([GdFormat::Png, GdFormat::Jpeg, GdFormat::Webp] as $format) {
    $file = 'qrcode_gd.' . strtolower($format->name);
    $options = new GdOptions(foregroundColor: '#1A237E', label: 'ScanMePHP');
    file_put_contents($directory . '/' . $file, (new GdRenderer($format))->render($symbol, $options));
    echo "Saved to examples/generated-assets/{$file}\n";
}

echo "\nDone.\n";
