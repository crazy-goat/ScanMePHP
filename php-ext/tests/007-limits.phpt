--TEST--
encodeRaw()/encodeMatrix() take up to 2953 bytes and reject empty and longer data
--EXTENSIONS--
scanmeqr
--FILE--
<?php
enum Ecl: int { case Low = 0; }

$encoder = new CrazyGoat\ScanMePHP\NativeEncoderCore();

$r = $encoder->encodeRaw(str_repeat('a', 2953), Ecl::Low);
printf("v%d size=%d modules=%d\n", $r['version'], $r['size'], count($r['data']));

foreach (['encodeRaw', 'encodeMatrix'] as $method) {
    foreach (['empty' => '', 'too long' => str_repeat('a', 2954)] as $name => $data) {
        try {
            $encoder->$method($data, Ecl::Low);
            echo "$method $name: no exception\n";
        } catch (Exception $e) {
            echo "$method $name: ", $e->getMessage(), "\n";
        }
    }
}
?>
--EXPECT--
v40 size=177 modules=31329
encodeRaw empty: Failed to encode QR code
encodeRaw too long: Failed to encode QR code
encodeMatrix empty: Failed to encode QR code
encodeMatrix too long: Failed to encode QR code
