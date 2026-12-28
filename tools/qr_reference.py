#!/usr/bin/env python3
"""Regenerate the QR fixture from Nayuki's qrcodegen.

Writes tests/fixtures/qr_reference.csv.

This one was added late, and the reason is worth recording. QR is the oldest
code in this library, and its fixture predates the rule that every symbology is
compared against an encoder we did not write. What the file held was our own
output, frozen — a regression fixture, which catches a change but cannot catch
a mistake that was there from the start. Every other symbology had a real
oracle behind it; QR, the one with four backends and a C++ core, did not.

The payload list is the one that was already there: 443 URLs, the shape this
library is most used for, each at all four error correction levels.

**The mask is recorded, not compared.** Masking is where conforming encoders
legitimately disagree: ISO/IEC 18004 clause 7.8.3 says to score all eight and
take the lowest, but the rules — chiefly rule 3, the 1:1:3:1:1 pattern — are
read differently in practice and ties are ordinary. Over sixty random byte
payloads, zxing-cpp and qrcodegen produce the same modules eight times. All
eight maskings carry identical data and every one of them scans. So the fixture
carries the mask qrcodegen chose and the test pins ours to it, which leaves the
comparison covering everything the encoder actually decides: the version, the
mode and character count, the codewords, the error correction, the block
interleaving and the module placement.

That leaves two questions this file does not answer, and they have tests of
their own rather than being left to the reader:

  - Whether our *automatic* mask choice is sane — QrMaskOptionTest asserts it
    is always one of the eight, and the decoder round trip scans all eight.
  - Whether the other three backends agree with the one compared here —
    QrBackendAgreementTest compares them module for module against it, which
    is what carries this oracle through to the native core.

qrcodegen's boostecl is switched off: it would silently raise the error
correction level whenever the data still fit, changing the codewords while
leaving the version and size alone.

The script also writes three generated sets: qr_reference_modes.csv (Numeric,
Alphanumeric and Kanji at exact capacity, every version and level), qr_reference_versions.csv (every
version and level, with one payload that fills the symbol to exact capacity and
one shorter payload that needs pad codewords) and qr_capacities.csv (the byte
mode capacity of every version and level).

Run with:  composer reference:qr
"""
import base64
import csv
import hashlib
import pathlib
import random
import sys

try:
    from qrcodegen import QrCode, QrSegment
except ImportError:
    sys.exit("qrcodegen is missing — run: composer decoders:install")

ROOT = pathlib.Path(__file__).resolve().parent.parent
FIXTURE = ROOT / "tests" / "fixtures" / "qr_reference.csv"
PAYLOADS = ROOT / "tools" / "qr_reference_payloads.txt"

VERSIONS_FIXTURE = ROOT / "tests" / "fixtures" / "qr_reference_versions.csv"
CAPACITIES = ROOT / "tests" / "fixtures" / "qr_capacities.csv"
MODES = ROOT / "tests" / "fixtures" / "qr_reference_modes.csv"

ALPHANUMERIC = b"0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ $%*+-./:"
# Shift JIS: the two examples of ISO/IEC 18004 and the ends of both ranges.
KANJI = bytes.fromhex("935fe4aa81409ffce040ebbf")

LEVELS = {
    "L": QrCode.Ecc.LOW,
    "M": QrCode.Ecc.MEDIUM,
    "Q": QrCode.Ecc.QUARTILE,
    "H": QrCode.Ecc.HIGH,
}


def modules(qr: QrCode) -> str:
    size = qr.get_size()
    return "".join(
        "1" if qr.get_module(x, y) else "0"
        for y in range(size)
        for x in range(size)
    )


def encode(payload: bytes, ecc) -> QrCode:
    # One byte segment, as this library does. qrcodegen would otherwise
    # split the text into modes that we do not use. boostecl would raise the
    # level when the data still fits.
    return QrCode.encode_segments(
        [QrSegment.make_bytes(payload)], ecc, boostecl=False
    )


def byte_capacity(version: int, ecc) -> int:
    """Largest byte segment that qrcodegen fits into the symbol (ISO 18004 Table 7)."""
    bits = QrCode._get_num_data_codewords(version, ecc) * 8
    # 4 bit mode indicator and an 8 or 16 bit character count.
    return (bits - 4 - (8 if version <= 9 else 16)) // 8


