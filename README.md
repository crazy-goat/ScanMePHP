# ScanMePHP

**A universal barcode library for PHP — with optional native C++ acceleration for QR.**

Thirty-one symbologies, seven output formats, one call. No dependencies, no GD, no
Imagick, no extensions required — then go **7–9× faster** on QR with a single
C++ library if you generate them in volume.

QR encoding algorithms are based on [Nayuki's QR Code generator](https://www.nayuki.io/page/qr-code-generator-library).

```php
use CrazyGoat\ScanMePHP\Scanme;

$scanme = Scanme::create();

echo $scanme->render('https://example.com', 'qrcode', 'svg');
echo $scanme->render('5901234123457', 'ean13', 'png');
```

## Why ScanMePHP?

**📇 Thirty-one symbologies, one API**

| Symbology | Accepts | Notes |
| --- | --- | --- |
| `qrcode` | any byte string, up to 2953 bytes | v1–v40, error correction L/M/Q/H |
| `data-matrix` | any byte string, up to 1556 bytes | ECC200, square or rectangular |
| `code128` | printable ASCII | automatic set switching |
| `code39` | digits, A-Z, space and `-.$/+%` | optional modulo-43 check character |
| `code39ext` | any ASCII | the same bars, lowercase and control bytes as escape pairs |
| `code93` | any ASCII | denser than Code 39, two mandatory check characters |
| `codabar` | digits and `-$:/.+` | library cards, blood bank labels; delimiters are options |
| `ean13` | 12 digits, or 13 with a check digit | the retail default |
| `ean8` | 7 digits, or 8 with a check digit | for packaging that cannot carry an EAN-13 |
| `upc-a` | 11 digits, or 12 with a check digit | bit for bit an EAN-13 with a leading zero |
| `upc-e` | 7 or 8 digits, or a UPC-A that compresses | zero-suppressed, parity-carried check digit |
| `itf` | an even number of digits | interleaved 2 of 5, the densest pure-digit linear code |
| `itf14` | 13 digits, or 14 with a check digit | the GTIN-14 on a shipping case, bearer bar included |
| `ean2` | exactly 2 digits | add-on: a periodical's issue number |
| `ean5` | exactly 5 digits | add-on: a book's list price |
| `micro-qr` | up to 35 digits, 21 alphanumeric characters or 15 bytes | M1–M4 |
| `rmqr` | up to 361 digits, 219 alphanumeric characters or 150 bytes | rectangular Micro QR, error correction M or H |
| `gs1-qr` | GS1 element strings | QR with the GS1 mode indicator |
| `gs1-128` | GS1 element strings | Code 128 bars with FNC1 separators |
| `gs1-data-matrix` | GS1 element strings | Data Matrix with FNC1 separators |
| `aztec` | any byte string, up to roughly 1900 bytes | needs no quiet zone |
| `pdf417` | any byte string, up to 2710 digits, 1850 text characters or 1108 bytes | stacked linear rows |
| `maxicode` | any byte string, up to 93 codewords | hexagonal modules |
| `databar-omni` | 13 digits, or 14 with a check digit | GS1 DataBar Omnidirectional |
| `databar-limited` | 13 digits starting 0 or 1, or 14 with a check digit | a narrower DataBar |
| `databar-expanded` | GS1 element strings, up to 22 symbol characters | one row |
| `databar-expanded-stacked` | GS1 element strings, up to 22 symbol characters | several rows |
| `rm4scc` | 1 to 50 digits and capital letters | four-state postal code |
| `kix` | 1 to 18 digits and capital letters | four-state postal code |
| `intelligent-mail` | 20 tracking digits, then 0, 5, 9 or 11 routing digits | four-state postal code |
| `australia-post` | an 8-digit sorting code, optionally with customer information | four-state postal code |

Adding your own is a first-class path, not a fork: implement one interface,
register it, and it resolves by name and alias like everything else.

**🎨 Seven output formats**

SVG, PNG (pure PHP, 1-bit), HTML (div/table) and three terminal styles. Works
in browsers, emails, print and an SSH session.

**✅ Verified against an independent decoder**

Every symbology in this library is round-tripped through
[zxing-cpp](https://github.com/zxing-cpp/zxing-cpp) on every CI build: a real
scanner reads the payload back out of a rendered PNG. Checking an encoder
against tables transcribed from the same standard it implements cannot catch a
table that is wrong in the same direction as its test — and a barcode that is
wrong but scannable fails at the till, not in the suite.

**🚀 Blazing fast on QR — three tiers**
- **Fast pure PHP**: bitwise mask selection and packed Reed–Solomon — a v10 code in ~60 µs with the JIT, no extensions needed
- **Native C++ via FFI / extension**: another 6–8× (a v10 code in ~8–9 µs); SIMD mask selection with runtime AVX2/AVX-512 dispatch on x86-64, NEON on arm64
- **Portable fallback**: works on any PHP 8.4+, 32-bit or 64-bit

Auto-selects the fastest encoder available — no configuration needed. The
linear symbologies are pure PHP throughout and cost microseconds either way.

**📦 Zero dependencies**
- No Composer packages to install
- No GD, Imagick, or extensions required
- Single `composer require`, instant barcodes

**🔧 Type-safe by construction**
- Strict types, enums instead of magic strings, readonly option bags
- Incompatible symbology/renderer pairs are reported by name, never drawn wrong
- PHP 8.4+ idioms throughout

## Installation

```bash
composer require crazy-goat/scanmephp
```

## Security and Supply Chain

**This package can download native code during installation.** It is a Composer plugin that runs
when `composer require`, `install` or `update` installs or updates a tagged version of ScanMePHP. Composer asks once whether you trust it (`allow-plugins`).

**The download is opt-in.** You turn it on in your `composer.json`, with
`extra.scanmephp.native-binaries` or with a pinned SHA-256; the plugin does not ask again before a
download. Without that it starts no shell,
creates no directory and opens no connection, and prints one line with a link to
[Checksum Verification](#checksum-verification). It only removes a binary that is already in place
and cannot be verified.

With `COMPOSER_DISABLE_NETWORK` set, the plugin downloads nothing and prints one line. It still
removes a binary that cannot be verified. Before each download it prints the full URL and the target
path. v0.5.3 and older detect the platform (with a shell on Linux) and create the directories also
without a pin, ignore `COMPOSER_DISABLE_NETWORK`, and do not print the URL.

- **What and where from:** the `scanmeqr` PHP extension, or else the FFI library (needs
  `ext-ffi`), from `https://github.com/crazy-goat/ScanMePHP/releases/download/v<version>/`.
- **Where to:** `ext-binaries/` or `ffi-binaries/` in `vendor/crazy-goat/scanmephp/`.
- **Execution:** the plugin does not run the downloaded file. ScanMePHP loads the FFI library from
  `ffi-binaries/` when your code creates a QR code. PHP loads the extension only if you enable it.
- **Integrity:** every download must match a SHA-256 from `checksums.json` in the installed package,
  or from your own pin (see [Checksum Verification](#checksum-verification)).

Limits of the current protection:

- Releases up to v0.6.0 have no build attestation (see [Verifying a Download](#verifying-a-download)).
  Releases up to v0.6.0 have no `checksums.json`, so the setting does nothing
  with them. Releases up to v0.5.2 have no `checksums.txt` either: a pin that you compute from a
  download detects later changes only, not a release that was already bad.
- In v0.5.2 and older, a failed download can leave a broken file at the final path, which
  ScanMePHP then tries to load. Delete that file.
- In v0.5.3 and older, the plugin asks for a wrong extension file name (`php84`, not `php8.4`),
  so the extension is never downloaded ([#281](https://github.com/crazy-goat/ScanMePHP/issues/281)).
- The checksum is checked at install and update time, not when the file is loaded. v0.5.2 and
  older also keep an existing file that has no pinned checksum.

**Opt out:** run this before `composer require`:

```bash
composer config allow-plugins.crazy-goat/scanmephp false
```

`composer install --no-plugins` also works, but disables all plugins. Neither removes binaries
that are already in `vendor/`. To use native code without a download from releases,
[build the extension from source](#building-from-source), use [PIE](#installing-with-pie), or
[build the FFI library](#building-the-c-library-optional).

To report a vulnerability, see [SECURITY.md](SECURITY.md).

## Binary Auto-Download

When you install or update the package via Composer, and you have
[turned the download on](#checksum-verification), the plugin will:

1. Detect your platform (Linux glibc/musl). No release after v0.6.0 has a file for
   [macOS](#macos), so there the plugin downloads nothing
2. Try to download and install the PHP extension (`scanmeqr`) — the `native` backend of the QR generator.
   Releases have it only for non-thread-safe (NTS), non-debug PHP; on a ZTS build (for example
   FrankenPHP) or a debug build the plugin skips it
3. Fall back to FFI library if extension is not available
4. Use pure PHP encoder as final fallback — works on every 64-bit PHP 8.4+

If no binary matches your platform, the extension can be installed with
[PIE](#installing-with-pie): `pie install crazy-goat/qrcode-ext`.

#### Checksum Verification

A binary is downloaded to a temporary file, hashed with SHA-256 and compared with the checksum the
installer expects. It gets its final name (with mode 0644) only when it matches; after any failure
the temporary file is deleted. A binary that is already in
`vendor/crazy-goat/scanmephp/{ext,ffi}-binaries/` is checked the same way whenever the plugin runs,
that is when ScanMePHP is installed or updated — not on a plain `composer install` that leaves the
installed version alone. Verification is fail-closed: without a checksum for the requested version
and binary, nothing is kept.

To turn the download on, add one setting to **your** `composer.json`. You copy no checksum:

```json
{
    "extra": {
        "scanmephp": {
            "native-binaries": true
        }
    }
}
```

The plugin then uses `checksums.json` from the installed package, when that file is for the
installed version. The file ships with the package, and the release publishes exactly the binaries
that it names.

Without the setting and without a valid pin for the installed version, the plugin does not try to
download and prints one line. It does the same with the setting when the package has no checksum for
the installed version. With `COMPOSER_DISABLE_NETWORK` set (any value that PHP reads as true, as in
Composer), nothing is downloaded.

You can also pin checksums yourself, in `extra.scanmephp.checksums`. A pin is an opt-in too, and it
wins over `checksums.json`. With only a pin for another binary of that version, and without the
setting, the plugin prints which binary it wanted and does not request it. The installer never
trusts a digest that it fetched next to the binary that it checks. If the `COMPOSER` variable names
another file, put the setting or the pin in that file. Every release publishes the digests of all
its binaries in `checksums.txt`; releases up to v0.5.2 have none.

```bash
gh release download vX.Y.Z -p checksums.txt
grep libscanme_qr-linux-glibc checksums.txt   # "<digest>  <binary name>"
```

```json
{
    "extra": {
        "scanmephp": {
            "checksums": {
                "X.Y.Z": {
                    "libscanme_qr-linux-glibc-x86_64.so": "<the digest, first column only>"
                }
            }
        }
    }
}
```

Copy the 64-character digest only. A whole `sha256sum` line pasted as the value is a pin that never
matches, so every install deletes the binary and then refuses to download it again.

The same file verifies a manual download; check just what you have with
`sha256sum -c --ignore-missing checksums.txt` (Linux) or
`shasum -a 256 -c --ignore-missing checksums.txt` (macOS, for the files of v0.6.0 and older).

Without the setting or a pin, `composer install` installs no native code and the pure PHP encoder is used.

#### Verifying a Download

Every binary and PIE zip of a release after v0.6.0 has a keyless build provenance
[attestation](https://docs.github.com/en/actions/security-for-github-actions/using-artifact-attestations):
GitHub signs that `release-build.yml` of this repository built the file, and from which commit
(add `--source-digest <commit>` to check the commit too). To
check a file that you downloaded by hand (also a PIE zip from `crazy-goat/qrcode-ext`):

```bash
gh attestation verify libscanme_qr-linux-glibc-x86_64.so --repo crazy-goat/ScanMePHP \
    --signer-workflow crazy-goat/ScanMePHP/.github/workflows/release-build.yml
```

The Composer plugin does not need this check: the package carries the checksums in `checksums.json`,
and the release publishes only files that match them and have an attestation. An attestation shows
where a file was built. It does not show that the source is safe: whoever controls the repository
can also build and attest a file.

### macOS

Releases after v0.6.0 have no prebuilt files for macOS, and CI does not test on macOS. The library
works there in three ways:

- the pure PHP encoder, with nothing to install,
- the extension, built from source by [PIE](#installing-with-pie): `pie install crazy-goat/qrcode-ext`,
- the FFI library, from [a local build of `clib/`](#building-the-c-library-optional).

### PHP Extension Installation (Recommended)

The QR generator uses the PHP extension before the FFI library and pure PHP. The Composer plugin downloads it if you [turned the download on](#checksum-verification).

#### Auto-Download

With the download turned on, `composer install` or `composer update` makes the plugin:

1. Check if the `scanmeqr` extension is already loaded
2. Download the appropriate prebuilt binary for your platform (NTS, non-debug PHP only)
3. Tell you how to enable it: with [PIE](#installing-with-pie) (recommended), or by copying the file
   to the PHP extension directory, as in [Manual Installation](#manual-installation). Do not point
   `php.ini` at the file in `vendor/`: a Composer update removes it

#### Manual Installation

The recommended way to enable the extension is [PIE](#installing-with-pie):
`pie install crazy-goat/qrcode-ext`. To use a prebuilt binary instead:

1. Download the appropriate binary from [GitHub Releases](https://github.com/crazy-goat/ScanMePHP/releases):

| Platform | PHP 8.4 | PHP 8.5 | PHP 8.6 |
|----------|---------|---------|---------|
| Linux (glibc), x86_64 | `php-ext-linux-glibc-x86_64-php8.4.so` | `php-ext-linux-glibc-x86_64-php8.5.so` | `php-ext-linux-glibc-x86_64-php8.6.so` |
| Linux (glibc), arm64 | `php-ext-linux-glibc-arm64-php8.4.so` | `php-ext-linux-glibc-arm64-php8.5.so` | `php-ext-linux-glibc-arm64-php8.6.so` |
| Linux (musl/Alpine), x86_64 | `php-ext-linux-musl-x86_64-php8.4.so` | `php-ext-linux-musl-x86_64-php8.5.so` | `php-ext-linux-musl-x86_64-php8.6.so` |
| Linux (musl/Alpine), arm64 | `php-ext-linux-musl-arm64-php8.4.so` | `php-ext-linux-musl-arm64-php8.5.so` | `php-ext-linux-musl-arm64-php8.6.so` |
| macOS, Intel and Apple Silicon | none, use PIE (see [macOS](#macos)) | none, use PIE | none, use PIE |

Releases up to v0.6.0 have these files only for PHP 8.4 and, on Linux, only for x86_64. They also
have `php-ext-macos-{x86_64,arm64}-php8.4.so`; later releases have no file for macOS.
Releases up to v0.7.0 have no file for PHP 8.6.
The glibc files need glibc 2.34 or newer (Debian 12, Ubuntu 22.04).

Only the prebuilt extension depends on the PHP version. The FFI library is the same file for every
supported PHP version.

The musl binaries are built on Alpine (3.21 for PHP 8.4, 3.23 for PHP 8.5, 3.24 for PHP 8.6) and contain libstdc++, so
they need no extra package in the official `php` Alpine images.

> **Note:** Binaries are built for specific PHP versions due to ABI compatibility. Make sure to download the binary matching your PHP version (check with `php -v`). They work only with non-thread-safe (NTS), non-debug PHP. `php -v` shows `ZTS` or `DEBUG` for the other builds. The default official `php:8.6` Docker images are ZTS: use an `nts` tag, for example `php:8.6-nts-alpine`.

2. Copy the file to your PHP extensions directory and rename it to `scanmeqr.so`. Use the name of
   the file that you downloaded:
   ```bash
   cp php-ext-linux-glibc-x86_64-php8.4.so "$(php-config --extension-dir)/scanmeqr.so"
   ```
   PHP loads the file by the name in step 3, so the rename is necessary. If you cannot write to the
   directory, run the command with `sudo`.

3. Add to your `php.ini`:
   ```ini
   extension=scanmeqr.so
   ```

4. Restart your web server or PHP-FPM:
   ```bash
   sudo systemctl restart php-fpm
   # or
   sudo systemctl restart apache2
   ```

5. Verify installation:
   ```bash
   php -m | grep scanmeqr
   ```

#### Installing with PIE

The extension is published as a [PIE](https://github.com/php/pie) package, which builds it from
source for whatever PHP you are running — including platforms no prebuilt binary covers, such as
ZTS PHP:

```bash
composer require crazy-goat/scanmephp
pie install crazy-goat/qrcode-ext
```

Both halves are needed: the extension builds a `CrazyGoat\ScanMePHP\Matrix` and can only throw
without the library loaded.

PIE 1.4.0 or newer downloads a prebuilt binary when there is one for your PHP:

| | Prebuilt |
|---|---|
| Linux, glibc (built on Ubuntu 22.04 LTS; needs glibc 2.34 or newer) | x86_64, arm64 |
| Linux, musl (Alpine) | x86_64, arm64 |
| PHP | 8.4, 8.5 and 8.6 (after v0.7.0), non-thread-safe (NTS), non-debug |

On every other system PIE compiles the extension. This needs a C++20 compiler and takes a few
seconds; there is nothing else to install, since the C++ core is compiled into the extension rather
than linked against `libscanme_qr`.

PIE chooses a binary by libc, not by distribution. On a system with glibc older than 2.34 (for
example Debian 11 or RHEL 8) the prebuilt binary does not load; compile there with
`pie install crazy-goat/qrcode-ext --suppress-download-url-method=pre-packaged-binary` (PIE 1.5.0 or
newer). PIE 1.3.8 to 1.3.13 always compiles. PIE 1.3.7 and older cannot install a release with
prebuilt binaries: update PIE.

[crazy-goat/qrcode-ext](https://github.com/crazy-goat/qrcode-ext) is generated from `php-ext/`
and `clib/` by `bin/build-ext-mirror.sh` — issues and pull requests belong in this repository.

#### Building from Source

Requirements:
- PHP 8.4+ with `php-dev`/`phpize`
- C++20 compiler (GCC 10+ or Clang 12+)
- Make

```bash
cd php-ext
phpize
./configure          # finds ../clib on its own
make -j$(nproc)
make install
cd ..
```

Then add `extension=scanmeqr.so` to your `php.ini`.

CMake is only needed for the FFI library and the C++ test suite; the extension does not use it.

### FFI Library Installation

If the PHP extension is not available, the plugin downloads the FFI library instead, if you
turned the download on.

#### Requirements for Auto-Download

- FFI extension (`extension=ffi` in php.ini); to use the library in a web server, also
  [`ffi.enable=true`](#ffienable)
- cURL extension for downloading
- Write permissions to the package directory, `vendor/crazy-goat/scanmephp/`

#### Manual Binary Installation

If auto-download doesn't work, you can manually download a binary from the
[GitHub releases page](https://github.com/crazy-goat/ScanMePHP/releases). Put it in the
package directory and keep the file name from the table below:

```bash
mkdir -p vendor/crazy-goat/scanmephp/ffi-binaries
cp libscanme_qr-linux-glibc-x86_64.so vendor/crazy-goat/scanmephp/ffi-binaries/
```

A file with another name, or in your project root, is not found automatically (see
[FFI library search paths](#ffi-library-search-paths)). A ScanMePHP update removes a manual
copy, so [a permanent setup](#composer-updates-remove-manual-files) keeps the library outside
`vendor/`.

Prebuilt FFI library binaries are available for:

| Platform | Binary |
|----------|--------|
| Linux (glibc), x86_64 | `libscanme_qr-linux-glibc-x86_64.so` |
| Linux (musl/Alpine), x86_64 | `libscanme_qr-linux-musl-x86_64.so` |
| Linux (glibc), arm64 (releases after v0.6.0) | `libscanme_qr-linux-glibc-arm64.so` |
| Linux (musl/Alpine), arm64 (releases after v0.6.0) | `libscanme_qr-linux-musl-arm64.so` |
| macOS | none after v0.6.0, [build it](#building-the-c-library-optional) |

The glibc files need glibc 2.34 or newer (Debian 12, Ubuntu 22.04).

> **Windows:** only the pure-PHP path (no extension, no FFI) is expected to work, and CI does not
> run the test suite on Windows, so it is not tested. No prebuilt binaries are published. You can
> build `clib/` with MSVC and point `FfiEncoder` at the resulting `scanme_qr.dll`, but that is
> not tested either.

## Quick Start

```php
use CrazyGoat\ScanMePHP\Scanme;

$scanme = Scanme::create();

// Pick a symbology, pick a format, get bytes.
echo $scanme->render('https://example.com', 'qrcode', 'svg');
```

That is the whole API surface for the common case. There is no builder to
assemble, no engine to inject, and no object to keep alive between calls.

Enums exist for everything built in, so a typo is a static-analysis concern
rather than an exception at render time:

```php
use CrazyGoat\ScanMePHP\Format;
use CrazyGoat\ScanMePHP\Symbology;

echo $scanme->render('5901234123457', Symbology::Ean13, Format::Png);
```

Both forms are accepted everywhere, because the registry is open: a generator
you register yourself must be addressable as a first-class citizen, and a
closed enum would make it a second-class one.

## Symbologies

```php
$scanme->render('https://example.com', 'qrcode', 'svg');
$scanme->render('ScanMePHP', 'data-matrix', 'svg');
$scanme->render('BOARDING-4471', 'aztec', 'svg');
$scanme->render('SHIP TO: 123 Main St.', 'pdf417', 'svg');
$scanme->render('SHIP TO 123 MAIN ST', 'maxicode', 'svg');
$scanme->render('SHIPMENT-4471', 'code128', 'png');
$scanme->render('(01)09501101020917(10)LOT0001', 'gs1-128', 'png');
$scanme->render('(01)09501101020917(10)LOT0001', 'gs1-data-matrix', 'svg');
$scanme->render('(01)09501101020917(10)LOT0001', 'gs1-qr', 'svg');
$scanme->render('PART-4471', 'code39', 'png');
$scanme->render('Part 4471/a', 'code39ext', 'png');
$scanme->render('Part 4471/a', 'code93', 'png');
$scanme->render('4917234', 'codabar', 'png');
$scanme->render('5901234123457', 'ean13', 'svg');
$scanme->render('96385074', 'ean8', 'svg');
$scanme->render('036000291452', 'upc-a', 'svg');
$scanme->render('04252614', 'upc-e', 'svg');
$scanme->render('1234567890', 'itf', 'svg');
$scanme->render('1234567890123', 'itf14', 'svg');
$scanme->render('01234567890128', 'databar-omni', 'svg');
$scanme->render('01234567890128', 'databar-limited', 'svg');
$scanme->render('(01)09501101020917(10)LOT0001', 'databar-expanded', 'svg');
$scanme->render('(01)09501101020917(10)LOT0001', 'databar-expanded-stacked', 'svg');
$scanme->render('52', 'ean2', 'svg');
$scanme->render('51299', 'ean5', 'svg');
$scanme->render('LE28HS', 'rm4scc', 'svg');
$scanme->render('2500GG30250', 'kix', 'svg');
$scanme->render('01234567094987654321-01234', 'intelligent-mail', 'svg');
$scanme->render('96130590', 'australia-post', 'svg');
$scanme->render('LOT4471', 'micro-qr', 'svg');
$scanme->render('LOT4471', 'rmqr', 'svg');
```

`ean2` and `ean5` are the add-on symbols printed beside a main barcode — the
issue number on a magazine, the price on a book. They carry no check digit, so
the digit count is exact: a third digit is a different add-on, not a checksum,
and is refused rather than trimmed.

To put one beside the symbol it belongs to, compose them:

```php
use CrazyGoat\ScanMePHP\Generator\Ean\Composite;

$composite = Composite::of(
    $scanme->generate('9788375780642', 'ean13'),
    $scanme->generate('51299', 'ean5'),
);

echo $scanme->renderSymbol($composite, 'png');   // reads back as 978837578064251299
```

That is not a concatenation. The standard puts a gap of seven modules between
the two, draws the add-on's bars shorter than the main symbol's, and prints the
add-on's digits **above** its bars — the line underneath already carries the
main symbol's own. What may be composed with what is a rule rather than a
convenience: an add-on goes beside an `ean13`, `upc-a` or `upc-e`, and an EAN-8
is refused, because GS1 defines no add-on for it and the pair would scan
perfectly well while being a label a retail system may reject.

`gs1-128` is Code 128 carrying GS1 application identifiers, written the way GS1
prints it: `(01)09501101020917(10)LOT0001`. The parentheses are for people and
are not in the bars. What the symbol carries is the identifiers and data run
together, with an FNC1 wherever a scanner could not otherwise tell where one
element string ends — plus one more directly after the start code, which is
what makes a reader announce `]C1` and hand the data to a GS1 parser.

Where those separators go is the whole job, and getting it wrong does not
produce an unreadable symbol. It produces a readable one that says something
else: a missing separator makes the next identifier read as more of the
previous element's data. The rule is not "is the length fixed" either — AI
`(402)` carries exactly seventeen digits and *still* needs a separator, because
predefined length in GS1 means the identifier is on a published list, not that
its length happens to be constant. So the table of 541 identifiers was derived
by sweeping every two-, three- and four-digit string past an independent
encoder rather than transcribed, and it is frozen in
`tests/fixtures/gs1_ai_reference.csv`.

The payload is validated as far as that table goes — the identifier has to
exist, and its data has to be a length that identifier accepts:

```php
$scanme->generate('(01)0950110102091', 'gs1-128');  // (01) takes exactly 14 characters of data, got 13
$scanme->generate('(05)12345678901234', 'gs1-128'); // Not a GS1 application identifier: (05)
```

It stops there. Character sets and check digits are **not** checked: `(3103)`
is a weight to three decimals and `(3103)00018A` encodes anyway, `(11)991301`
is the thirteenth month, and a GTIN with a wrong check digit is drawn as given.
That is not an oversight — nothing available here can verify those rules, and a
table nobody checked is worse than an absent one because it looks like a
guarantee. `tests/Gs1Test.php` states the boundary so it cannot drift.

One limit of the notation: data containing a parenthesis cannot be written this
way, though GS1 permits one. It is refused with a message saying so rather than
parsed into something you did not write.

`gs1-data-matrix` carries the same element strings in an ECC200 symbol. The
table and the parsing are shared; what differs is only how FNC1 is spelled —
a symbol character in Code 128, codeword 232 here. It takes the same
`DataMatrixOptions` as plain Data Matrix.

```php
use CrazyGoat\ScanMePHP\Generator\DataMatrix\DataMatrixOptions;

$scanme->render('(01)09501101020917', 'gs1-data-matrix', 'svg', new DataMatrixOptions(rectangular: true));
```

`gs1-qr` is the third spelling of the same thing, and the odd one out. Code 128
spells FNC1 as a symbol character and Data Matrix as a codeword — both values in
the same alphabet as the data. QR spells it as a **mode indicator**: four bits
in front of the first segment, carrying no character count and no data of their
own. So nothing about the payload changes, and the separators inside it stay the
same `\x1d` bytes the other two carry.

```php
use CrazyGoat\ScanMePHP\Generator\Qr\QrOptions;
use CrazyGoat\ScanMePHP\ErrorCorrectionLevel;

$scanme->render('(01)09501101020917(10)LOT0001', 'gs1-qr', 'svg', new QrOptions(ErrorCorrectionLevel::High));
```

It takes the same `QrOptions` as plain QR — including the mask below — and has
one limit plain QR does not:
only the pure-PHP backend. The C++ core reached through the extension and
through FFI exposes `encode(data, len, ecl)` and has nowhere to put the
indicator, and native acceleration is deliberately not growing new symbologies.
A GS1 QR therefore encodes in PHP even where the extension is loaded, which
costs microseconds on a symbol a scanner reads once.

`QrOptions` also carries the **mask pattern**, and it is worth saying why that
is an option rather than an implementation detail. A QR symbol is masked with
one of eight patterns to break up runs of same-coloured modules, and ISO/IEC
18004 says to score all eight and take the lowest. In practice the scoring
rules — chiefly rule 3, the 1:1:3:1:1 pattern — are read differently and ties
are ordinary, so conforming encoders routinely pick different masks for the
same data. Over sixty random byte payloads, zxing-cpp and Nayuki's qrcodegen
produced the same modules eight times. All eight maskings carry identical data
and every one of them scans.

So which one to use is a preference, and the caller gets it:

```php
$scanme->render('https://example.com', 'qrcode', 'svg', new QrOptions(mask: 3));
```

Leave it alone unless you are reproducing another system's symbols byte for
byte or pinning output for a golden-file test. Pinning it narrows the backend
the same way pinning a version does — the C++ core takes only
`encode(data, len, ecl)` and the bitset encoder scores its masks inside an
inlined hot path, so the request drops to the portable encoder, and a registry
without one reports the pin by name rather than ignoring it.

### Micro QR

`micro-qr` is QR for the cases where a QR symbol will not fit. The smallest QR
symbol is twenty-one modules across before its four-module quiet zone, so
twenty-nine all told, and holds seventeen bytes. The smallest Micro QR is
eleven with a two-module quiet zone, so fifteen — a quarter of the area. That
trade is the whole point, and it is why the symbology turns up on electronic
components, medical vials and PCB silk screens.

```php
use CrazyGoat\ScanMePHP\ErrorCorrectionLevel;
use CrazyGoat\ScanMePHP\Generator\MicroQr\MicroQrOptions;
use CrazyGoat\ScanMePHP\Generator\MicroQr\Version;

$scanme->render('LOT4471', 'micro-qr', 'svg');
$scanme->render('12345', 'micro-qr', 'svg', new MicroQrOptions(version: Version::M1));
$scanme->render('SN-000123', 'micro-qr', 'svg', new MicroQrOptions(ErrorCorrectionLevel::Medium));
```

There are four sizes, and they are not interchangeable with QR's forty
versions — `version: 2` means twenty-five modules across for a QR symbol and
thirteen for this one, which is why they are spelled M1 to M4 as the standard
spells them:

| Version | Size | Levels | Digits | Alphanumeric | Bytes |
|---|---|---|---|---|---|
| M1 | 11×11 | *none* | 5 | — | — |
| M2 | 13×13 | L, M | 10 / 8 | 6 / 5 | — |
| M3 | 15×15 | L, M | 23 / 18 | 14 / 11 | 9 / 7 |
| M4 | 17×17 | L, M, Q | 35 / 30 / 21 | 21 / 18 / 13 | 15 / 13 / 9 |

Three things in that table are worth saying out loud, because each of them
looks like a bug in this library otherwise:

**M1 has no error correction level.** Its two check codewords detect a misread
and cannot repair one, so there is nothing to choose between and pinning a
level alongside `Version::M1` is refused rather than quietly ignored. **There
is no level H anywhere**, and Q exists only at M4. **The small versions cannot
carry bytes at all** — M1 is digits and nothing else, M2 adds alphanumeric —
so `canEncode('abc', ...)` can answer false for a three-character payload: it
is not too long for M2, it is not expressible in it, and the refusal says which
of the two it is.

Left alone, the error correction level is the strongest the smallest symbol
that fits can give the payload. The capacity is spent either way, so the choice
is only whether the spare room goes to recovery data or to padding. Naming a
level is still honoured exactly: `MicroQrOptions(ErrorCorrectionLevel::Quartile)`
on a five-character payload reaches for M4 rather than handing back a weaker M2.

The four mask patterns are QR's numbers 1, 4, 6 and 7 renumbered 0 to 3, so a
mask number carried over from a QR symbol names a different pattern here.

### rMQR

`rmqr` is QR for a space that is long rather than square. A QR symbol is square
because it has three finders in three corners, and that shape is wrong for most
of the things barcodes actually go on: the side of a cable, the barrel of a
syringe, the edge of a board, the spine of a rack unit. rMQR keeps QR's
alphabet, its Reed–Solomon and its zigzag and rearranges the geometry into
thirty-two rectangles, from seven modules by forty-three up to seventeen by a
hundred and thirty-nine.

```php
use CrazyGoat\ScanMePHP\ErrorCorrectionLevel;
use CrazyGoat\ScanMePHP\Generator\Rmqr\RmqrOptions;
use CrazyGoat\ScanMePHP\Generator\Rmqr\Version;

$scanme->render('LOT4471', 'rmqr', 'svg');
$scanme->render('PN12345-REV/C', 'rmqr', 'svg', new RmqrOptions(version: Version::R7x99));
$scanme->render('SN-000123', 'rmqr', 'svg', new RmqrOptions(ErrorCorrectionLevel::High));
```

The shapes are six heights by six widths minus the four that do not exist:
width 27 is defined only at heights 11 and 13. Capacities below are M / H:

| | 27 | 43 | 59 | 77 | 99 | 139 |
|---|---|---|---|---|---|---|
| **7** | — | 5 / 2 | 11 / 6 | 19 / 9 | 27 / 13 | 42 / 22 |
| **9** | — | 11 / 6 | 20 / 10 | 30 / 16 | 40 / 20 | 61 / 31 |
| **11** | 6 / 4 | 18 / 10 | 30 / 14 | 41 / 21 | 55 / 27 | 82 / 40 |
| **13** | 11 / 6 | 26 / 12 | 36 / 18 | 51 / 27 | 71 / 33 | 104 / 52 |
| **15** | — | 31 / 13 | 46 / 24 | 65 / 29 | 86 / 46 | 125 / 67 |
| **17** | — | 37 / 19 | 54 / 26 | 76 / 36 | 98 / 54 | 150 / 74 |

*(bytes; digits run about two and a half times higher — R17x139 holds 361 of
them)*

Two things differ from every other QR-family symbology here. **There are two
error correction levels, M and H, and no others** — a symbology meant for
awkward surfaces has no use for L, and Q would sit between the two without
buying a size. **There is no mask option**, because rMQR defines one mask
pattern and no way to say which was used; the bits QR spends on a mask number
are spent here saying which of the thirty-two shapes the symbol is.

Left alone, the shape is the smallest by area that fits and the level is the
stronger of the two that still fits in it. A pinned shape is kept rather than
grown — a caller who names `Version::R7x99` names it because that is the space
the label has, and a bigger symbol does not fit the space either — so a payload
too long for it is refused.

### Aztec

`aztec` is the matrix symbology with its finder in the middle and no quiet zone,
which is why it turns up on transport tickets and boarding passes where there is
no room to waste around the edge. It holds roughly 3000 characters of text or
1900 bytes of binary data.

```php
$scanme->render('BOARDING-4471', 'aztec', 'svg');
```

Two things about it differ from every other symbology here.

**There are no error correction levels.** Aztec has a percentage, and the
percentage is a *floor* rather than a target: the symbol is sized to hold the
data plus at least that much recovery data, and whatever capacity is left over
becomes recovery data as well. Five characters land in the smallest symbol there
is and come out with twelve of its seventeen codewords given to error
correction, because there was nowhere else for the room to go. Asking for 5% and
asking for 40% therefore produce the same 15-module symbol.

```php
use CrazyGoat\ScanMePHP\Generator\Aztec\AztecOptions;

$scanme->render('BOARDING-4471', 'aztec', 'svg', new AztecOptions(errorCorrectionPercent: 50));
```

The default is 33%, which is what the encoders this library is checked against
use — ISO/IEC 24778 recommends at least 23%. Be aware that two different numbers
describe the same symbol and implementations disagree about which to report: the
share of the whole symbol, or the share measured against the data. This option
is the first of those.

**A size can be pinned, and it is a size rather than a layer count.**

```php
$scanme->render('BOARDING-4471', 'aztec', 'svg', new AztecOptions(size: 31));
```

There are thirty-six Aztec symbols: four compact ones at 15, 19, 23 and 27
modules, and thirty-two full ones from 31 to 151. A layer count would be
ambiguous — four layers is a compact 27-module symbol *and* a full 31-module one
— whereas the sizes do not collide, so a size names one symbol and nothing else.
Pinning one overrides the percentage, since the two can contradict each other
and the size is the more concrete request, and encoding fails if the data does
not fit.

Aztec also takes **binary data directly**. Bytes with no place in its five
character modes — the null byte, thirteen control characters, and everything
above ASCII, 142 in all — go through a binary shift, and the encoder decides
where to open one by searching rather than guessing. A single lower-case letter
inside a word of capitals is actually cheapest as a one-byte binary shift, at
eighteen bits against the nineteen a latch and the route back would cost, which
is the kind of choice a greedy encoder gets wrong.

One thing this library's Aztec does not do: **FLG(n)**, the Punct code that
carries an ECI or an FNC1. Nothing here asks for either yet — a GS1 Aztec would
— and an encoder that emitted one by accident would be worse than one that
cannot.

### PDF417

`pdf417` is a stack of independently readable linear rows, which is why driving
licences, boarding passes and shipping labels are printed with it: a scanner
recovers the data from a few sweeps across the symbol rather than needing the
whole thing square in frame. It holds roughly 1850 characters of text or 1100
bytes of binary data.

```php
$scanme->render('SHIP TO: 123 Main St.', 'pdf417', 'svg');
```

**Its shape is a request, not a consequence of the data.** Any grid with enough
cells holds the codewords and the cells left over become pad codewords, so the
column count is the caller's to pick, and so is a floor under the row count for
anyone who wants a minimum printed height.

```php
use CrazyGoat\ScanMePHP\Generator\Pdf417\Pdf417Options;

$scanme->render('SHIP TO: 123 Main St.', 'pdf417', 'svg', new Pdf417Options(columns: 4, rows: 10));
```

There are one to thirty data columns and three to ninety rows. Every row also
carries a start pattern, a row indicator on each side and a stop pattern, which
together cost the width of four data columns whatever the row holds — the price
of each row standing alone. A one-column symbol spends four fifths of its width
on structure, which is why the default is six columns rather than the narrowest
shape that fits.

**It has nine real error correction levels**, 0 to 8, each doubling the previous
one's check codewords: two at level 0 and 512 at level 8.

```php
$scanme->render('SHIP TO: 123 Main St.', 'pdf417', 'svg', new Pdf417Options(errorCorrectionLevel: 5));
```

The default is the level ISO/IEC 15438 recommends for the amount of data, which
is what a reader expects to find. Raise it for a label that will be scuffed or
partly covered — but note that the higher levels need room: level 8's 512 check
codewords do not fit in a symbol narrower than six columns.

**Rows are three modules tall**, and that height is presentation rather than
data. PDF417 rows carry nothing vertically — each is a complete linear code — so
their height exists only to give a scanner's sweep something to hit. Three is
the convention and what readers expect; `rowHeight` changes it.

PDF417 also takes **binary data directly**. It has three compaction modes — text
with four submodes, numeric in base 900, and byte — and the encoder chooses
between them by searching rather than guessing, so a run of digits long enough
to pay for the switch goes through numeric compaction and a single byte that no
submode spells costs a shift rather than a mode latch. The search is exact and
has no tuning constant in it.

Two things this library's PDF417 does not do. It emits no **ECI header**, so
bytes are passed through as they are and the reader's charset assumption
applies — worth knowing because zxing declares binary data with one and
therefore produces a different symbol for the same bytes. And it emits no
**macro block**, so a payload too large for one symbol is refused rather than
split across several.

### MaxiCode

`maxicode` is the odd one out of everything here, and deliberately so: its
modules are hexagons on interlocking rows rather than squares on a grid, its
finder is three concentric rings in the middle rather than patterns in the
corners, and it is always the same size — 33 rows, 144 codewords, one fixed
amount of error correction. There is no version to pick, no layer count and no
error correction level, so a payload determines every module of the symbol.

```php
$scanme->render('SHIP TO 123 MAIN ST', 'maxicode', 'svg');
```

It holds 93 codewords: about 93 characters of upper-case text, or 138 digits,
since nine digits compact into six codewords.

**What a caller chooses is the mode**, and the mode is a real decision rather
than a preference. Modes 2 and 3 spend the nine codewords nearest the bullseye
on a *structured carrier message* — a postcode, an ISO country code and a
carrier's service class — so a scanner can read a parcel's destination out of
the middle of a symbol it has not finished reading. That is what MaxiCode is
for, and it is why those two modes hold 84 codewords of payload instead of 93.

```php
use CrazyGoat\ScanMePHP\Encoding\MaxiCode\Mode;
use CrazyGoat\ScanMePHP\Generator\MaxiCode\MaxiCodeOptions;

// A numeric postcode, up to nine digits.
$scanme->render('PARCEL 4471', 'maxicode', 'svg', new MaxiCodeOptions(
    mode: Mode::NumericPostcode,
    postcode: '339788292',
    country: 840,
    service: 1,
));

// Six characters, for a postcode that is not all digits.
$scanme->render('PARCEL 4471', 'maxicode', 'svg', new MaxiCodeOptions(
    mode: Mode::AlphanumericPostcode,
    postcode: 'W1A1AA',
    country: 826,
    service: 1,
));
```

A reader reports the three fields separately from the payload, which is the
whole point: the routing block is a field, not a prefix glued onto the data.
Mode 3's postcode is six positions rather than a string of six, so a shorter one
comes back padded with spaces.

The remaining modes are `Mode::Standard`, which is the default and is the plain
symbol, and `Mode::ReaderProgramming`, which is a symbol a scanner is meant to
obey rather than report. **Mode 5**, the enhanced error correction variant, is
not implemented — its data and check split is not the plain mode's, and nothing
available to verify it against writes one.

MaxiCode takes **binary data directly** and reaches every byte without a binary
mode, which nothing else here does: its five code sets between them carry all
256 values. Which set to be in at each character is a search rather than a rule,
because the sets overlap — a space is in all five and a comma in three — and the
search is exact with no lookahead limit.

**Only the SVG and PNG renderers can draw it**, and it is the one symbology
that makes the renderer negotiation built into the library actually decline
something. Two independent things have to be true to draw a MaxiCode: hexagons
on offset rows, and a bullseye — three concentric rings that are *not modules*,
so the grid is blank where the finder goes and the renderer has to supply it.
The symbol declares both, and a renderer that can do neither says so by name
rather than emitting a picture that looks like a symbol and does not scan.

The two refusals are not the same kind of thing. A terminal genuinely cannot
draw this: character cells are a fixed raster with no way to offset a row by
half a cell. HTML could — `clip-path` draws a hexagon and `border-radius` a ring
— and refuses only because the HTML renderer is built around one element per
module in a grid, so a lattice would be a second rendering path rather than a
variation. That is scope, and it is on the roadmap.

```php
$scanme->supports('maxicode', 'svg');           // true
$scanme->supports('maxicode', 'ascii-blocks');  // false
```

### GS1 DataBar

`databar-omni` is the symbol GS1 defined for what an EAN-13 is too wide for:
loose produce, small pharmacy packs, coupons. It carries a GTIN-14 in
ninety-six modules, about a quarter of an EAN-13's width.

```php
$scanme->render('01234567890128', 'databar-omni', 'svg');
```

It accepts thirteen digits and computes the check digit, or fourteen and
verifies it, with or without a leading `(01)`.

**The `(01)` is not in the bars.** DataBar carries a GTIN and nothing else, so
the application identifier is not encoded — it is what the symbology *means*,
which is why a scanner reports digits it never read, and why the text printed
under the bars says the same thing the scanner will.

Three things about this symbology are worth knowing before you print one:

**It has no quiet zone.** Every other linear symbology here needs a margin;
DataBar's guard patterns do that work, and the standard asks for none. Ninety-six
modules is the whole symbol, edge to edge.

**There is no check character.** The two finder patterns *are* the checksum: the
left one's index is the checksum over nine and the right one's is the remainder.
So the patterns a scanner uses to find the symbol are the same ones it uses to
verify it.

**There is no pattern table.** A data character is a value, and its eight
element widths are that value's index into an enumeration of every legal
combination of four bars and four spaces. That makes the encoder a function
rather than a lookup — and it is why the reference fixture walks group
boundaries rather than sampling realistic article numbers: an off-by-one in the
enumeration shifts every value after it, and prints a symbol that scans as a
different GTIN.

The one option is a height:

```php
use CrazyGoat\ScanMePHP\Generator\DataBarOmni\DataBarOmniOptions;

$scanme->render('01234567890128', 'databar-omni', 'svg', new DataBarOmniOptions(
    truncated: true,
));
```

GS1 lists "DataBar Truncated" as a symbology of its own, and it is the same
ninety-six modules printed at 13X instead of 33X. What a truncated symbol gives
up is the omnidirectional scan — a beam crossing it at an angle no longer meets
a full row of it — not the data. So it is a preference here rather than a second
generator, because the modules do not change.

`databar-limited` carries the same GTIN in seventy-four modules instead of
ninety-six, for labels where that last quarter of width is the difference
between fitting and not.

```php
$scanme->render('01234567890128', 'databar-limited', 'svg');
```

It costs two things. **It takes indicator digits 0 and 1 only** — the value has
to fit in 2013571 squared, so a GTIN-14 beginning with 2 is a real number with
no Limited symbol, and asking for one is refused rather than truncated. **And it
is not omnidirectional**, so it belongs where a scanner is passed over the label
rather than where goods are swept past a window.

Underneath it shares Omnidirectional's arithmetic and almost none of its
numbers: characters of seven bars and seven spaces rather than four and four,
the narrow-element rule on the bars rather than the spaces, and a single finder
chosen from eighty-nine patterns rather than two chosen from nine. It does have
a small quiet zone, and only on one side — five modules to the right of the
symbol, none to the left, because the left guard is itself a space.

#### DataBar Expanded

`databar-expanded` is the one in the family that carries more than a number. It
takes GS1 element strings — a batch number, a use-by date, a net weight, a
price, any of them alongside the GTIN — in the same parenthesised form GS1-128
takes, and places the separators a reader needs between variable-length
elements from the identifier table rather than from the caller.

```php
$scanme->render('(01)09501101020917(10)LOT0001', 'databar-expanded', 'svg');
$scanme->render('(90)ANY GS1 DATA', 'databar-expanded', 'svg');
```

The symbol grows with the data: four to twenty-two symbol characters, which is
102 to 543 modules, holding up to 74 digits or 41 alphanumeric characters. It
stays omnidirectional the whole way, at 34X tall, and asks for no quiet zone —
its guard patterns do that work.

Two things are worth knowing before you reach for it.

**The GTIN's check digit has to be right.** The AI 01 field carries the
indicator digit and twelve digits of item reference and a reader recomputes the
fourteenth, so a wrong check digit would be silently replaced rather than
encoded. It is refused instead, which is the opposite of what every other GS1
symbology here does — those carry the digit as given and read it back
unchanged.

**The compaction methods for variable-measure trade items are not
implemented.** Where the standard pairs AI 01 with a weight, a price or a date
and gives fourteen extra encodation methods for saving a character or two, this
library uses the general AI 01 method: the symbol is correct, scans to the same
element strings, and is one or two characters wider than the narrowest a
standard-complete encoder would draw.

Underneath, it shares the family's enumeration and none of its numbers. A
character is twelve bits' worth of widths rather than a mixed-radix digit; the
narrow-element rule sits on the odd *positions* of a character rather than on
its bars or its spaces, because the symbol is one alternating run of elements
from guard to guard and nothing but position decides a character's colours; the
finder is chosen by the symbol's length rather than by the checksum, so that a
scanner reading one pair knows which pair it read; and the checksum weights are
powers of three modulo 211 taken in an order that is a different scramble for
every length.

#### DataBar Expanded Stacked

At twenty-two characters an Expanded symbol is 543 modules wide. A shelf-edge
label is not. `databar-expanded-stacked` is the same data folded into rows.

```php
use CrazyGoat\ScanMePHP\Generator\DataBarExpandedStacked\DataBarExpandedStackedOptions;

$scanme->render('(01)09501101020917(10)LOT0001', 'databar-expanded-stacked', 'svg');
$scanme->render(
    '(01)09501101020917(10)LOT0001',
    'databar-expanded-stacked',
    'svg',
    new DataBarExpandedStackedOptions(columns: 4),
);
```

`columns` is the width in symbol character *pairs* and defaults to 2, which is
what GS1 gives for the shelf-edge symbol. It has to be an even number from 2 to
10, and that restriction is ours rather than the standard's: two pairs per row
is what the reference encoder draws and what our fixture checks module for
module, four to ten read back through an independent decoder, and an odd number
of pairs does not — under any of the twelve layouts we could construct for it.
Rather than emit a symbol nothing has read, those widths are refused.

The payload is identical to `databar-expanded` and reads back the same. What
differs is the shape and, occasionally, one character: a row may not be left
holding a single character, so some payloads take one more character of padding
here than they would in a line — which also moves the checksum, since it is
computed over the count.

Between two rows sit three module rows of separator, and a `Symbol` says so:
its row heights alternate 34, 1, 1, 1, 34 rather than being one number, so a
renderer scales the bars and the separators differently without having to know
what a DataBar is.

Like Data Matrix, Aztec is pure PHP only. The C++ core and the extension exist
because QR is what gets generated in bulk, and native acceleration is
deliberately not growing new symbologies.

None of the three GS1 generators is reachable by accident. Code 128, Data Matrix
and QR will all happily encode `(01)09501101020917` as literal parentheses —
a symbol that scans, carrying data no GS1 system expects — so `canEncode()` asks
a different question for the GS1 three, and `generatorsFor()` separates them.

`code39` and `code39ext` are two readings of one set of bars. Standard Code 39
carries 43 characters; extended mode reaches all of ASCII by encoding the other
85 bytes as two characters each, so `'Part 4471/a'` becomes a symbol as wide as
sixteen characters rather than eleven. Nothing in the printed pattern says which
reading is meant — it is the scanner's configuration — which is why they are two
symbologies rather than one with a flag, and why a payload containing `$`, `/`,
`+` or `%` reads back differently depending on how the scanner is set up:

```php
use CrazyGoat\ScanMePHP\Generator\Code39\Code39Options;

// LOGMARS and HIBC want the check character; most readers do not verify it
// and will report it as a trailing character of your data.
$scanme->render('PART-4471', 'code39', 'png', new Code39Options(checkCharacter: true));

// A wide element of three narrow modules, for a print process that needs it.
$scanme->render('PART-4471', 'code39', 'png', new Code39Options(wideRatio: 3));
```

`code93` is the denser and better-checked answer to the same problem: nine
modules a character against Code 39's thirteen, full ASCII built into the
symbology rather than layered on top, and two mandatory check characters that
are weighted, so they catch a transposition where Code 39's optional unweighted
one does not. It takes no options because there is nothing left to choose. The
one thing it costs is those two characters, so a very short Code 93 symbol saves
less than the per-character figure suggests — 81% of the Code 39 width at eleven
characters, 72% at fifty-nine.

`itf` is the densest of the pure-digit linear codes, and the one with the
sharpest edge. It interleaves digits in pairs — one digit's elements are the
bars, the next digit's are the spaces between them — so **the digit count must
be even**, and an odd one is refused rather than padded. Most encoders prepend a
zero; that hands you a symbol carrying a different number, which this library
declines to do for the same reason it declines to correct a wrong EAN check
digit. Write the zero yourself, or turn on the optional check digit, which makes
an odd payload the encodable one:

```php
use CrazyGoat\ScanMePHP\Generator\Itf\ItfOptions;

$scanme->render('123456789', 'itf', 'png', new ItfOptions(checkDigit: true));
```

ITF is also not self-checking: nothing in the bars marks where a character
begins, so a scan that clips a guard reads a valid *shorter* number. That is what
`itf14` addresses, and why its bearer bar — the solid frame — is drawn as part of
the symbol rather than left to you. The 10-module quiet zone goes *inside* that
frame, which is the detail worth knowing if you ever draw one by hand.

`codabar` takes the data alone. Most implementations make you write the
delimiters into the payload — `'A4917234A'` rather than `'4917234'` — which puts
a detail of the symbology into your data and makes `canEncode()` refuse every
number you actually hold. Here they are options, defaulting to `A` at both ends,
and the four are also spelled `T`, `N`, `*`, `E` in older documentation:

```php
use CrazyGoat\ScanMePHP\Generator\Codabar\CodabarOptions;
use CrazyGoat\ScanMePHP\Generator\Codabar\Delimiter;

$scanme->render('4917234', 'codabar', 'png', new CodabarOptions(stop: Delimiter::B));
```

A scanner does report the delimiters, so `getText()` gives you what belongs under
the bars and `$symbol->getMetadataValue('characters')` gives you what a scan will
read back. Codabar has no check character here: the variants in circulation
disagree with one another and nothing this library can verify against implements
any of them, so rather than ship an unchecked table, compute the one your system
needs and append it to the payload — it is an ordinary data character either way.

### RM4SCC

The Royal Mail 4-State Customer Code — the marks along the bottom of a British
envelope. It is the first symbology here that carries its data in the *height*
of a bar rather than in the width of a bar or a space:

```php
$scanme->render('LE28HS', 'rm4scc', 'svg');
$scanme->render('BX11LT1A', 'rm4scc', 'png');
```

Every bar crosses a central tracker band; what varies is whether it also
reaches up, down, both or neither. So a bar is two bits, a character is four
bars, and each character spends exactly two ascenders and two descenders — that
count is the symbology's error detection, letting a reader refuse a bar it
misread instead of reporting a different letter. It is also why a sorting
machine can read one off an envelope moving at speed, where a linear symbol's
narrow spaces would not survive the print.

There is no character table in this library, because there is nothing to
transcribe: six four-bit patterns carry two bits each, and a character's place
in the alphabet is its pair of them read as a base-six number. The check
character is the same arithmetic over the sums.

It takes no options. The one thing a caller might want to change is the height,
and that is a render option — `barHeight` scales the ascender, tracker and
descender together rather than flattening them, because the ratio between the
three is what a bar means:

```php
// 3 : 2 : 3 by default, which is Royal Mail's 1.9mm : 1.25mm : 1.9mm.
$scanme->render('LE28HS', 'rm4scc', 'png', new PngOptions(barHeight: 32));
```

One thing to know about how it is verified. No free decoder reads a four-state
postal code — zxing-cpp neither writes nor reads one — so unlike every other
symbology here, RM4SCC is not gated by handing a rendered PNG to a scanner and
requiring the payload back. It is checked against zint instead, bar for bar,
and the rendered image is measured back into bars and compared with what zint
drew. That is one independent opinion where the rest of the library has two,
and it is written down in [AGENTS.md](AGENTS.md) rather than left to be
discovered.

### KIX

The Dutch equivalent, on the front of PostNL's mail. Same four-state bars,
same thirty-six characters, drawn the same way — and then nothing around them:

```php
$scanme->render('2500GG30250', 'kix', 'svg');
```

No start bar, no stop bar, no check character. A KIX symbol is its characters
concatenated, up to eighteen of them, which makes it the smallest symbology
here. It is worth knowing what that costs, because a postal code sounds like
something that checks itself and this one does not: drop a character and you
have another legal KIX symbol saying something else. What survives is the
per-character parity — two ascenders and two descenders in each — which catches
a misread bar, not a misread symbol. Sorting machines read KIX beside an
address they can compare it against.

The quiet zone matters more here than in RM4SCC for the same reason. With no
start pattern to recognise, white space is the only thing that says where the
first character begins, so keep the margin the renderers put there.

It is verified the same way RM4SCC is, against zint and by measuring the
rendered pixels back into bars, with the same one-opinion caveat.

### Intelligent Mail

The barcode on the front of United States mail, the one that replaced POSTNET
and PLANET. Sixty-five four-state bars carrying a twenty digit tracking code
and up to eleven digits of delivery point:

```php
$scanme->render('01234567094987654321-01234', 'intelligent-mail', 'svg');
```

The routing code is written after a hyphen, or run straight on — the total
length says which is which, because it can only be 20, 25, 29 or 31 digits. The
four routing lengths are four different things rather than four sizes of the
same number: no routing code and a routing code of five zeroes are different
deliveries, and the encoder keeps them apart.

Two things about it are unlike anything else in this library. **The width says
nothing.** Every Intelligent Mail symbol ever printed is sixty-five bars wide,
with or without a routing code. **And nothing in it is local.** The payload
becomes one 102-bit number, that number becomes ten thirteen-bit characters,
and those bits are scattered across the whole symbol — change one digit and
most of the bars move. That is the error tolerance: mail is read at speed off
envelopes that are folded and stamped, and spreading each character over the
full width means damage in one place costs a bit from many characters instead
of destroying one of them. What catches the damage is an eleven-bit CRC folded
into the value itself — detection, not correction.

The second digit of the tracking code is the endorsement digit and runs 0 to 4
only. A five there is refused rather than carried, because it would encode as
some other payload's symbol.

Verified against zint like the rest of the family, with the same one-opinion
caveat — and, because a symbol this scattered is either right or wrong nearly
everywhere at once, the encoder was matched against zint one step at a time
before it was written: `tools/intelligent_mail_placement.py`.

### Australia Post

The Customer Barcode on the front of Australian mail. An eight-digit sorting
code — the Delivery Point Identifier — and, optionally, a field of the mailer's
own information:

```php
use CrazyGoat\ScanMePHP\Generator\AustraliaPost\AustraliaPostOptions;
use CrazyGoat\ScanMePHP\Generator\AustraliaPost\Format;

$scanme->render('96130590', 'australia-post', 'svg');
$scanme->render('96130590AB CD', 'australia-post', 'svg');
$scanme->render('96130590', 'australia-post', 'svg', new AustraliaPostOptions(Format::ReplyPaid));
```

It is the only postal code here that can **repair** what it reads. RM4SCC has a
check character and Intelligent Mail has a CRC; both can say a symbol is wrong
and neither can say what it should have been. This one spends four of its
codewords on Reed–Solomon over GF(64) and corrects two of them outright.

The customer information field is sized in *bars*, not characters, which is why
the lengths it takes look arbitrary and are not: 5 or 10 characters, or 8 or 15
digits. Nothing in the symbol records which of the two character tables a field
is written in — its width does, and only its width — so a field of five digits
is text and a field of eight is numbers, whatever the digits happen to be. A
half-filled field is refused rather than padded out, because padding it is not
ours to invent: filler bars in the middle of a text field index as lower-case
letters, so the symbol would say something we made up.

The Format Control Code is an option and not part of the payload. The same
sorting code drawn as Reply Paid and drawn as ordinary mail are two different
articles, and nothing in the data string says which was meant. The two wider
Standard codes are not a choice at all — they follow from how much customer
information there is.

Verified against zint like the rest of the family, with the same one-opinion
caveat.

Aliases resolve too — `ean`, `ean-13`, `upc`, `upca`, `dm`, `ecc200`, `qr`,
`c39`, `c93`, `i25`, `gtin-14`, `nw-7`, `ean128`, `gs1dm`, `royal-mail`,
`postnl`, `imb`, `onecode`, `auspost`.

If you have a payload and are not sure which symbologies accept it, ask rather
than guess:

```php
$scanme->getRegistry()->generatorsFor('036000291452');
// ['qrcode', 'code128', 'code39', 'code39ext', 'code93', 'codabar', 'ean13', 'upc-a', 'itf', 'data-matrix', 'aztec', 'pdf417', 'maxicode', 'rm4scc', 'kix']
```

And to see what is installed, with the rules each one enforces:

```php
foreach ($scanme->getRegistry()->describeGenerators() as $name => $capabilities) {
    printf("%-12s %s — %s\n", $name, $capabilities->title, $capabilities->dataDescription);
}
```

What is not there yet, and what has been deliberately deferred, is in
[ROADMAP.md](ROADMAP.md).

## Output formats

| Format | Content type | Options class |
| --- | --- | --- |
| `svg` | `image/svg+xml` | `SvgOptions` |
| `png` | `image/png` | `PngOptions` |
| `html-div` | `text/html` | `HtmlOptions` |
| `html-table` | `text/html` | `HtmlOptions` |
| `ascii-blocks` | `text/plain` | `AsciiOptions` |
| `ascii-half-blocks` | `text/plain` | `AsciiOptions` |
| `ascii-dots` | `text/plain` | `AsciiOptions` |

`ascii-half-blocks` packs two module rows into one character cell, which is why
a QR code fits in a normal terminal window.

### Raster and PDF through ext-gd and ext-imagick

`GdRenderer` (PNG, JPEG, WebP, GIF, AVIF) and `ImagickRenderer` (the same, plus PDF
and TIFF) need `ext-gd` or `ext-imagick`, so they are not registered by default. Add
them to the registry, or render a generated symbol with them. Their formats are
`gd-png`, `gd-webp`, `imagick-pdf` and so on, and their option bags are `GdOptions`
(`quality`) and `ImagickOptions` (`quality`, `font`).

```php
use CrazyGoat\ScanMePHP\Renderer\GdFormat;
use CrazyGoat\ScanMePHP\Renderer\GdRenderer;
use CrazyGoat\ScanMePHP\Renderer\Options\GdOptions;

$scanme->getRegistry()->addRenderer(new GdRenderer(GdFormat::Webp));

$webp = $scanme->render('https://example.com', 'qrcode', 'gd-webp', new GdOptions(label: 'Scan me', quality: 90));
```

- Colours must be `#RRGGBB`.
- GD draws printable ASCII text only. For other characters use SVG.
- A label of `ImagickRenderer` is one line of UTF-8 text and needs a font: pass `font`,
  or the ImageMagick default font is used.
- A PDF holds the raster image, one pixel per point. It is not vector output. Some
  ImageMagick packages disable PDF in `policy.xml`; then `render()` throws a `RenderException`.
- An image is at most 20000 pixels per side (GD WebP 16383, ImageMagick 10000). An image
  near the ImageMagick limit needs up to about 3.3 GB of memory, which `memory_limit`
  does not count.

## Options

Options come in two kinds, and the split is deliberate. **Generator options**
change what is encoded — a higher QR error correction level spends symbol
capacity and can grow the symbol. **Render options** change how the same
modules are drawn.

```php
use CrazyGoat\ScanMePHP\ErrorCorrectionLevel;
use CrazyGoat\ScanMePHP\Generator\Qr\QrOptions;
use CrazyGoat\ScanMePHP\ModuleStyle;
use CrazyGoat\ScanMePHP\Renderer\Options\SvgOptions;

echo $scanme->render(
    'https://example.com',
    'qrcode',
    'svg',
    new QrOptions(errorCorrection: ErrorCorrectionLevel::High),
    new SvgOptions(
        moduleSize: 8,
        foregroundColor: '#1B3A57',
        backgroundColor: '#F5F0E1',
        moduleStyle: ModuleStyle::Rounded,
        label: 'Scan me',
    ),
);
```

Bags are routed by the interface they implement, so order does not matter and
either may be omitted. A bag nobody claims is an error rather than a silent
no-op — the options that do not fit are exactly the ones you cared about.

### Render options

Every renderer's bag carries these:

| Option | Default | Meaning |
| --- | --- | --- |
| `moduleSize` | `10` | Pixels (or CSS px) per module; fixed at 1 for ASCII |
| `quietZone` | `null` | Override the margin; `null` uses what the symbology requires |
| `barHeight` | `null` | Height of the bars, in modules; `null` uses the symbology's own |
| `foregroundColor` | `#000000` | Dark modules |
| `backgroundColor` | `#FFFFFF` | Light modules |
| `invert` | `false` | Draw the symbol light on dark: the two colours are swapped, and ASCII output swaps its glyphs |
| `label` | `null` | Caption drawn under the symbol |
| `showText` | `true` | Print the human-readable interpretation a linear symbology carries |

Plus, per renderer: `SvgOptions` adds `moduleStyle` and `roundFinderRegions`,
`PngOptions` adds `compressionLevel` (0–9), `HtmlOptions` adds `fullDocument`
and `title`, and `AsciiOptions` adds `sideMargin`.

The quiet zone default is worth knowing about: four modules for QR, eleven left
and seven right for EAN-13, nine and seven for UPC-E. Those widths are part of
being scannable, not a matter of taste. An explicit value still wins, including
a smaller or zero one — a caller rendering a preview into a tight layout is
entitled to that, and it is their call to make.

### Generator options

`QrOptions` takes `errorCorrection` (L/M/Q/H) and an optional `version` floor.
`DataMatrixOptions` takes `rectangular` and an optional exact `size`. The
linear symbologies take none: their geometry is fixed by the standard.

## Output methods

```php
// A string
$svg = $scanme->render('https://example.com', 'qrcode', 'svg');

// A file, written under LOCK_EX so a concurrent request cannot read half of it
$scanme->toFile('/var/www/qr.png', 'https://example.com', 'qrcode', 'png');

// A data: URI for an <img src> or a CSS background
$uri = $scanme->dataUri('https://example.com', 'qrcode', 'svg');

// The modules themselves, for a custom renderer or an image pipeline
$symbol = $scanme->generate('https://example.com', 'qrcode');

// One encode, many outputs
$png = $scanme->renderSymbol($symbol, 'png');
$svg = $scanme->renderSymbol($symbol, 'svg');

// The MIME type, so a controller never hardcodes one
$scanme->getContentType('svg');   // image/svg+xml
```

In a controller that is:

```php
return new Response(
    $scanme->render($payload, Symbology::QrCode, Format::Svg),
    200,
    ['Content-Type' => $scanme->getContentType(Format::Svg)],
);
```

## Errors and exceptions

The classes are in `CrazyGoat\ScanMePHP\Exception`. They have no common base class.

| Exception | When |
|---|---|
| `UnknownGeneratorException`, `UnknownRendererException` | No generator or renderer has this name. |
| `UnsupportedDataException` | The symbology cannot encode the data. Also when the data is over the largest capacity of the symbology and you give no generator options. |
| `InvalidDataException` | A direct encoder gets empty data, or the forced mode cannot encode the data. |
| `DataTooLargeException` | You give generator options, and the data does not fit in the pinned version or size, or in the largest symbol. Also when the data is over the input length limit of the symbology. |
| `IncompatibleRendererException` | The renderer cannot draw this symbol, for example its module shape or its text. |
| `UnsupportedOptionsException` | No component takes an option bag, or two bags take the same slot. |
| `InvalidConfigurationException` | A version or a module size is out of range, or the output would be too large (see below). |
| `RenderException` | A colour is not `#RRGGBB`, a label cannot be drawn (SVG and HTML: more than 4096 bytes; PNG and GD: a character without a glyph), an extension or image format is missing, or the image cannot be written. |
| `NoBackendAvailableException` | No encoder backend of the generator can do the job, for example in a custom `BackendSelector` without the portable QR backend. |
| `FileWriteException` | `toFile()`: the directory is not writable, or the write fails. |
| `\InvalidArgumentException` | A negative quiet zone or side margin, a bar height below 1, or a compression level or quality out of range. |

The size limits:

- PNG and GD: 20000 pixels per side. GD WebP: 16383. ImageMagick: 10000. SVG and HTML: 100000.
- ASCII: 500 modules per side, quiet zone and side margin included. A symbol that is wider or
  taller than that by itself, such as a long Code 128, still renders.
- A quiet zone or a bar height of more than a million modules is always refused.

The ASCII formats do not check the colours, because they do not use them. They remove control and
bidirectional control characters from all text. SVG and HTML remove the characters that XML does
not allow.

## When a pair does not fit

Renderers are swappable, including ones written outside this library, so the
facade cannot assume every renderer copes with every symbol. A renderer that
paints character cells has no way to draw MaxiCode's hexagons; one with no font
engine cannot print the digits an EAN symbol supplies. The alternative to
reporting the mismatch is emitting something that looks like a barcode and does
not scan.

```php
$scanme->supports('ean13', 'svg');   // true — asked without encoding anything
```

`supports()` answers before encoding, so it sees only symbology-level facts.
For a question about one particular payload, ask about a built symbol:

```php
use CrazyGoat\ScanMePHP\Compatibility;

$reasons = Compatibility::check($symbol, $renderer, $options);
// [] when it renders; otherwise one plain-language reason per problem
```

Rendering an impossible pair throws `IncompatibleRendererException` naming
every reason. Data a symbology cannot take at all throws
`UnsupportedDataException`, naming what it does accept:

```
The UPC-E symbology cannot encode the given data;
it accepts 7 or 8 UPC-E digits, or a UPC-A that compresses to one
```

## Extending

Nothing in the default registry is privileged. Take it, add your own, hand it
to `Scanme` — a registration under an existing name replaces it, which is how
you swap the SVG renderer for one that suits your house style without forking.

```php
use CrazyGoat\ScanMePHP\Defaults;
use CrazyGoat\ScanMePHP\Scanme;

$scanme = new Scanme(
    Defaults::registry()
        ->addRenderer(new MyPdfRenderer())
        ->addGenerator(new PharmacodeGenerator())
);

echo $scanme->render('117', 'pharmacode', 'pdf');
```

A renderer implements four methods (`getFormat`, `getContentType`,
`getCapabilities`, `render`) and receives a `Symbol` — a plain two-level bitmap
with a width, a height and optional per-row heights — so it needs no knowledge
of the symbology that produced it. A generator implements four as well
(`getCapabilities`, `canEncode`, `generate`, `getActiveBackend`) and owns its
own backend selection; there is no base class to inherit.

## Performance

QR ships four interchangeable encoding backends producing identical modules.
The generator picks the fastest one that can run on the host, at runtime, with
no configuration — which one won is visible only through introspection:

```php
use CrazyGoat\ScanMePHP\Generator\Qr\QrGenerator;

$qr = new QrGenerator();
$qr->getActiveBackend()?->getName();          // 'native', 'ffi', 'bitset' or 'portable'
$qr->getBackendSelector()->force('portable'); // pin one, for a benchmark or a test
```


| Backend | Versions | Requirements | Relative Speed |
|---|---|---|---|
| `native` | v1–v40 | 64-bit PHP + `scanmeqr` extension | **7–9×** faster (a v10 code in ~7 µs) |
| `ffi` | v1–v40 | 64-bit PHP + FFI + `libscanme_qr` library | **6–8×** faster (a v10 code in ~8 µs) |
| `bitset` | v1–v27 | 64-bit PHP | baseline (bitset fast path) |
| `portable` | v1–v40 | PHP 8.4+, 32- or 64-bit | baseline — same fast path for v1–v27, scalar pipeline for v28–v40 |

The other thirty symbologies are pure PHP throughout and encode in single-digit
microseconds; for them the renderer is the cost that matters.

### Capacity (Byte Mode)

Maximum data length for URL/text encoding (Byte mode) at different QR versions:

| Version | Size | L (Low) | M (Medium) | Q (Quartile) | H (High) |
|---|---|---|---|---|---|
| v1 | 21×21 | 17 | 14 | 11 | 7 |
| v10 | 57×57 | 271 | 213 | 151 | 119 |
| v27 | 125×125 | 1465 | 1125 | 805 | 625 |
| v40 | 177×177 | **2953** | **2331** | **1663** | **1273** |

**Note:** the `bitset` backend supports up to v27 (1465 bytes max). For larger data, the portable Encoder's v28–v40 pipeline is automatically used.

### Benchmark Results

Measured on PHP 8.5 (`opcache.jit=tracing`) / Apple M-series, 500 iterations per case, median latency:

| Test case | `portable` | `bitset` | `ffi` | `native` | Speedup (portable/native) |
|---|---|---|---|---|---|
| v1 (21×21) L | 0.016 ms | 0.015 ms | 0.003 ms | 0.002 ms | **7×** |
| v5 (37×37) L | 0.031 ms | 0.031 ms | 0.004 ms | 0.004 ms | **8×** |
| v10 (57×57) L | 0.061 ms | 0.060 ms | 0.008 ms | 0.009 ms | **7×** |
| v20 (97×97) L | 0.195 ms | 0.200 ms | 0.025 ms | 0.030 ms | **6.5×** |

Before the 2026-08 optimisation pass pure PHP took 0.425 ms (v1) and 3.2 ms
(v10); the pure-PHP encoders are now 20–50× faster, so the native tiers matter
mostly for high-volume generation. Without the JIT pure PHP is ~4× slower.

The C++ library alone encodes v1 in ~1.5 µs, v10 in ~6 µs and v40 in ~80 µs
(`clib/bench/scanme_bench`); the rest is the PHP boundary.

All four encoders produce identical, spec-compliant QR codes verified against [nayuki's reference implementation](https://www.nayuki.io/page/qr-code-generator-library).

Run the benchmark yourself:

```bash
php bench/benchmark_encoder.php        # QR encoding, 200 iterations
php bench/benchmark_encoder.php 500    # 500 iterations
php -d extension=php-ext/modules/scanmeqr.so bench/benchmark_all.php 500   # incl. the extension

php bench/benchmark_render.php all 200            # every output format, one QR symbol
php bench/benchmark_render.php svg 500 1400       # one format, a 1400-byte payload
php bench/benchmark_render.php png 200 300 ean13  # a different symbology
```

See [BENCHMARK.md](BENCHMARK.md) for full results, the C++-only benchmark and
a description of the SIMD mask-selection kernel.

### Building the C++ Library (optional)

The native C++ encoder is optional — ScanMePHP works without it. To enable `FfiEncoder` with a
local build, run this in a ScanMePHP checkout:

```bash
cmake -S clib -B clib/build -DCMAKE_BUILD_TYPE=Release
cmake --build clib/build -j
```

In a project that installed ScanMePHP with Composer, build inside the package directory:

```bash
cmake -S vendor/crazy-goat/scanmephp/clib -B vendor/crazy-goat/scanmephp/clib/build -DCMAKE_BUILD_TYPE=Release
cmake --build vendor/crazy-goat/scanmephp/clib/build -j
```

The build creates `libscanme_qr.so` on Linux and `libscanme_qr.dylib` on macOS. Leave the file
in `clib/build/`; you do not need to copy it. In a Composer project,
[a ScanMePHP update removes this build](#composer-updates-remove-manual-files).

`clib/build/` is not rebuilt when you update the sources. After you pull a new version, run
`cmake --build clib/build -j` again, or delete the directory. Do not copy `clib/build/` from a
development machine to a production server.

#### ffi.enable

The default, `ffi.enable=preload`, allows FFI on the command line, but not in a web SAPI such as
PHP-FPM or the built-in server (`php -S`). To use the FFI library there, set this in `php.ini`:

```ini
ffi.enable=true
```

This setting allows every PHP script on that server to use FFI. If FFI is not allowed, or the
library cannot be loaded, the QR generator uses a pure-PHP backend without an error. An `FfiEncoder`
that you create yourself throws `FFI\Exception`.

#### FFI library search paths

The `ffi` backend can run only when the `ffi` extension is loaded and it finds the library. The
`native` backend has a higher priority. It looks for the library in these two places, in this order:

1. `vendor/crazy-goat/scanmephp/ffi-binaries/<platform name>`, where the platform name is one
   from the table in
   [Manual Binary Installation](#manual-binary-installation)
2. `clib/build/libscanme_qr.so` (Linux) or `clib/build/libscanme_qr.dylib` (macOS), inside the
   ScanMePHP package directory (`vendor/crazy-goat/scanmephp/` in a Composer project)

On a system or processor without a platform name (for example riscv64 or FreeBSD), only the second
place is searched.

A library that any user on the machine can replace is skipped, and the next place or the next
encoder is used. This is the case when other users can write to the file (`chmod o+w`), or to its
directory and the directory has no sticky bit. For a symlink, the directory of the target counts
too. Parent directories and the file owner are not checked, and the check is not done on Windows.

To see why a library was skipped, look in the PHP error log (`stderr` on the command line, if
`error_log` is not set). The message starts with `ScanMePHP: FFI library` and names the path to
fix, for example with `chmod o-w <path>`. No message is written when PHP does not allow FFI. A build made with `umask 000`, for example in a Docker
image, or a mounted directory that shows mode `0777`, is skipped in this way.

This check applies only to the two places above. An `FfiEncoder` that you create yourself loads
the path that you give it.

Your project root and the current working directory are not searched. To use a library in any
other place, pass its path to `FfiEncoder`:

```php
use CrazyGoat\ScanMePHP\ErrorCorrectionLevel;
use CrazyGoat\ScanMePHP\FfiEncoder;

$encoder = new FfiEncoder('/path/to/libscanme_qr.so'); // .dylib on macOS
$matrix = $encoder->encode('https://example.com', ErrorCorrectionLevel::Medium);
```

##### Composer updates remove manual files

When Composer updates or reinstalls ScanMePHP from a release archive (the default), it replaces
the whole `vendor/crazy-goat/scanmephp/` directory. A library that you copied or built there is
removed, so you must copy or build it again. For a permanent setup, keep the library outside
`vendor/` and pass its path to `FfiEncoder`, as shown above.

## Names

| Name | What it is |
|---|---|
| `ScanMePHP` | The project and the GitHub repository; PHP namespace `CrazyGoat\ScanMePHP` |
| `crazy-goat/scanmephp` | The Composer package of the library |
| `scanmeqr` | The PHP extension: the module name (`extension=scanmeqr.so`, `php -m`) |
| `crazy-goat/qrcode-ext` | The PIE package that builds `scanmeqr` |
| `libscanme_qr` | The C++ library that `FfiEncoder` loads |
| `scanme_qr.c`, `php_scanme_qr.h`, `PHP_SCANME_QR_VERSION` | Extension sources and version macro. They keep the old name of the module, which 0.4.x renamed to `scanmeqr` |

## Requirements

- PHP >= 8.4, 64-bit (CI tests 8.4, 8.5 and 8.6 on Linux; releases after v0.7.0 have a prebuilt extension for 8.4, 8.5 and 8.6)
- Upgrading from 0.x? See [UPGRADING.md](UPGRADING.md)
- On Windows only the pure-PHP path is expected to work, and it is not tested
- No extensions required (`GdRenderer` needs `ext-gd`, `ImagickRenderer` needs `ext-imagick`)
- No external dependencies
- Optional: C++20 compiler + CMake for native FFI encoder

## Testing

```bash
composer test                 # the full suite
bin/lint.sh                   # PHP-CS-Fixer, Rector, PHPStan, clang-format, shellcheck, hadolint

composer decoders:install     # zxing-cpp and the reference encoders, in .decoders/ (Python 3.11+)
composer test:roundtrip       # every symbology, read back by a real decoder
```

The round-trip suite skips when the decoder is absent, unless
`SCANME_REQUIRE_DECODER=1` is set — which CI does, because a gate that silently
disappears is worse than no gate at all.

Both run on every pull request, on PHP 8.4.

## Examples

The [gallery](examples/index.md) shows every symbology, each drawn by every
renderer that can draw it. It is committed, so you can read it without running
anything. To regenerate it after a change, run:

```bash
php examples/gallery.php
```

The script writes `examples/index.md`, `examples/codes/` and `examples/assets/`.
`tests/ExamplesTest.php` runs it on every CI build and fails when the committed
files differ from the new ones. See [`examples/README.md`](examples/README.md).

## License

MIT — see [LICENSE](LICENSE).

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md).
