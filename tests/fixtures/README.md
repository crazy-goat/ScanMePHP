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
