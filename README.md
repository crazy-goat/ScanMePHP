# ScanMePHP

**The fastest pure PHP QR code generator with optional native C++ acceleration.**

Generate QR codes in PHP without dependencies — then go **5–8× faster** with a single C++ library. Zero bloat, maximum speed, production-ready.

QR encoding algorithms are based on [Nayuki's QR Code generator](https://www.nayuki.io/page/qr-code-generator-library).

## Why ScanMePHP?

**🚀 Blazing Fast — 3-Tier Performance**
- **Fast pure PHP**: bitwise mask selection and packed Reed–Solomon — a v10 code in ~60 µs with the JIT, no extensions needed
- **Native C++ via FFI / extension**: another 5–8× (a v10 code in ~8–9 µs); SIMD mask selection with runtime AVX2/AVX-512 dispatch on x86-64, NEON on arm64
- **64-bit Optimized**: int-pair bit packing (no extensions needed), on PHP 8.4+
- **Portable Fallback**: works on any 64-bit PHP 8.4+; Composer refuses 32-bit PHP

Auto-selects the fastest encoder available — no configuration needed.

**📦 Zero Dependencies**
- No Composer packages to install
- No GD, Imagick, or extensions required
- Single `composer require`, instant QR codes

**🎨 9 Renderers**
SVG, PNG (pure PHP, 1-bit), HTML (div/table), ASCII (3 styles), and raster or PDF output through the optional `ext-gd` and `ext-imagick`. Works in terminals, browsers, emails, and print.

**🔧 Full QR Spec Support**
- All versions v1–v40 (17 to 2953 bytes at level L)
- All error correction levels (L/M/Q/H)
- Custom styling, colors, labels, dark mode

## Features

- **Zero dependencies** — no external packages, no PHP extensions required
- **9 built-in renderers** — SVG, PNG, GD (PNG/JPEG/WebP/GIF/AVIF, needs `ext-gd`), Imagick (also PDF and TIFF, needs `ext-imagick`), HTML (div/table), ASCII (full/half/simple blocks)
- **All QR versions** — v1–v40, all error correction levels (L/M/Q/H)
- **High performance** — pure PHP encodes v1 in ~15 µs / v10 in ~60 µs (JIT); native C++ extension/FFI adds another 5–8×
- **Customizable** — module styles, colors, labels, dark mode, margins
- **Type-safe** — strict types, enums, readonly properties, PHP 8.4+ idioms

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
2. Try to download and install the PHP extension (`scanmeqr`) — the first choice of `QRCode`.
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

`QRCode` uses the PHP extension before the FFI library and pure PHP. The Composer plugin downloads it if you [turned the download on](#checksum-verification).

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

`QRCode` accepts any non-empty data. See [Accepted input](#accepted-input).

```php
use CrazyGoat\ScanMePHP\QRCode;

$qr = new QRCode('https://example.com');
echo $qr->render();
```

### Accepted input

The `QRCode` constructor accepts any non-empty string: a URL, plain text, WiFi settings, a vCard
or binary bytes. An empty string throws `InvalidDataException`, as with the encoders. Data that
does not fit in a symbol throws `DataTooLargeException` when the code is built.

```php
$qr = new QRCode('WIFI:T:WPA;S:MyNet;P:secret;;');
```

ScanMePHP does not check what the data means. Validate untrusted input yourself.

### Encoding mode

`QRCode` encodes in Byte mode. The PHP `Encoder` also has Numeric, Alphanumeric and Kanji
(Shift JIS) mode. A compact mode can give a smaller version:

```php
use CrazyGoat\ScanMePHP\Encoder;
use CrazyGoat\ScanMePHP\Encoding\Mode;
use CrazyGoat\ScanMePHP\ErrorCorrectionLevel;

// Version 2; version 3 in Byte mode.
$matrix = (new Encoder())->encode(
    str_repeat('1', 40),
    ErrorCorrectionLevel::Medium,
    forcedMode: Mode::Numeric,
);
```

Data that the mode cannot encode throws `InvalidDataException`. `FfiEncoder` encodes only Byte
mode and throws `InvalidConfigurationException` for another mode. For a fixed version it uses the
PHP `Encoder`. `FastEncoder` and `NativeEncoder` have no mode argument.

## Renderers

ScanMePHP ships with 9 renderers. Each implements `RendererInterface` and can be passed as the `engine` parameter.

| Renderer | Output | Constructor Options |
|---|---|---|
| `FullBlocksRenderer` | ASCII `█` blocks | `sideMargin` (int or null, default: null) |
| `HalfBlocksRenderer` | ASCII `▀▄█` compact | `sideMargin` (int or null, default: null) |
| `SimpleRenderer` | ASCII `●` dots | `sideMargin` (int or null, default: null) |
| `SvgRenderer` | SVG XML | `moduleSize` (int, default: 10) |
| `PngRenderer` | PNG image (1-bit, two colours) | `moduleSize` (int, default: 10), `compressionLevel` (int 0–9, default: 1) |
| `GdRenderer` | PNG, JPEG, WebP, GIF, AVIF (needs `ext-gd`) | `format` (`GdFormat`, default: `Png`), `moduleSize` (int, default: 10), `quality` (int 0–100, default: GD default) |
| `ImagickRenderer` | PNG, JPEG, WebP, GIF, PDF, TIFF, AVIF (needs `ext-imagick`) | `format` (`ImagickFormat`, default: `Png`), `moduleSize` (int, default: 10), `quality` (int 0–100, default: ImageMagick default), `font` (string, default: ImageMagick default font) |
| `HtmlDivRenderer` | HTML `<div>` grid | `moduleSize` (int, default: 10), `fullHtml` (bool, default: false) |
| `HtmlTableRenderer` | HTML `<table>` | `moduleSize` (int, default: 10), `fullHtml` (bool, default: false) |

The SVG, PNG and HTML renderers throw `InvalidConfigurationException` when `moduleSize` is less than 1.
`PngRenderer` also throws it from `render()` when the image would be wider than 20000 pixels
(`(modules + 2 × margin) × moduleSize`).

A too large output is refused by `render()` with `InvalidConfigurationException`:

- ASCII and HTML renderers: at most 500 modules per side (`modules + 2 × margin`, also with
  `sideMargin` for the ASCII renderers).
- SVG and HTML renderers: at most 100000 pixels wide (`(modules + 2 × margin) × moduleSize`).

The SVG, PNG and HTML renderers accept `foregroundColor` and `backgroundColor` only as `#RRGGBB` (six hex
digits, upper or lower case). For any other value, for example `red` or `#FFF`, `render()` throws
`RenderException`. The ASCII renderers do not use these two options and do not check them.

The ASCII renderers draw the `margin` quiet zone on all four sides. Set `sideMargin` to use another
left and right width, for example `new FullBlocksRenderer(sideMargin: 0)` for no side columns.

The ASCII renderers print the label as one line without control characters: line breaks and tabs
become a space, other control characters and the Unicode bidi controls (U+202A-U+202E,
U+2066-U+2069) are removed, and bytes that are not valid UTF-8 become U+FFFD.

### ASCII — FullBlocksRenderer (default)

**Example:** [qrcode_fullblocks.txt](examples/generated-assets/qrcode_fullblocks.txt)

```php
use CrazyGoat\ScanMePHP\QRCode;
use CrazyGoat\ScanMePHP\QRCodeConfig;
use CrazyGoat\ScanMePHP\Renderer\FullBlocksRenderer;

$config = new QRCodeConfig(
    engine: new FullBlocksRenderer(),
    label: 'ScanMePHP',
);
$qr = new QRCode('https://example.com', $config);
echo $qr->render();
```

### ASCII — HalfBlocksRenderer

**Example:** [qrcode_halfblocks.txt](examples/generated-assets/qrcode_halfblocks.txt)

Compact output — two rows per character using `▀▄█` half-block characters.

```php
use CrazyGoat\ScanMePHP\Renderer\HalfBlocksRenderer;

$config = new QRCodeConfig(
    engine: new HalfBlocksRenderer(),
);
```

### ASCII — SimpleRenderer

**Example:** [qrcode_simple.txt](examples/generated-assets/qrcode_simple.txt)

Uses `●` dots. Works in terminals without full Unicode block support.

```php
use CrazyGoat\ScanMePHP\Renderer\SimpleRenderer;

$config = new QRCodeConfig(
    engine: new SimpleRenderer(),
);
```

### SVG — SvgRenderer

**Examples:** [qrcode.svg](examples/generated-assets/qrcode.svg) | [qrcode_rounded.svg](examples/generated-assets/qrcode_rounded.svg) | [qrcode_dark.svg](examples/generated-assets/qrcode_dark.svg) | [qrcode_with_label.svg](examples/generated-assets/qrcode_with_label.svg)

```php
use CrazyGoat\ScanMePHP\Renderer\SvgRenderer;
use CrazyGoat\ScanMePHP\ModuleStyle;

$config = new QRCodeConfig(
    engine: new SvgRenderer(moduleSize: 12),
    moduleStyle: ModuleStyle::Rounded, // Square, Rounded, or Dot
    label: 'Scan Me!',
);
$qr = new QRCode('https://example.com', $config);
$qr->saveToFile('qrcode.svg');
```

**Labels:** the SVG and HTML renderers accept a label of at most 4096 bytes and throw `RenderException` for a longer one. Characters that XML 1.0 does not allow are removed, and bytes that are not valid UTF-8 become U+FFFD.

In SVG output the label is one line, centred below the quiet zone. The image is two modules taller than without a label. The SVG renderer does not wrap or shrink the text, so a label that is wider than the code is cut off at both sides. Use a shorter label or a larger `margin` (a larger margin also makes the image wider).

### PNG — PngRenderer

**Examples:** [qrcode.png](examples/generated-assets/qrcode.png) | [qrcode_small.png](examples/generated-assets/qrcode_small.png) | [qrcode_large.png](examples/generated-assets/qrcode_large.png) | [qrcode_high_ecc.png](examples/generated-assets/qrcode_high_ecc.png)

Generates valid PNG files in pure PHP — no GD, no Imagick, no external libraries. 1 bit per pixel: black and white by default, or `foregroundColor` and `backgroundColor` as a two-colour palette. Ideal for email attachments, API responses, and print. Repeated pixel rows are stored with the PNG *Up* filter, so the default zlib level 1 already gives ~2 KB files in ~0.1 ms; pass `compressionLevel: 6` for the smallest output.

> **Note:** Labels are not supported in PNG output (no font engine). Passing a `label` will throw a `RenderException`.

```php
use CrazyGoat\ScanMePHP\Renderer\PngRenderer;

$config = new QRCodeConfig(
    engine: new PngRenderer(moduleSize: 10),
);
$qr = new QRCode('https://example.com', $config);
$qr->saveToFile('qrcode.png');

// Or use as data URI (e.g. in <img> tags)
$dataUri = $qr->getDataUri(); // data:image/png;base64,...
```

### Raster — GdRenderer

**Examples:** [qrcode_gd.png](examples/generated-assets/qrcode_gd.png) | [qrcode_gd.jpeg](examples/generated-assets/qrcode_gd.jpeg) | [qrcode_gd.webp](examples/generated-assets/qrcode_gd.webp)

Draws through [`ext-gd`](https://www.php.net/manual/en/book.image.php) and writes PNG, JPEG, WebP, GIF or AVIF, in colour and with a label. `ext-gd` is optional: without it, or without support for the requested format, `render()` throws a `RenderException`.

- Colours must be `#RRGGBB`.
- Labels use a built-in GD font and accept printable ASCII only. For other characters use `SvgRenderer`.
- `quality` applies to JPEG, WebP and AVIF. PNG and GIF ignore it.
- Modules are square; `moduleStyle` is ignored.
- The image can be at most 20000 pixels wide and high, a WebP image at most 16383.

```php
use CrazyGoat\ScanMePHP\Renderer\GdFormat;
use CrazyGoat\ScanMePHP\Renderer\GdRenderer;

$config = new QRCodeConfig(
    engine: new GdRenderer(GdFormat::Webp, moduleSize: 10, quality: 90),
    foregroundColor: '#1A237E',
    label: 'Scan me',
);
$qr = new QRCode('https://example.com', $config);
$qr->saveToFile('qrcode.webp');
```

### Raster and PDF — ImagickRenderer

**Examples:** [qrcode_imagick.png](examples/generated-assets/qrcode_imagick.png) | [qrcode_imagick.tiff](examples/generated-assets/qrcode_imagick.tiff) | [qrcode_imagick.pdf](examples/generated-assets/qrcode_imagick.pdf)

Draws through [`ext-imagick`](https://www.php.net/manual/en/book.imagick.php) and writes PNG, JPEG, WebP, GIF, PDF, TIFF or AVIF, in colour and with a label. `ext-imagick` is optional: without it, or without support for the requested format, `render()` throws a `RenderException`.

- A PDF holds the raster image, one pixel per point. It is not vector output.
- Some ImageMagick packages (older Debian and Ubuntu releases, for example Ubuntu 22.04) disable PDF in `policy.xml`. Then `render()` throws a `RenderException`. The same policy file can set a size limit lower than the one below.
- Colours must be `#RRGGBB`.
- A label is one line of UTF-8 text and is drawn as it is. It needs a font: pass `font` (path of a font file), or the ImageMagick default font is used. The font must have the characters of the label.
- `quality` applies to JPEG, WebP and AVIF. The other formats ignore it. 0 is the lowest quality, the same as 1. For WebP, some ImageMagick 6 versions (for example 6.9.12) apply only 100.
- Modules are square; `moduleStyle` is ignored.
- The image can be at most 10000 pixels wide and high. An image near this limit needs up to about 3.3 GB of memory, depending on the format. PHP's `memory_limit` does not count or restrict it.
- If ImageMagick cannot write the image, for example at a resource limit, `render()` throws a `RenderException`.

```php
use CrazyGoat\ScanMePHP\Renderer\ImagickFormat;
use CrazyGoat\ScanMePHP\Renderer\ImagickRenderer;

$config = new QRCodeConfig(
    engine: new ImagickRenderer(ImagickFormat::Tiff, moduleSize: 10),
    label: 'Scan me',
);
$qr = new QRCode('https://example.com', $config);
$qr->saveToFile('qrcode.tiff');
```

### HTML — HtmlDivRenderer

**Examples:** [qrcode_div.html](examples/generated-assets/qrcode_div.html) | [qrcode_div_full.html](examples/generated-assets/qrcode_div_full.html) | [qrcode_div_inverted.html](examples/generated-assets/qrcode_div_inverted.html) | [qrcode_div_label.html](examples/generated-assets/qrcode_div_label.html)

Renders QR as a `<div>` flexbox grid with inline styles. No external CSS needed.

```php
use CrazyGoat\ScanMePHP\Renderer\HtmlDivRenderer;

$config = new QRCodeConfig(
    engine: new HtmlDivRenderer(moduleSize: 10, fullHtml: false),
    label: 'ScanMePHP',
);
$qr = new QRCode('https://example.com', $config);

// Fragment only (for embedding)
$html = $qr->render();

// Full HTML page
$config = new QRCodeConfig(
    engine: new HtmlDivRenderer(fullHtml: true),
);
```

### HTML — HtmlTableRenderer

**Examples:** [qrcode_table.html](examples/generated-assets/qrcode_table.html) | [qrcode_table_full.html](examples/generated-assets/qrcode_table_full.html) | [qrcode_table_inverted.html](examples/generated-assets/qrcode_table_inverted.html) | [qrcode_table_label.html](examples/generated-assets/qrcode_table_label.html)

Same as above but uses `<table>` with `<td>` elements.

```php
use CrazyGoat\ScanMePHP\Renderer\HtmlTableRenderer;

$config = new QRCodeConfig(
    engine: new HtmlTableRenderer(moduleSize: 8, fullHtml: true),
);
```

## Configuration

All options are set via `QRCodeConfig`:

```php
use CrazyGoat\ScanMePHP\QRCodeConfig;
use CrazyGoat\ScanMePHP\ErrorCorrectionLevel;
use CrazyGoat\ScanMePHP\ModuleStyle;
use CrazyGoat\ScanMePHP\Renderer\SvgRenderer;

$config = new QRCodeConfig(
    engine: new SvgRenderer(),                          // renderer instance
    errorCorrectionLevel: ErrorCorrectionLevel::Medium,  // Low, Medium, Quartile, High
    label: 'My QR Code',                                // optional label below QR
    version: 0,                                          // QR version 1-40, 0 = auto
    margin: 4,                                           // quiet zone in modules, 0 or greater
    foregroundColor: '#000000',
    backgroundColor: '#FFFFFF',
    moduleStyle: ModuleStyle::Square,                    // Square, Rounded, Dot (SVG only)
    invert: false,                                       // swap foreground/background
);
```

`size` is a deprecated alias of `version`. With a fixed version, `QRCode` uses the PHP `Encoder`,
because the other encoders cannot honour it. Data that does not fit throws `DataTooLargeException`.

## Dark Mode (Inverted)

`invert: true` inverts every renderer: the background and the module colours are swapped, and the
ASCII renderers swap their glyphs, so the symbol is drawn light on dark.

```php
$config = new QRCodeConfig(
    engine: new FullBlocksRenderer(),
    invert: true,
    label: 'Dark Mode',
);
```

Use a custom palette by setting the normal (not inverted) colours. `invert: true` then swaps
`foregroundColor` and `backgroundColor`. Do not set them already swapped: `invert: true` with
`foregroundColor: '#FFFFFF'` and `backgroundColor: '#000000'` renders the normal dark-on-light symbol.
This example draws gold modules on a near-black background:

```php
$config = new QRCodeConfig(
    engine: new SvgRenderer(),
    invert: true,
    foregroundColor: '#101010',   // becomes the background when inverted
    backgroundColor: '#FFD700',   // becomes the module colour when inverted
);
```

## Output Methods

```php
$qr = new QRCode('https://example.com', $config);

$qr->render();              // returns string
$qr->saveToFile('qr.svg');  // writes to file
$qr->getDataUri();          // data:image/svg+xml;base64,...
$qr->toBase64();            // raw base64
$qr->toHttpResponse();      // sends Content-Type header, outputs, exits
$qr->getMatrix();           // raw Matrix object
$qr->validate();            // false if the data does not fit or is invalid
echo $qr;                   // __toString() calls render()
```

`validate()` encodes the data. It returns `false` only for `DataTooLargeException` and
`InvalidDataException`, for example when the data does not fit in the requested `version`. It does
not catch other failures, for example `FFI\Exception` or `RuntimeException` from a broken native
backend, because they say nothing about the data. A custom encoder must throw one of these two
exceptions to reject data. An empty string never reaches `validate()`: the constructor throws first.

## Errors and exceptions

The classes are in `CrazyGoat\ScanMePHP\Exception`. They have no common base class.

| Exception | When | What to do |
|---|---|---|
| `InvalidDataException` | The data is empty (`new QRCode()`, `encode()`), or the forced mode cannot encode it. | Check the input, or use Byte mode. See [Accepted input](#accepted-input). |
| `DataTooLargeException` | The data does not fit in version 40, or in the fixed `version`. Thrown when the data is encoded (`render()`, `getMatrix()`, `encode()`, `getMinimumVersion()`), not by `new QRCode()`. | Use shorter data, a lower error correction level, or a larger or automatic `version`. |
| `InvalidConfigurationException` | `version` or `size` is outside 0-40, the two differ, `margin` is negative, a `moduleSize` is below 1, or `FfiEncoder` gets a mode other than Byte. | Correct the argument. |
| `InvalidConfigurationException` | `render()`: the image would be too large. The limit per side is 20000 pixels for `PngRenderer` and `GdRenderer` (WebP 16383), 10000 for `ImagickRenderer`, and 100000 for the SVG and HTML renderers. The ASCII and HTML renderers also accept at most 500 modules per side, with the margin. | Use a smaller `moduleSize` or `margin`. |
| `RenderException` | `render()`: a colour is not `#RRGGBB` (the ASCII renderers do not check). | Correct the colour. |
| `RenderException` | `render()`: `PngRenderer` gets a label; SVG and HTML get one over 4096 bytes; `GdRenderer` gets one that is not printable ASCII; `ImagickRenderer` gets one that is not one line of valid UTF-8, or a missing font file. | Change or remove the label, or use another renderer. |
| `RenderException` | `render()`: `ext-gd`, `ext-imagick` or the image format is missing, or the image cannot be compressed or written. | Install the extension, or use another format or renderer. |
| `FileWriteException` | `saveToFile()`: the directory does not exist or is not writable, or the write fails. | Create the directory or change its permissions. |
| `\InvalidArgumentException` | `compressionLevel` of `PngRenderer` is outside 0-9, or `quality` of `GdRenderer` or `ImagickRenderer` is outside 0-100. | Correct the argument. |
| `\RuntimeException` | `NativeEncoder` finds no native library. `new FfiEncoder()`: `ext-ffi` or the file is missing. `new FastEncoder()` on 32-bit PHP. | Install the native code, or use `Encoder`. |
| `\FFI\Exception` | `new FfiEncoder()`: PHP does not allow FFI ([`ffi.enable`](#ffienable)), or the file is not a usable library. It is an `Error`, so `catch (\Exception)` does not catch it. | Set `ffi.enable`, or correct the path. |

`validate()` does not render. It does not report a bad colour, a bad label or a too large image,
so `render()` can still throw after `validate()` returned `true`. See
[Output Methods](#output-methods).

## Custom Renderer

Implement `RendererInterface`:

```php
use CrazyGoat\ScanMePHP\RendererInterface;
use CrazyGoat\ScanMePHP\Matrix;
use CrazyGoat\ScanMePHP\RenderOptions;

class MyCustomRenderer implements RendererInterface
{
    public function render(Matrix $matrix, RenderOptions $options): string
    {
        $output = '';
        $size = $matrix->getSize();
        for ($y = 0; $y < $size; $y++) {
            for ($x = 0; $x < $size; $x++) {
                $output .= $matrix->fastGet($x, $y) ? '#' : ' ';
            }
            $output .= "\n";
        }
        return $output;
    }

    public function getContentType(): string
    {
        return 'text/plain';
    }
}
```

Read modules with one of two methods:

- `$matrix->get($x, $y)` checks the bounds and returns `false` outside the symbol. Use it when the
  coordinates can be out of range.
- `$matrix->fastGet($x, $y)` does not check the bounds. Use it only when `0 <= $x, $y < getSize()`,
  as in the loop above.

`fastSet($x, $y, $value)` is the matching write without a bounds check. The same condition applies.

## Performance

ScanMePHP includes four encoder implementations. `QRCode` auto-selects the fastest available:

| Encoder | Versions | Requirements | Relative Speed |
|---|---|---|---|
| `NativeEncoder` | v1–v40 | 64-bit PHP + `scanmeqr` extension | **6.5–8×** faster (a v10 code in ~9 µs) |
| `FfiEncoder` | v1–v40 | 64-bit PHP + FFI + `libscanme_qr` library | **5–8×** faster (a v10 code in ~8 µs) |
| `FastEncoder` | v1–v27 | 64-bit PHP | baseline (bitset fast path) |
| `Encoder` | v1–v40 | 64-bit PHP 8.4+ | baseline — same fast path for v1–v27, scalar pipeline for v28–v40 |

`NativeEncoder` is the class that you use from PHP. The `scanmeqr` extension registers only
`NativeEncoderCore`. When the extension is loaded, `NativeEncoder` extends `NativeEncoderCore`.
Without the extension, `NativeEncoder` uses the FFI library.

**`NativeEncoder` has no pure-PHP fallback.** `QRCode` picks an available encoder and ends at pure
PHP. `NativeEncoder` requires native code. Without the `scanmeqr` extension and without a usable
library in the [search paths](#ffi-library-search-paths), `encode()` throws `\RuntimeException`:

```text
No native ScanMePHP library available: build the FFI library (cmake -S clib -B clib/build && cmake --build clib/build), check that other users cannot write to it (see the PHP error log), enable the ext-ffi extension and allow it with ffi.enable, or install the scanmeqr PHP extension.
```

### Capacity (Byte Mode)

Maximum data length in bytes (Byte mode) at different QR versions:

| Version | Size | L (Low) | M (Medium) | Q (Quartile) | H (High) |
|---|---|---|---|---|---|
| v1 | 21×21 | 17 | 14 | 11 | 7 |
| v10 | 57×57 | 271 | 213 | 151 | 119 |
| v27 | 125×125 | 1465 | 1125 | 805 | 625 |
| v40 | 177×177 | **2953** | **2331** | **1663** | **1273** |

**Note:** The v27 limit applies only to FastEncoder's own fast path (1465 bytes at ECL L). For larger data, `FastEncoder::encode()` passes the work to the portable `Encoder`, so it accepts the same data up to v40. The native encoders handle v1–v40 themselves.

### Benchmark Results

Measured in August 2026 on PHP 8.5 (`opcache.jit=tracing`) / Apple M-series, 500 iterations per case, median latency:

| Test case | Encoder | FastEncoder | FfiEncoder | NativeEncoder | Speedup (Encoder/Ext) |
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

All four encoders produce identical, spec-compliant QR codes. The tests compare `Encoder`, `FastEncoder` and `FfiEncoder` with [nayuki's reference implementation](https://www.nayuki.io/page/qr-code-generator-library), and `NativeEncoder` with `FastEncoder` on a sample of the same data.

Run the benchmark yourself:

```bash
php bench/benchmark_encoder.php        # 200 iterations
php bench/benchmark_encoder.php 500    # 500 iterations
php -d extension=php-ext/modules/scanmeqr.so bench/benchmark_all.php 500   # incl. the extension
```

`benchmark_encoder.php` needs the [C++ library](#building-the-c-library-optional) and fails without it.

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
library cannot be loaded, `QRCode` uses the pure-PHP encoder without an error. An `FfiEncoder`
that you create yourself throws `FFI\Exception`.

#### FFI library search paths

`QRCode` uses FFI only when the `ffi` extension is loaded and the `scanmeqr` extension is not.
It looks for the library in these two places, in this order:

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
use CrazyGoat\ScanMePHP\FfiEncoder;
use CrazyGoat\ScanMePHP\QRCode;

$encoder = new FfiEncoder('/path/to/libscanme_qr.so'); // .dylib on macOS
$qr = new QRCode('https://example.com', encoder: $encoder);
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
- On Windows only the pure-PHP path is expected to work, and it is not tested
- No extensions required (`GdRenderer` needs `ext-gd`, `ImagickRenderer` needs `ext-imagick`)
- No external dependencies
- Optional: C++20 compiler + CMake for native FFI encoder

## Testing

```bash
composer test
```

`tests/DecoderRoundTripTest.php` decodes rendered codes with
[zxing-cpp](https://github.com/zxing-cpp/zxing-cpp). It needs Python 3.11 or newer:

```bash
composer decoders:install   # creates the .decoders/ virtualenv
```

Without the decoder these tests are skipped. With `SCANME_REQUIRE_DECODER=1` (CI) they fail.

The FFI tests look for the native library [in the same places as `QRCode`](#ffi-library-search-paths).
Without `ext-ffi` or the [built library](#building-the-c-library-optional) they are skipped.
With `SCANME_REQUIRE_FFI=1` (CI) they fail.
CI does not run the tests on macOS.
If `clib/build/` exists but `QRCode` cannot use the library in it, the suite fails (not on Windows).

The `NativeEncoder` tests are skipped without the `scanmeqr` extension. With
`SCANME_REQUIRE_EXTENSION=1` (CI) they fail.

## Examples

See the `examples/` directory. Run any example:

```bash
php examples/ascii_fullblocks.php
php examples/ascii_halfblocks.php
php examples/ascii_simple.php
php examples/svg_example.php
php examples/png_example.php
php examples/gd_example.php
php examples/imagick_example.php
php examples/html_div.php
php examples/html_table.php
```

`gd_example.php` needs `ext-gd` and `imagick_example.php` needs `ext-imagick`.

Generated output files are saved to `examples/generated-assets/`.

## License

MIT — see [LICENSE](LICENSE).

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md).
