<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use CrazyGoat\ScanMePHP\QRCode;
use CrazyGoat\ScanMePHP\QRCodeConfig;
use CrazyGoat\ScanMePHP\Renderer\GdFormat;
use CrazyGoat\ScanMePHP\Renderer\GdRenderer;

echo "=== ScanMePHP - GD QR Code Example (needs ext-gd) ===\n\n";

foreach ([GdFormat::Png, GdFormat::Jpeg, GdFormat::Webp] as $format) {
    $config = new QRCodeConfig(
        engine: new GdRenderer($format),
        label: 'ScanMePHP',
        foregroundColor: '#1A237E',
    );
    $qr = new QRCode('https://github.com/crazy-goat/ScanMePHP', $config);

    $file = 'qrcode_gd.' . strtolower($format->name);
    $qr->saveToFile(__DIR__ . '/generated-assets/' . $file);
    echo "Saved to examples/generated-assets/{$file}\n";
}

echo "\n=== Done! ===\n";
