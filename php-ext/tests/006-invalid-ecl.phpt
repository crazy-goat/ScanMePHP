--TEST--
encodeRaw()/encodeMatrix() reject a level outside 0-3 instead of crashing
--EXTENSIONS--
scanmeqr
--FILE--
<?php
// 1 << 32 is 0 after a cast to a 32-bit int.
enum Ecl: int { case Negative = -1; case Four = 4; case Huge = 1000000; case Wraps = 1 << 32; }

$encoder = new CrazyGoat\ScanMePHP\NativeEncoderCore();

foreach (['encodeRaw', 'encodeMatrix'] as $method) {
    foreach (Ecl::cases() as $ecl) {
        try {
            $encoder->$method('HELLO', $ecl);
            echo "$method {$ecl->name}: no exception\n";
        } catch (Exception $e) {
            echo "$method {$ecl->name}: ", $e->getMessage(), "\n";
        }
    }
}
?>
--EXPECT--
encodeRaw Negative: ErrorCorrectionLevel must be an integer backed enum with a value from 0 to 3
encodeRaw Four: ErrorCorrectionLevel must be an integer backed enum with a value from 0 to 3
encodeRaw Huge: ErrorCorrectionLevel must be an integer backed enum with a value from 0 to 3
encodeRaw Wraps: ErrorCorrectionLevel must be an integer backed enum with a value from 0 to 3
encodeMatrix Negative: ErrorCorrectionLevel must be an integer backed enum with a value from 0 to 3
encodeMatrix Four: ErrorCorrectionLevel must be an integer backed enum with a value from 0 to 3
encodeMatrix Huge: ErrorCorrectionLevel must be an integer backed enum with a value from 0 to 3
encodeMatrix Wraps: ErrorCorrectionLevel must be an integer backed enum with a value from 0 to 3
