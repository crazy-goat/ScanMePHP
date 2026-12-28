<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use CrazyGoat\ScanMePHP\QRCode;
use CrazyGoat\ScanMePHP\QRCodeConfig;
use CrazyGoat\ScanMePHP\Renderer\ImagickFormat;
use CrazyGoat\ScanMePHP\Renderer\ImagickRenderer;

echo "=== ScanMePHP - Imagick QR Code Example (needs ext-imagick) ===\n\n";

foreach ([ImagickFormat::Png, ImagickFormat::Tiff, ImagickFormat::Pdf] as $format) {
    $config = new QRCodeConfig(
        engine: new ImagickRenderer($format),
        label: 'ScanMePHP',
        foregroundColor: '#1A237E',
    );
    $qr = new QRCode('https://github.com/crazy-goat/ScanMePHP', $config);

    $file = 'qrcode_imagick.' . strtolower($format->name);
    $qr->saveToFile(__DIR__ . '/generated-assets/' . $file);
    echo "Saved to examples/generated-assets/{$file}\n";
}

echo "\n=== Done! ===\n";
