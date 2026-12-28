#!/usr/bin/env python3
"""Regenerate tests/fixtures/qr_reference.csv with Nayuki's qrcodegen.

The fixture must come from an encoder we did not write. Otherwise a mistake
shared by our encoders becomes the expected result.

The payloads are in qr_reference_payloads.txt, each at all four error
correction levels. The mask is qrcodegen's automatic choice.

Run with:  composer reference:qr
"""
import pathlib
import sys

try:
    from qrcodegen import QrCode, QrSegment
except ImportError:
    sys.exit("qrcodegen is missing: run composer decoders:install")

ROOT = pathlib.Path(__file__).resolve().parent.parent
FIXTURE = ROOT / "tests" / "fixtures" / "qr_reference.csv"
PAYLOADS = ROOT / "tools" / "qr_reference_payloads.txt"

LEVELS = {
    "L": QrCode.Ecc.LOW,
    "M": QrCode.Ecc.MEDIUM,
    "Q": QrCode.Ecc.QUARTILE,
    "H": QrCode.Ecc.HIGH,
}


def main() -> int:
    payloads = [line for line in PAYLOADS.read_text().splitlines() if line]
    lines = ["url,ecl,version,size,bits"]
    for payload in payloads:
        # One byte segment, as this library does. qrcodegen would otherwise
        # split the text into modes that we do not use.
        segments = [QrSegment.make_bytes(payload.encode("utf-8"))]
        quoted = '"' + payload.replace('"', '""') + '"'
        for name, ecc in LEVELS.items():
            # boostecl would raise the level when the data still fits.
            qr = QrCode.encode_segments(segments, ecc, boostecl=False)
            size = qr.get_size()
            bits = "".join(
                "1" if qr.get_module(x, y) else "0"
                for y in range(size)
                for x in range(size)
            )
            lines.append(f"{quoted},{name},{qr.get_version()},{size},{bits}")

    FIXTURE.write_text("\n".join(lines) + "\n", newline="\n")
    print(f"{len(lines) - 1} rows from {len(payloads)} payloads")
    return 0


if __name__ == "__main__":
    sys.exit(main())