def generated_payload(kind: str, length: int, rng: random.Random) -> bytes:
    """A payload of exactly this many bytes."""
    if kind == "digits":
        return "".join(rng.choices("0123456789", k=length)).encode()
    if kind == "alphanumeric":
        alphabet = "0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ $%*+-./:"
        return "".join(rng.choices(alphabet, k=length)).encode()
    if kind == "utf-8":
        text = b""
        while True:
            char = rng.choice("a\u017c\u00f3\u0142\u0107\u20ac\u65e5\u672c\U0001F600 ").encode("utf-8")
            if len(text) + len(char) > length:
                return text + b"." * (length - len(text))
            text += char
    # Binary: random bytes, always with at least one NUL.
    data = bytearray(rng.randbytes(length))
    data[length // 2] = 0
    return bytes(data)


def write_versions() -> int:
    rng = random.Random(126)
    kinds = ["digits", "alphanumeric", "utf-8", "binary"]
    lines = ["payload_base64,ecl,version,size,bits"]
    for version in range(1, 41):
        for index, (name, ecc) in enumerate(LEVELS.items()):
            # Rotate, so that every kind meets every level.
            kind = kinds[(version + index) % len(kinds)]
            capacity = byte_capacity(version, ecc)
            previous = byte_capacity(version - 1, ecc) if version > 1 else 0
            # Just too long for the previous version, so it needs many pad codewords.
            for length in (previous + 3, capacity):
                payload = generated_payload(kind, length, rng)
                qr = encode(payload, ecc)
                if qr.get_version() != version:
                    sys.exit(f"{length} bytes do not give version {version}-{name}")
                encoded = base64.b64encode(payload).decode("ascii")
                lines.append(f"{encoded},{name},{version},{qr.get_size()},{modules(qr)}")

    VERSIONS_FIXTURE.write_text("\n".join(lines) + "\n", newline="\n")
    return len(lines) - 1


def write_capacities() -> None:
    lines = ["version,ecl,bytes"]
    for version in range(1, 41):
        for name, ecc in LEVELS.items():
            lines.append(f"{version},{name},{byte_capacity(version, ecc)}")
    CAPACITIES.write_text("\n".join(lines) + "\n", newline="\n")


def kanji_segment(data: bytes) -> QrSegment:
    """qrcodegen has no Kanji factory, so pack the 13 bit values of ISO 18004 here."""
    bits = []
    for high, low in zip(data[::2], data[1::2]):
        value = (high << 8 | low) - (0x8140 if high <= 0x9F else 0xC140)
        value = (value >> 8) * 0xC0 + (value & 0xFF)
        bits += [(value >> i) & 1 for i in range(12, -1, -1)]
    return QrSegment(QrSegment.Mode.KANJI, len(data) // 2, bits)


def write_modes() -> int:
    """Numeric, Alphanumeric and Kanji symbols, each filled to exact capacity.

    The payload is an alphabet repeated to `characters`, and only a hash of the
    modules is stored, to keep the file small.
    """
    modes = {
        # name: (alphabet, bytes per character, factory)
        "Numeric": (b"0123456789", 1, lambda d: QrSegment.make_numeric(d.decode())),
        "Alphanumeric": (ALPHANUMERIC, 1, lambda d: QrSegment.make_alphanumeric(d.decode())),
        "Kanji": (KANJI, 2, kanji_segment),
    }
    lines = ["mode,ecl,version,characters,sha256"]
    for mode, (alphabet, width, segment) in modes.items():
        for version in range(1, 41):
            for name, ecc in LEVELS.items():
                bits = QrCode._get_num_data_codewords(version, ecc) * 8
                characters, too_many = 0, 8000
                while too_many - characters > 1:
                    middle = (characters + too_many) // 2
                    length = middle * width
                    data = (alphabet * (length // len(alphabet) + 1))[:length]
                    used = QrSegment.get_total_bits([segment(data)], version)
                    if used is None or used > bits:
                        too_many = middle
                    else:
                        characters = middle
                length = characters * width
                data = (alphabet * (length // len(alphabet) + 1))[:length]
                qr = QrCode.encode_segments([segment(data)], ecc, boostecl=False)
                if qr.get_version() != version:
                    sys.exit(f"{characters} {mode} characters do not give version {version}-{name}")
                digest = hashlib.sha256(modules(qr).encode()).hexdigest()
                lines.append(f"{mode},{name},{version},{characters},{digest}")

    MODES.write_text("\n".join(lines) + "\n", newline="\n")
    return len(lines) - 1


def main() -> int:
    payloads = [line for line in PAYLOADS.read_text().splitlines() if line]
    if not payloads:
        sys.exit(f"no payloads in {PAYLOADS}")

    rows = []
    for payload in payloads:
        for name, ecc in LEVELS.items():
            qr = encode(payload.encode("utf-8"), ecc)
            rows.append(
                {
                    "url": payload,
                    "ecl": name,
                    "version": qr.get_version(),
                    "size": qr.get_size(),
                    "mask": qr.get_mask(),
                    "bits": modules(qr),
                }
            )

    with FIXTURE.open("w", newline="") as handle:
        writer = csv.DictWriter(
            handle, fieldnames=["url", "ecl", "version", "size", "mask", "bits"]
        )
        writer.writeheader()
        writer.writerows(rows)

    print(f"{FIXTURE.relative_to(ROOT)}: {len(rows)} rows from {len(payloads)} payloads")
    print(f"{write_versions()} rows with generated payloads")
    write_capacities()
    print(f"{write_modes()} rows in the other modes")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
