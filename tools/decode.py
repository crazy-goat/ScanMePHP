#!/usr/bin/env python3
"""Decode an image with zxing-cpp and report what a real scanner sees.

The PHP tests compare the encoders with each other and with fixtures. This
script is the outside opinion: zxing-cpp is an independent decoder.

Usage:  decode.py <image>
Output: one JSON object: {"symbols": [{"format", "bytes", "valid"}]}
"""
import json
import sys

import zxingcpp
from PIL import Image


def main(argv: list[str]) -> int:
    results = zxingcpp.read_barcodes(Image.open(argv[0]).convert("L"))
    print(json.dumps({
        "symbols": [
            {"format": str(r.format), "bytes": list(r.bytes), "valid": r.valid}
            for r in results
        ],
    }))
    return 0


if __name__ == "__main__":
    sys.exit(main(sys.argv[1:]))
