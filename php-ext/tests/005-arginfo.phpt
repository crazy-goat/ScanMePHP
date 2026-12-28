--TEST--
encodeMatrix() declares a return type that names the Matrix class
--SKIPIF--
<?php if (!extension_loaded('scanmeqr')) die('skip extension not loaded'); ?>
--FILE--
<?php
$method = new ReflectionMethod('CrazyGoat\\ScanMePHP\\NativeEncoderCore', 'encodeMatrix');
echo $method->getReturnType()->getName(), "\n";
?>
--EXPECT--
CrazyGoat\ScanMePHP\Matrix
