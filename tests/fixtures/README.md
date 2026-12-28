# Test fixtures

## qr_reference.csv

Reference QR module matrices, one row per payload and error correction level. The `mask` column
records the mask qrcodegen chose; the test pins this library to it.
`tools/qr_reference.py` writes this file with Nayuki's
[qrcodegen](https://github.com/nayuki/QR-Code-generator) (version in
`tools/requirements.txt`), not with this library. Do not edit it by hand.

The payloads are in `tools/qr_reference_payloads.txt`. To regenerate:

```bash
composer decoders:install
composer reference:qr
```

## qr_reference_versions.csv

Every version (1-40) at every level, with two payloads for each pair: one fills
the symbol to its exact byte capacity, one is just too long for the version
before and needs pad codewords. The payload kinds (digits, the alphanumeric set, UTF-8,
random binary with NUL) rotate over the levels. The payload column is base64
(`payload_base64`), because CSV text cannot hold binary data safely.

## qr_capacities.csv

The byte mode capacity of every version and level (ISO/IEC 18004 Table 7), taken
from qrcodegen. It drives the `getMinimumVersion()` test and the `FastEncoder` and `FfiEncoder`
capacity tests.

## qr_reference_modes.csv

Numeric, Alphanumeric and Kanji symbols at exact capacity, every version and level. The test
rebuilds the payload from the alphabet and the character count, and compares the SHA-256 of the
module string. qrcodegen has no Kanji factory, so the script packs the Kanji bits itself (ISO/IEC
18004); `DecoderRoundTripTest` checks them with zxing-cpp.

The same script writes all these files; the generated payloads use a fixed seed.

The payloads of the other files are encoded in byte mode, digits and alphanumerics too, because
this is the default of the library.
