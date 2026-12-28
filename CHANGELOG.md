# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

- Releases have a prebuilt `scanmeqr` extension and PIE zip for PHP 8.6, Linux glibc and musl,
  x86_64 and arm64, NTS only (#370). The default official `php:8.6` Docker images are ZTS, which has
  no prebuilt file: use an `nts` tag.

### Changed

- CI also runs the tests, the extension build and the phpt tests on PHP 8.6 (#366).

### Fixed

- On PHP 8.6, the Composer plugin does not request an extension from v0.7.0 or older, also with a
  pin. It says that the release has none (#370).
- On Windows and unsupported systems or processors, and for a development version on macOS too, the
  Composer plugin no longer advises the `native-binaries` setting, a pin or a tagged release (#370).
- With v0.6.0 or older, the Composer plugin does not request a file for Linux arm64 or PHP 8.5, also
  with a pin. Those releases have none (#370).
- The platform detection accepts the processor name in any letter case, so `AMD64` on Windows is
  x86_64 (#370).
- `docker/test.sh` builds a non-thread-safe test image for PHP 8.6 too (#370).
- The deprecated `Composer\InstallScript` no longer requests a binary that no release has (macOS,
  Windows). It says why and what you can do instead (#366).
- On macOS, the first message of the Composer plugin no longer advises the `native-binaries` setting
  or a checksum pin, which download nothing there (#366).

## [0.7.0] - 2026-12-28

### Added

- `QRCodeConfig` has a `version` parameter and property: the QR version 1-40, 0 = auto (#77).
- `GdRenderer` writes PNG, JPEG, WebP, GIF and AVIF through the optional `ext-gd`, with colours
  and printable ASCII labels. Images are limited to 20000 pixels per side, WebP to 16383 (#7).
- Tests for the native paths: the `scanmeqr` extension at empty and maximum input, `NativeEncoder`
  against `FastEncoder`, and Composer plugin activation, events and a download with a wrong checksum.
  With `SCANME_REQUIRE_EXTENSION=1` (CI) the extension tests fail instead of being skipped when the
  extension is not loaded (#127, #128).
- `ImagickRenderer` writes PNG, JPEG, WebP, GIF, PDF, TIFF and AVIF through the optional
  `ext-imagick`, with colours and labels (also with your own font file). A PDF holds a raster
  image, not vector paths. Images are limited to 10000 pixels per side. When ImageMagick cannot
  write the image, `render()` throws a `RenderException` (#8).
- Golden file tests for the SVG, HTML and ASCII renderers, and a CRC and zlib test for
  `PngEncoder` (#135).
- Tests for `RenderOptions` and `QRCodeConfig::toRenderOptions()` (#138).
- A test fails when a struct or a function in `src/ffi/scanme_qr.h`, which `FFI::cdef()` reads,
  does not match `clib/include/scanme_qr.h` (#250).
- `bin/lint.sh` runs clang-tidy on `clib/` and `php-ext/` (checks in `.clang-tidy`). The CI `lint`
  job installs clang-tidy 23.1.8 (#247).
- Composer plugin: `"extra": {"scanmephp": {"native-binaries": true}}` in your `composer.json` turns
  the download of native binaries on. You copy no checksum: the package ships them in
  `checksums.json`. Pins in `extra.scanmephp.checksums` still work and win. The first release with a
  `checksums.json` is the first one where the setting downloads anything (#260, #63).
- Prebuilt PIE binaries of the `scanmeqr` extension for Linux with glibc (built on Ubuntu 22.04) and
  musl (Alpine), x86_64 and arm64, PHP 8.4 and 8.5, NTS only. PIE 1.4.0 or newer downloads them for
  `crazy-goat/qrcode-ext` and compiles on every other system. PIE 1.3.8 to 1.3.13 always compiles;
  PIE 1.3.7 and older cannot install a release with this setting. The glibc binaries need glibc 2.34
  or newer (#30).
- Tests for `FastEncoder` with empty input and with data that fills version 40 (#129).
- Tests for `Matrix`: size of every version, coordinates of `set()` and `get()`, writes out of range,
  `getPackedRows()` against `getData()` and a repeated XOR mask (#130).
- QR reference tests against qrcodegen for every version (1-40) at every level, with digits,
  alphanumerics, UTF-8 and binary data, at exact capacity and with padding, and capacity tests
  of `getMinimumVersion()`, `FastEncoder` and `FfiEncoder` for the byte mode limits (#126).
- CI runs the tests on PHP 8.5 as well as 8.4, and fails when the line coverage of `src/` is below
  90%. The README says that only the pure-PHP path is expected to work on Windows, and that it is
  not tested (#133).
- Docblocks on the public API, for example the unit of `margin` and what `size` means (#161).
- The README says that `NativeEncoder` throws `RuntimeException` without native code and does not
  fall back to pure PHP (#159).
- `EncoderInterface` documents the exceptions of `encode()` and that a requested version is not part
  of the interface (#156).
- README section "Errors and exceptions", and `@throws` tags on the public entry points (#155).
- The README says how `NativeEncoder` relates to the extension class `NativeEncoderCore`, and the
  benchmark scripts and C comments use these names, not `NativeEncoderExt` (#152).
- Tests: the `scanmeqr` extension is checked against the QR reference fixtures; the download
  integration test now uses a local HTTP server; behaviour is asserted where tests asserted only a
  type, source text or nothing (#134, #137, #139, #141, #142, #268).
- A release publishes the `scanmeqr` extension file for PHP 8.5 and for Linux arm64, and the FFI
  library for Linux arm64, with checksums and attestations. The Composer plugin asks for no file that
  a release does not have, also with a pin, and says so (#357).

### Changed

- The default output of `FullBlocksRenderer`, `HalfBlocksRenderer` and `SimpleRenderer` now has the
  `RenderOptions::$margin` quiet zone (default 4) on the left and right too, not only above and
  below. The `sideMargin` constructor argument is now `?int` with default `null` (use the margin).
  An explicit value, also `0`, overrides the margin. To get the old output, pass `sideMargin: 0` (#80).
- The pure-PHP encoders (`Encoder`, `FastEncoder`) keep the modules in a byte string. A returned
  matrix needs about 1/16 to 1/32 of the memory (version 40: about 32 KB instead of 1 MB), and
  peak memory of an encode is lower. The results and the `Matrix` API do not change (#109).
- CI retries the download of the build tools and stops that step after 5 minutes (#179).
- `PngRenderer` and `PngEncoder` compress the image row by row with `deflate_add()`, so the raw
  pixel data is no longer held in memory as a whole. The decoded pixels do not change (#107).
- `SvgRenderer`, `HtmlDivRenderer` and `HtmlTableRenderer` throw `RenderException` when
  `foregroundColor` or `backgroundColor` is not `#RRGGBB`. Before, they used `#000000` without an
  error. A colour with a trailing newline is now refused too (#274).
- `SvgRenderer` draws the label in the foreground colour, or in the background colour with
  `invert`. Before, it was always `#000000` (#53, #87).
- `PngRenderer` draws `foregroundColor` and `backgroundColor`. Colours other than black and white
  give a 1-bit palette PNG. It throws `RenderException` for a colour that is not `#RRGGBB`. The
  output with the default colours does not change (#88).
- `QRCode` calls the renderer once per instance and keeps the output. `render()`,
  `getDataUri()`, `toBase64()`, `saveToFile()` and `(string)` use the same output (#113).
- The tests no longer call `imagedestroy()`, which PHP 8.5 deprecates (#249).
- PHPUnit runs in strict mode: a deprecation, warning, notice, risky test or test output fails the
  run. A skipped test does not (#131).
- The `scanmeqr` extension compiles `native_encoder.c` as its own translation unit (#60).
- `bench/benchmark_encoder.php` exits with an error when the FFI library is not available. It
  printed `N/A` for FFI and measured nothing (#119).
- A release publishes the binaries of the build run that `checksums.json` names and does not build
  again on the tag. It fails when a file, a source directory or `release-build.yml` differs (#260).
- A refused download without a checksum throws `ChecksumMissingException`, a subclass of
  `DownloadException` (#184).
- `PlatformDetector::getExtensionBinaryName()` returns the name of a prebuilt extension. The
  Composer plugin and the tests use it (#194).
- `QRCode::validate()` returns `false` only for `DataTooLargeException` and `InvalidDataException`.
  Other exceptions of the encoder now reach the caller. Before, it returned `false` for every
  `\Exception`, and `\Error` such as `FFI\Exception` escaped without being documented. A custom
  encoder must throw one of these two exceptions for data that it cannot encode (#85).
- `MatrixBuilder` reads the reserved bitmap once when it places the data, not once per module.
  The output does not change (#111).
- The PHP mask formulas exist only in `MaskSelector`. `MatrixBuilder` and `FastEncoder` use
  them, and applying a mask is several times faster. The output does not change (#112).
- `QRCode` accepts any non-empty data, not only URLs: text, WiFi settings, vCard or binary
  bytes. Code that used `QRCode` to reject a value that is not a URL must check it itself (#54).
- `Encoder` packs Byte mode data into codewords without an array with one element per bit
  (versions 28-40). The output does not change (#110).
- `DataAnalyzer::isAlphanumeric()` uses one `strspn()` call. The result for non-empty data does
  not change (#118).
- `ReedSolomon` keeps its GF(256) and factor tables in static properties, so a new `Encoder` does
  not build them again. A long-running process keeps them until it ends. The output does not
  change (#117).
- The capacity and ECC tables of `Encoder` and `ReedSolomon` are class constants. The output does
  not change (#116).
- Composer now requires 64-bit PHP (`php-64bit`). On 32-bit PHP the default `QRCode` and
  `PngRenderer` failed; only `Encoder` with mode other than Byte or with version 28-40 worked (#342).
- The message of `InvalidDataException` for data that does not fit the forced mode gives the length
  of the data and the mode, not the data, which can be secret (#347).
- `new Matrix()` with module data of the wrong length and `Matrix::setData()` with a wrong grid throw
  `InvalidArgumentException`. A refused `setData()` does not change the matrix (#347).
- Mask selection and `Matrix::clone()` use less memory: about 0.5 MB instead of 1.2 MB for mask
  selection and about 0.2 KB instead of 516 KB for a clone at version 40 (#347).
- `bench/benchmark_all.php` stops with an error without the FFI library, as
  `benchmark_encoder.php` does (#348).
- `composer.json` pins exact versions of PHP-CS-Fixer, PHPStan and Rector. A new tool release can
  no longer change the lint result. Dependabot updates the pins (#251).
- Rector now applies the PHP 8.4 rule sets, and the private constants are typed. The behaviour and
  the public API do not change (#271).
- `bin/lint.sh` runs PHPStan with `--memory-limit=1G` (#271).
- PHPStan runs at level 8 (was 5) and has no baseline. PHPDoc types are more exact, and
  `Matrix::getData()` is documented as `list<list<bool>>`. The behaviour does not change (#242).
- The example scripts declare `strict_types=1`. PHPStan and PHP-CS-Fixer now check `examples/`
  and `bench/` too (#356).
- The release job does not change a published release. A new run of it only completes a draft
  (`bin/publish-release.sh`) (#346).
- The Linux FFI libraries of a release are built with `docker run`, on an arm64 runner for arm64
  (#357).

### Deprecated

- `QRCodeConfig`'s `size` parameter and property are deprecated aliases of `version`. They still
  work, also as the fourth positional argument (#77).
- `InvalidDataException::invalidUrl()`: ScanMePHP does not throw it any more (#54).

### Removed

- Dead code in `clib/`: the SIMD headers `row3_sse2.hpp`, `row3_avx2.hpp`, `row3_neon.hpp` and
  `cpuid.hpp`, which nothing included, and the `shr()`/`shl()` helpers, which shifted by 64 for a
  zero shift. The SIMD mask kernels do not change. Wrong comments about the alignment table are
  fixed (#98).
- The unused C++ function `scanme_qr_debug_penalties()`, which the shared library did not export, and
  the unused `shl1()` and `andnot()` of `Row3` (#348).
- Releases after v0.6.0 have no prebuilt files for macOS: no FFI `.dylib` and no `scanmeqr` `.so`.
  On macOS the Composer plugin downloads nothing and says why. The pure PHP encoder works; for native
  speed build the extension with PIE or build `clib/` (#357).
- GitHub Actions uses no macOS runner, so macOS is not tested in CI (#357).

### Fixed

- `FfiEncoder` and `NativeEncoder` throw `DataTooLargeException` for too much data, with the
  message of the PHP encoder. They threw `RuntimeException` or `Exception`. Direct calls to the
  extension class `NativeEncoderCore` do not change (#79).
- `DataEncoder` throws `InvalidDataException` for an invalid or incomplete Kanji byte pair. It
  skipped the pair, so the data did not match the character count (#78).
- `QRCodeConfig` throws `InvalidConfigurationException` for a version outside 0-40, and when
  `version` and `size` differ (#77).
- A fixed version is no longer ignored by the FFI encoder, the `scanmeqr` extension or a custom
  encoder. `QRCode` uses the PHP `Encoder` for such a code (#77).
- `Encoder::encode()` throws `InvalidConfigurationException` for a requested version outside
  0 (auto) to 40. It threw `InvalidArgumentException` above 40 and `DataTooLargeException` for a
  negative version (#76).
- The Composer plugin finds pinned checksums with a nested or external `vendor-dir` and with the
  `COMPOSER` variable. It takes them from the root package that Composer loaded (#301).
- On ZTS and debug PHP builds the plugin no longer downloads the prebuilt extension, which PHP
  cannot load. It says so and installs the FFI library instead (#294).
- The plugin's instructions for the extension no longer lead `php.ini` to a file in `vendor/`, which
  a Composer update removes, or to a file name that PHP does not find. They recommend PIE, then a
  copy to the extension directory as `scanmeqr.so`. The message for a development version no longer
  names an old release (#280).
- `SvgRenderer` shows the label. Before, it was drawn below the viewBox and was never visible.
  With a label, the SVG is now two modules taller. The output without a label does not change (#86).
- `RenderOptions` and `QRCodeConfig` throw `InvalidConfigurationException` for a negative
  `margin`. Before, `SvgRenderer` gave a clipped image without an error, `PngRenderer`,
  `HtmlDivRenderer` and `HtmlTableRenderer` threw `ValueError`, and the ASCII renderers drew no
  margin without an error (#90).
- `PngRenderer` and `PngEncoder` throw `RenderException` when zlib cannot compress the image
  data. Version 0.6.0 threw `\RuntimeException` (#89).
- The C API of `clib/` returns an error for a `NULL` data or result pointer. The process crashed.
  `scanme_qr_encode_matrix()` no longer leaks memory when an allocation fails. The internal debug
  entry point rejects empty data like the other entry points (#97).
- Linux libc detection no longer throws `TypeError` or `Error` when `shell_exec()` fails or is
  disabled (#94).
- `BinaryDownloader` throws `DownloadException` with the path when it cannot create the download
  directory. The Composer plugin reports it and goes on. A directory that another process creates at
  the same time is no error (#93).
- A missing FFI header file is reported by its path. `new FfiEncoder()` throws `RuntimeException`.
  The automatic lookup logs the message and uses the next encoder (#92).
- Without the PHP curl extension, `BinaryDownloader` throws `DownloadException` with a clear
  message. Before, an `Error` about an undefined constant or function stopped the Composer plugin
  (#324).
- The deprecated `Builder` throws `BuildException` with the path when it cannot create the build
  directory, not a CMake failure (#189).
- `DataEncoder::addTerminatorAndPadding()` throws `DataTooLargeException` for more bits than the
  capacity. It returned too many codewords, and the excess was lost in the matrix (#83).
- `Matrix` throws `InvalidConfigurationException` for a version outside 1-40. `new Matrix(0)` made a
  17x17 matrix, and `new Matrix(41)` failed later with `Undefined array key` (#82).
- `Encoder` honours `$forcedMode` (Numeric, Alphanumeric, Kanji, Byte) in `encode()`,
  `getMinimumVersion()` and `validateDataFits()`, and in `QRCode::getMinimumVersion()`. Before, it
  was ignored. Data that does not fit the mode throws `InvalidDataException`. Without a mode the
  output does not change (#84).
- `DataAnalyzer` no longer accepts digits with a trailing newline as numeric, or a pair with a
  byte that is not a Shift JIS trail byte as Kanji (#84).
- `FfiEncoder` throws `InvalidConfigurationException` for a mode other than Byte. Before, it
  ignored the mode (#84).
- `FfiEncoder::encode()` honours `$requestedVersion`, with the PHP `Encoder`. Before, it ignored
  the version (#116).
- `DataEncoder` rejects the Kanji byte pairs that `DataAnalyzer::isKanji()` rejects. It encoded a
  pair with an invalid trail byte (#116).
- `DataAnalyzer::isAlphanumeric()` and `isKanji()` return `false` for an empty string (#91).
- `docker/README.md` explains how to use the test image (#172).
- Removed the undated `OPTIMIZATION_RESULTS.md`, which had outdated claims (#166).
- The copyright year in `LICENSE` is 2024-2026 (#165).
- `composer.json` has a fuller description, more keywords and `support` links (#164).
- README explains the names `scanmeqr`, `scanme_qr`, `libscanme_qr` and `scanmephp` (#173).
- The releases link in README uses the repository name `ScanMePHP` (#167).
- README says what `QRCode::validate()` reports (#176).
- README documents `Matrix::fastGet()` and `fastSet()` (#171).
- The custom renderer example in README initialises `$output` (#163).
- README no longer claims 90–360× or 100× speed-ups that the benchmark table does not show, and the
  benchmark results have a date (#162).
- The headers of the extension sources say PHP 8.4+, not 8.1+ (#160).
- `AGENTS.md` lists the real runtime and dev dependencies (#170).
- `AGENTS.md` no longer says that the code has no constants (#169).
- `AGENTS.md` names the real namespace, `CrazyGoat\ScanMePHP\` (#153).
- README and `BENCHMARK.md` use the real class name `NativeEncoder`, state one speed range and
  no longer claim that 32-bit PHP works (#153).
- The ASCII renderers no longer need `ext-mbstring`, which `composer.json` did not require (#345).
- `NativeEncoder::encode()` with the `scanmeqr` extension throws `InvalidDataException` for empty
  data, as the other encoders do. It threw a plain `\Exception` (#156).
- `new QRCode()` no longer throws `RuntimeException` ("Unsupported architecture" or "Unsupported
  OS") without the `scanmeqr` extension on a system or processor that has no prebuilt binaries, for
  example riscv64 or FreeBSD. It uses a library in `clib/build`, or else the PHP encoder (#350).
- `php-ext/php_scanme_qr.h` declares the module entry of `scanmeqr` and tests
  `COMPILE_DL_SCANMEQR` (#348).
- `docker/test.sh shell` opens an interactive shell. The default command of the test image does not
  use a `clib/build/` from the host: CMake stops with an error (#348).
- `bench/benchmark_e2e.php` loads the FFI library on Linux too (#348).
- Tests that need `ext-gd` are skipped without it, `tests/make-jobs-darwin.test.sh` passes with GNU
  `nproc` in `PATH`, and the tests run the PHP examples of the README (#348).
- `new Matrix()` and `Matrix::setRawData()` accept module data whose keys are in another insertion order.
  The renderers drew a wrong symbol for it (#242).
- `Composer\InstallScript` no longer throws `TypeError` when the working directory was removed
  (#242).
- `Matrix::setData()` and `setRawData()` convert each value to `bool`. `getData()` and
  `getRawData()` could return ints or strings (#356).
- `BinaryDownloader::downloadForCurrentPlatform()` throws `DownloadException` on an unknown
  operating system or processor. It threw a plain `RuntimeException` (#356).
- The release job creates a release only when `gh release view` answers `release not found`. It took
  every error, for example a network error, as "no release" (#357).
- The `scanmeqr` extension builds with PHP 8.6, which no longer declares `XtOffsetOf`; it uses
  `offsetof` (#359).

### Security

- `Composer\InstallScript` no longer runs `git describe`. It took the tag of your project as the
  version of ScanMePHP. It now reads the version only from `vendor/composer/installed.json`. It
  downloads nothing when the version is unknown or is not a release version (#81, #50).
- The CI and release workflows pin every GitHub Action to a full commit SHA. Dependabot updates
  the pins (#68).
- The development container (`docker/`) no longer runs as root. `docker/test.sh` runs it with your
  user ID. Delete root-owned `vendor/` or `clib/build/` directories from earlier runs on Linux (#58).
- The README says when to rebuild or delete a local `clib/build/`, which can be loaded by `QRCode`
  (#59).
- `PngRenderer` throws `InvalidConfigurationException` before it allocates memory when the image
  would be wider than 20000 pixels. `PngRenderer`, `HtmlDivRenderer` and `HtmlTableRenderer`
  now refuse a `moduleSize` below 1, as `SvgRenderer` already did (#52).
- `SvgRenderer`, `HtmlDivRenderer` and `HtmlTableRenderer` remove the characters that XML 1.0
  does not allow from the label. They throw `RenderException` for a label longer than 4096 bytes.
  Bytes that are not valid UTF-8 become U+FFFD. Before, such a label was empty (#53).
- Linux libc detection reads `/proc/self/maps` and starts no process. It runs `ldd --version` only
  when that file cannot be read or names no libc (#61).
- The Composer plugin and `BinaryDownloader` use one check for a release version, and it rejects a
  trailing newline. Only such a version becomes part of the download URL (#55).
- The ASCII renderers remove control characters from the label, so a label cannot send escape
  sequences to the terminal. Line breaks and tabs become a space, and bytes that are not valid
  UTF-8 become U+FFFD (#345).
- The ASCII and HTML renderers throw `InvalidConfigurationException` before they allocate memory
  when the output would be larger than 500 modules per side, quiet zone included. The SVG and HTML
  renderers throw it when the image would be wider than 100000 pixels (#345).
- The ASCII renderers also remove the Unicode bidi controls (U+202A-U+202E, U+2066-U+2069) from
  the label, so a label cannot reorder the text in the terminal (#356).
- Release binaries and PIE zips have a keyless GitHub build provenance attestation, made by the
  manual run that builds them. The release check verifies it; `gh attestation verify` checks a
  downloaded file (#182).
- The release build pins its container images by digest (the musl FFI library is built on Alpine
  3.25, not `alpine:latest`), and CI checks the SHA-256 of shellcheck and hadolint. The `apt-get`
  steps of the release build retry and time out (#346).

## [0.6.0] - 2026-12-28

### Added

- Tests for the parts of `BinaryDownloader` that had none: a connection timeout, a target
  directory that is not writable, a pinned checksum passed to `download()` and
  `downloadForCurrentPlatform()` (#123).
- Unit tests for `src/Encoding`: published Reed-Solomon and data codeword vectors, function
  patterns, format and version information, mode indicators, data analysis and hand-counted
  mask penalties (#124).
- With `SCANME_REQUIRE_FFI=1` (CI) the FFI tests fail instead of being skipped when the native
  library is not available. They look for it like `FfiEncoder::resolveLibraryPath()` does, and
  the skip message says how to build it (#125).
- A test fails when `clib/build/` exists but `FfiEncoder` does not find or cannot load the built
  library (#178).

### Changed

- PHPStan now analyses `src/NativeEncoder.php` and `src/FfiEncoder.php`. Stubs in
  `phpstan/stubs/` declare the extension class and the FFI members. The behaviour of the
  classes does not change (#41).
- Composer plugin: a SHA-256 pinned for the installed version in `extra.scanmephp.checksums` is the
  opt-in for native binaries. Without one, the plugin starts no shell, creates no directory, opens no
  connection and prints one line. It still removes a binary that cannot be verified. Before a
  download it prints the URL and the target path (#66).
- Composer plugin: nothing is downloaded when `COMPOSER_DISABLE_NETWORK` is set (#66).
- README and `BENCHMARK.md` say that the v27 limit applies only to the own fast path of
  `FastEncoder`: `FastEncoder::encode()` passes larger data to `Encoder`, up to v40 (#148).
- The extension allocates the `data` array of `encodeRaw()` once, so the method is about 1.5 to
  2 times as fast. The result does not change (#106).

### Deprecated

- `Composer\InstallScript`: the Composer plugin replaces it. Remove it from your `composer.json`
  scripts. It will be removed in 2.0.0 (#175).
- `Builder`: nothing in ScanMePHP uses it now. Build the FFI library with `cmake`. It will be
  removed in 2.0.0 (#49).

### Fixed

- `Composer\InstallScript` says that it refused a download because no checksum is pinned. It
  no longer reports this as a failed download (#183).
- `Composer\InstallScript` no longer throws `TypeError` when `installed.json` cannot be
  read (#175).
- When `BinaryDownloader` cannot create a file in the target directory, the exception message
  now names that directory (#123).
- The extension no longer crashes on an error correction value outside 0-3:
  `NativeEncoderCore::encodeRaw()` and `encodeMatrix()` throw an `Exception`. The C API returns an
  error for such a level: `scanme_qr_encode()` returns -1 and `scanme_qr_encode_matrix()` returns
  `NULL` (#305).
- An unreadable root `composer.json` no longer aborts `composer install` with a `TypeError`. No
  checksum is pinned then (#261).
- `Matrix::getPackedRows()`, `getPackedCols()` and `applyXorMask()` throw `LengthException` for
  version 12 and above, where a row does not fit in one integer, instead of silently losing
  columns (#72).
- `ReedSolomon::getTotalDataCodewords()` returns the real data capacity. It overstated it for
  every version from 2 (#73).
- `DataAnalyzer::getBitsPerChar()` returns a `float`. It threw `TypeError` for the Numeric,
  Alphanumeric and Kanji modes (#74).
- README gives the correct number of built-in renderers: 7, not 8 (#147).
- The extension declares the return type of `NativeEncoderCore::encodeMatrix()` as
  `CrazyGoat\ScanMePHP\Matrix`. Before, the name had quotes in it, so reflection and static
  analysis could not resolve the class (#263).
- `new QRCode()` no longer throws `FFI\Exception` when a native library file exists but FFI
  cannot use it: `ffi.enable` blocks FFI (also the default `preload` in a web SAPI) or the
  library cannot be loaded. It uses the next encoder. An `FfiEncoder` that you create yourself
  still throws. README now says which `ffi.enable` value the library needs (#295).
- The Composer plugin asks for the extension file names that releases publish (`-php8.4.so`, not
  `-php84.so`), so it can download the prebuilt extension. A checksum pinned in
  `extra.scanmephp.checksums` must use the same name (#281).
- This changelog lists the `invert` fix for SVG and the ASCII bottom margin fix under 0.5.0,
  the first release that contains them (#149).
- The 0.4.8 and 0.4.9 sections of this changelog are in descending version order (#150).
- This changelog has sections and comparison links for 0.4.0 to 0.4.4. The `$moduleSize`
  parameter of `SvgRenderer` is listed under 0.4.0, not 0.4.6 (#151).
- The 0.4.5 and 0.4.6 sections of this changelog no longer list the download classes twice; they
  are under 0.4.5. The 0.5.0 section has one `Fixed` list (#149).

### Security

- `QRCode` and `NativeEncoder` no longer load an FFI library from the default search paths when
  other users can write to the file, or to its directory without the sticky bit. The next place or
  encoder is used, and the reason goes to the PHP error log when PHP allows FFI. Not checked on Windows.
  `new FfiEncoder($path)` is unchanged (#67).
- The C++ encoder rejects data of 2 GiB or more. Before, the length was cast to `int`, and the
  encoder wrote past its stack buffers. It also checks the buffer capacity before it copies the
  data (#51).
- `Composer\InstallScript` no longer compiles `clib/` when the download fails. It prints the
  `cmake` commands to run by hand (#49).

## [0.5.3] - 2026-12-28

### Added

- README section "Accepted input": `QRCode` accepts only values that pass PHP's URL validation,
  not plain text, and how to encode other data with an encoder class. The capacity table no
  longer mentions "text" encoding (#146).
- README section "Security and Supply Chain" and a `SECURITY.md`: what the Composer plugin
  downloads and when, how it is verified, the known limits and how to opt out (#145).
- Tests check the colour of every module with and without `invert` in both HTML renderers and
  in the SVG `Rounded` and `Dot` styles, and decode an inverted PNG with zxing-cpp (#122).
- Tests decode the rendered PNG codes with zxing-cpp (all error correction levels, versions 1,
  10, 25 and 40, four kinds of payload). CI installs the decoder and requires it; locally run
  `composer decoders:install` (#121).
- `composer reference:qr` regenerates `tests/fixtures/qr_reference.csv` with Nayuki's
  qrcodegen. All earlier rows are unchanged, so the fixture agrees with an independent
  encoder (#121).
- `bin/lint.sh` runs PHP-CS-Fixer, Rector, PHPStan, clang-format (new `.clang-format`),
  shellcheck and hadolint; `--fix` applies fixes first. `composer lint` and
  `composer lint-fix` call it. CI has a `lint` job that runs only this script (#241).
- Development process documentation: `docs/workflow.md` and `docs/release-workflow.md`, with
  the shared helper scripts `bin/pick-issue.sh`, `bin/worktree.sh`, `bin/worktree-done.sh` and
  `bin/worktree-setup.sh`.
- Dependabot for Composer and GitHub Actions, and a pull request template.
- CI jobs `changes`, `docs` and `ci-ok`; documentation-only changes skip the heavy jobs.
- Every release now publishes a `checksums.txt` asset with the SHA-256 of all its binaries,
  in `sha256sum` format. It is the published source for the digests a project pins in
  `extra.scanmephp.checksums`, and it verifies a manual download with
  `sha256sum -c --ignore-missing checksums.txt` (`shasum -a 256 -c` on macOS). The file ships with
  the first release that contains this change; earlier releases have no `checksums.txt`.

### Changed

- The pure-PHP encoder picks the mask about four times faster for versions 28-40, so a
  whole v40 encode takes less than half the time. The chosen mask and the output are the same
  (#101).
- PHPStan runs at level 5 (was 4).
- The C and C++ sources in `clib/` and `php-ext/` are formatted with clang-format
  (whitespace only).
- The release workflow creates the GitHub Release with `gh release create` from the
  `CHANGELOG.md` section instead of `softprops/action-gh-release`; the binaries are attached as
  before.
- CI no longer skips pull requests from outside contributors (the `check-permissions` job is
  gone).
- Code comments that were written in Polish are now in English.

### Removed

- PHP 8.2 and 8.3 support is dropped; `composer.json` now requires `^8.4`.
- The proof-of-work process: `.workflow/`, `bin/gh-branch`, `bin/pick-issue.php`,
  `bin/kb-lint.php` and `bin/README.md`.
- The committed `vendor/` placeholder and the stray `php-ext/configure~` autoconf backup.

### Fixed

- The release workflow can build the musl PHP extension again. It builds on Alpine 3.21 with the
  packages of that release, not on 3.19 with PHP from `edge` (#291).
- The musl PHP extension contains libstdc++, so it loads in the official `php:8.4-cli-alpine`
  image, which has no libstdc++ (#291).
- A failed binary download (HTTP error, cURL error, write error or checksum mismatch) no longer
  leaves an empty, partial or wrong file at the final path, where it could break
  `new QRCode()`, and no longer overwrites a file that is already there. The download goes to a
  temporary file in the same directory and is renamed atomically after the checksum matched. The
  FFI library built from source is installed the same way. Both now get mode 0644 instead of
  0755. Until then the temporary file is readable and writable by its owner only, whatever the
  umask is (#65).
- The README steps for a manual extension install now copy the downloaded file to
  `scanmeqr.so`, so PHP can load it, and show the asset names that releases publish
  (`-php8.4.so`). The outdated second table of prebuilt binaries is removed (#144).
- The README now names the two places where the FFI library is searched for, with the
  platform-specific file names. It no longer says that a library in the project root or project
  directory is found. It also says that a Composer update removes files copied or built inside
  the package directory (#143).
- Creating a `QRCode` no longer repeats the environment detection every time. On Linux it
  started a shell (`ldd --version`) for each object. `PlatformDetector::getLinuxVariant()` and
  `FfiEncoder::resolveLibraryPath()` now look up their answer once per request (once per process
  in CLI and long-running workers). A long-running process therefore needs a restart after the
  native library is installed or removed; if it is removed after the first lookup, creating a
  `QRCode` fails with "Native library not found" until then (#102).
- Build-tool detection uses `where` on Windows instead of Unix-only `which`, and falls back
  to `clang++` when `g++` is unavailable (#188).
- Building the C library on macOS no longer calls `nproc`. `make -j` uses
  `sysctl -n hw.ncpu`, then `getconf _NPROCESSORS_ONLN`, then 1 (#95).
- The source-build installer copies the FFI library under the platform-specific name used
  by the FFI resolver, so successful fallback builds can be found (#71).
- `BinaryDownloader::download()` no longer calls `curl_close()`, which is a no-op since PHP 8.0
  and deprecated since PHP 8.5 (#193).
- The binary download sets explicit cURL limits: HTTPS only (also for redirects), at most 3
  redirects, a 10 s connect timeout and `CURLOPT_SSL_VERIFYHOST` 2 (#64).
- `BinaryDownloader::download()` throws a `DownloadException` when cURL rejects one of the
  options, instead of carrying on without the rest of them (HTTPS-only, redirect limit, TLS
  checks). `BinaryDownloader::curlOptions()` is private now, so a subclass cannot override these
  settings (#256).
- `FfiEncoder` no longer crashes PHP with a segfault or an "Out of memory" error from a garbage
  matrix size. Every encoder used to build its own FFI instance and free it with the encoder;
  PHP's FFI then kept reading struct fields through a stale cache entry (the real cause, found in
  #254, is not the native library or its unloading). All encoders for one library path now share
  a single FFI instance (#201). This also skips re-parsing the header on every `NativeEncoder` call
  without the extension. CI's extension-loaded test pass is blocking again.
- `invert: true` now actually inverts the ASCII symbol and the SVG image (#32).
  `FullBlocksRenderer` and `SimpleRenderer` flipped only the quiet zone, so the QR body rendered
  byte-for-byte identically to the non-inverted output: a dark quiet zone around a normally
  polarised code — dark modules on a light field, which no scanner reads. Both now swap their
  glyphs too, the single inversion `HalfBlocksRenderer` already did.
- `SvgRenderer` inverted twice, once in `getEffectiveForegroundColor()` /
  `getEffectiveBackgroundColor()` and once by swapping the drawn module set, so the colours changed
  and the rendered image did not: dark modules came out black either way. Only the colours are
  swapped now.
- The "Dark Mode (Inverted)" README example no longer suggests combining `invert: true` with
  `foregroundColor: '#FFFFFF'` and `backgroundColor: '#000000'`, which cancels the inversion
  instead of enabling it.
- The per-module reference tests for `FullBlocksRenderer` and `SvgRenderer` asserted the buggy
  polarity (dark modules drawn as `'█'` when inverted, and the SVG path covering the *light*
  modules), so they locked the defect in. They assert the polarity of the matrix now, and
  `SimpleRenderer` has the reference test it never had.
- `Encoder::encode()` no longer rejects the payload `"0"` as empty data. Emptiness was
  checked with `empty($data)`, and `empty("0")` is `true` in PHP, so a perfectly valid
  one-character payload threw `InvalidDataException: Data cannot be empty` while
  `FastEncoder` encoded it. The check now compares against `''` explicitly (#75).
- `QRCode` no longer reports `"0"` as empty data either. The same `empty($url)` check ran
  before URL validation, so `"0"` was rejected with "Data cannot be empty" instead of the
  accurate "Invalid URL provided". `QRCode` still requires a valid URL, so `"0"` remains
  unencodable there — use an encoder directly for non-URL payloads (#75).

### Security

- `ChecksumManager::existingBinaryIsValid()` no longer trusts a binary that is already on disk when
  no checksum is pinned for it. Such a file cannot be verified, so it is now rejected and
  re-downloaded through the verified (fail-closed) path, which refuses it as well instead of
  accepting an unknown binary (#63). The installer says whether the file failed the digest or had
  no digest to check, and reports it instead of downloading when the file cannot be deleted — the
  loaders probe these paths, so a leftover file would still be loaded.
- A malformed `extra.scanmephp.checksums` can no longer abort a `composer install` (#63). A
  non-string value inside the version map was returned from `getChecksum(): ?string` as a
  `TypeError`, and a scalar section was assigned to the `?array` property as another one — both
  `\Error`s, which escape the plugin's `catch (\Exception)`. Either way the install now reads as
  "nothing is pinned", which is the fail-closed path it should have taken.
- Only a 64-character lowercase hex digest counts as a pinned checksum (#63). A pin of any other
  shape — an empty value, an uppercase digest, or a whole `sha256sum` line copied out of
  `checksums.txt` — can never match, so it is refused up front instead of downloading the binary
  and then throwing `checksumMismatch` on every install.

Native binaries are still not installed out of the box: the installer only trusts digests pinned
in the project's own `composer.json`, and a release's digests cannot be part of that release. Every
release now publishes them in `checksums.txt`, so pinning one for your platform is a copy-paste
(see the README). Making the install work without that step needs a release-process decision and is
tracked in #260.

**Behaviour change to be aware of:** `composer update` to a version whose binaries have no pinned
digest now *deletes* a previously verified binary and then refuses to replace it, so native
acceleration disappears until the digest is pinned. That is the fail-closed behaviour #63 asks for,
but it is visible to anyone who updates without pinning.

## [0.5.2] - 2026-08-26

v0.5.1 has no binaries behind it: every extension build failed, so `Create
Release` — which needs them all — was skipped. PHP 8.1 was the cause, and since
Packagist had already published v0.5.1 the tag could not be moved. Installing
0.5.1 from Composer is fine and gets the pure-PHP encoder; 0.5.2 is the version
with binaries.

### Removed

- Prebuilt extension binaries for PHP 8.1. `composer.json` has required `^8.2`
  since 0.5.0 and CI only ever tested 8.2–8.4, so those four binaries were built
  for a PHP the library refuses to install on. They also stopped building: 8.1's
  `PHP_CXX_COMPILE_STDCXX` does not accept `20`, and the C++ core needs C++20.
  Nothing in CI covered that, because the release matrix built a PHP version CI
  did not test.

### Fixed

- `config.m4` tests for `-std=c++20` directly instead of going through
  `PHP_CXX_COMPILE_STDCXX`, whose accepted arguments vary with the PHP being
  built against.

## [0.5.1] - 2026-08-26

Packagist serves v0.5.0 from `360ee07`, one commit before the tag: v0.5.0 was
re-tagged after its first release build failed on Windows, and Packagist holds
published versions immutable. Nothing a caller executes differs between the two
— the commit in between changed only comments, workflows, the README and the
CMake flags — but the way to bring the two back in line is a new tag, which is
this one.

### Added

- The extension is published as a PIE package,
  [crazy-goat/qrcode-ext](https://github.com/crazy-goat/qrcode-ext), so it can be
  built from source on platforms no prebuilt binary covers:
  `pie install crazy-goat/qrcode-ext`. The repository is generated from `php-ext/`
  and `clib/` by `bin/build-ext-mirror.sh`; it exists separately only because PIE
  requires the package name to differ from the library's and Packagist reads
  `composer.json` at a repository root.
- `php-ext/tests/*.phpt`, which exercise the extension without the Composer
  package installed — the mirror ships them and `make test` runs them.

### Changed

- The extension compiles the C++ core into itself instead of linking a prebuilt
  `libscanme_qr`, so `phpize && ./configure && make` is now the whole build and
  CMake is needed only for the FFI library and the C++ tests. On x86-64 the two
  SIMD kernels are still the only files compiled with `-mavx2` / `-mavx512f`;
  applying those flags to the whole extension would let the compiler emit
  instructions the runtime dispatcher never checked for.
- `./configure --with-scanmeqr=DIR` is now `--with-scanmeqr-clib=DIR`, and it
  defaults to `../clib` — the old name is taken by `--enable-scanmeqr`, which PIE
  needs to default to on.
- The extension reports its own version as the library's (`0.5.1`) instead of a
  frozen `1.0.0`; `bin/build-ext-mirror.sh` refuses to publish a tag that does not
  match it.
- CI builds the extension and assembles the PIE package on every run. Both were
  previously built only by `release-build.yml`, which fires on a tag — so a break
  in either was discovered with the release already tagged.

### Fixed

- `encodeRaw()` no longer emits an "Undefined property" warning before throwing
  when handed an object that is not an int-backed enum.

## [0.5.0] - 2026-08-26

Performance release (see `OPTIMIZATION_RESULTS_2026-08.md` for before/after
numbers). Minor bump rather than a patch because three things change what
callers observe:

- PHP 8.1 is no longer supported (`composer.json` requires `^8.2`)
- Windows no longer gets prebuilt binaries — the pure-PHP encoder still works
  there, but the FFI/extension fast paths need a local build
- `SvgRenderer` in the default Square style emits one `<path>` of merged
  horizontal runs instead of one `<rect>` per module — same rendered pixels,
  ~4.5× smaller files, but different markup for anyone parsing or diffing it
- `PngRenderer` defaults to zlib level 1, so files are ~1 KB larger at v10;
  pixels are unchanged and `new PngRenderer(compressionLevel: 6)` restores the
  previous size

### Added

- `clib/bench/scanme_bench` (CMake option `BUILD_BENCH`): C++-only benchmark
  with per-version latency and a per-stage breakdown (codewords, RS,
  placement, mask selection, apply); `csv` mode for scripting
- `clib/tests/test_penalty_equivalence`: checks the lane-parallel mask
  selection against the scalar nayuki-style reference for v1–v40, all ECLs,
  all 8 penalties; CI now runs the C++ tests once per SIMD kernel
- `SCANME_MASK_KERNEL=generic|avx2|avx512` environment override to force a
  mask-penalty kernel (tests/benchmarks)
- `Matrix::__construct(int $version, ?array $data = null, bool $normalized = true)`
  accepts prefilled module data so native encoders skip the `array_fill()`
  and a second per-module pass; the public raw getters still return `bool[]`
- `Matrix::fromModuleString(int $version, string $modules)`: builds a matrix
  from one `'0'`/`'1'` byte per module and stores the string as-is (reads go
  through the same `(bool) $data[$i]` path; the first write or raw-array
  getter normalises it to `bool[]`). Used by `FfiEncoder` and the `scanmeqr`
  extension; `tests/MatrixTest.php` covers the bool[] / int[] / string
  representations
- `Matrix::toModuleString()`: the symbol as one `'0'`/`'1'` byte per module,
  cached for array-backed matrices until the next write — the input all
  renderers now work on
- `PngRenderer(compressionLevel: int = 1)`: zlib level for the IDAT stream
- `PngEncoder::encodeScanlines()`: encode pre-filtered scanline bytes
- `tests/RendererTest.php`: pins every renderer to a naive per-module
  reference and to identical output for bool[] / int[] / string matrices
- `bench/benchmark_e2e.php`: component + end-to-end benchmark that can run
  against another checkout; `OPTIMIZATION_RESULTS_2026-08.md` holds the
  before/after report of the 2026-08 pass
- Agent workflow (`.workflow/workflow.md`) adapted from the workerman-bundle
  workflow: issue → feature branch → subagent implementation → review rounds
  → PR → CI → merge, with proof-of-work files under `.workflow/proof_of_work/`
  and a knowledge base under `.workflow/helpers/` (`faq.md`, `decisions.md`)
- `CONTRIBUTING.md` with contribution guidelines, linked from the README (#196)
- Workflow helper scripts in `bin/`: `gh-branch` (derive a feature branch
  from an issue), `pick-issue.php` (rank open issues by labels/age/comments),
  `kb-lint.php` (validate the knowledge base and regenerate its tag index)
- Dev tooling via `composer lint` / `composer lint-fix`: PHPStan (level 4
  with a baseline), php-cs-fixer (PSR-12), Rector (PHP 8.2+ modernizing rules)
- `composer/composer` as a dev dependency so PHPStan can resolve the
  Composer plugin interfaces in `src/Composer/`
- Docker test image (`docker/Dockerfile`) and wrapper script (`docker/test.sh`) to run the test suite on a supported PHP version (8.4 by default) without changing the system PHP; mirrors the CI environment (ffi + gd extensions, composer, C++ build tools for `clib/`)

### Changed

- Renderers rewritten around `Matrix::toModuleString()` and whole-matrix
  string operations (`substr`/`strtr`/`str_replace`/`preg_match_all`) instead
  of one `Matrix::get()` call per module. v10 / v27 render time (µs):
  FullBlocks 47→13 / 232→74, HalfBlocks 85→11 / 403→56, Simple 47→13 /
  235→72, HtmlDiv 332→45 / 1363→199, HtmlTable 338→43 / 1409→314,
  Svg 251→80 / 1166→376, Png 3161→123 / 14181→633. ASCII and HTML output is
  byte-identical. Full before/after report incl. end-to-end numbers in
  `OPTIMIZATION_RESULTS_2026-08.md`
- `SvgRenderer` (Square style) merges horizontal runs of dark modules into a
  single `<path>` instead of one `<rect>` per module — same pixels when
  rasterised, ~4.5× smaller files (v10: 103 → 22 KB). Finder patterns keep
  their per-module rounded `<rect>`s; Rounded/Dot styles emit the same
  elements as before (finder rects now come first)
- `PngRenderer` stores the `moduleSize − 1` repeated scanlines of each module
  row with the PNG *Up* filter (all zeros) and defaults to zlib level 1:
  7× faster compression for a ~1 KB larger file (v10: 1.4 → 2.4 KB); pass
  `compressionLevel: 6` for the previous size. Pixels are unchanged
- The `scanmeqr` extension returns a string-backed `Matrix`
  (`Matrix::fromModuleString`) like `FfiEncoder`: encode v10 9 → 7 µs, and
  renderers skip the `bool[]` → string conversion
- Pure-PHP `FastEncoder` is 20–50× faster (PHP 8.5 + JIT, Apple M-series:
  v1 233 → 15 µs, v10 1465 → 60 µs, v20 ~5 ms → 200 µs; ~4× slower without
  the JIT). Mask selection evaluates penalty rules bitwise on whole rows and
  columns (the same formulation as the C++ kernel) instead of visiting every
  module of every mask; Reed–Solomon keeps each block's remainder in four
  packed 64-bit words; placement walks the stream per byte; the matrix is
  expanded through a string LUT + `unpack()`. Output is byte-for-byte
  unchanged (cross-checked against the C++ library for v1–v27)
- `Encoder` delegates Byte-mode symbols up to v27 to the `FastEncoder` bitset
  path (`FastEncoder::encodeVersion()`, honours a requested version) and only
  runs its scalar pipeline for v28–v40, so the portable encoder is as fast as
  `FastEncoder` for every size it covers
- `bench/benchmark_*.php`: the case labelled "v10 (57x57) M" was a v12 symbol
  (260 bytes exceed v10-M capacity); relabelled
- C++ encoder (`clib/`) is 12–16× faster: v1 21 → 1.5 µs, v10 68 → 6 µs,
  v40 1276 → 80 µs (Apple M-series). Mask selection now evaluates all 8 masks
  lane-parallel with bitwise penalty rules (templated on row width), the
  kernel is compiled for SSE2 / AVX2 / AVX-512 on x86-64 with runtime
  dispatch (NEON on arm64), Reed–Solomon runs on 4×`uint64` with per-ec_count
  cached tables, data placement is branch-free and the byte expansion is
  table-driven. Output is byte-for-byte unchanged
- PHP boundary of the native encoders: the extension fills the `Matrix` array
  with `ZEND_HASH_FILL_PACKED` and calls the two-argument constructor;
  `FfiEncoder` uses `unpack('C*')` instead of `array_chunk` + nested
  `array_map`. End to end (PHP 8.5, arm64): ext v10 33 → 16 µs, FFI v10
  167 → 35 µs
- `FfiEncoder` no longer builds a size² PHP array at all: the C library's
  0/1 bytes go through one `strtr()` into `Matrix::fromModuleString()`. FFI
  encode time drops 3× (v1 5 → 3 µs, v10 24 → 8 µs, v27 113 → 39 µs), on par
  with the extension. Rendering a string-backed matrix is ~5–15 % slower than
  a `bool[]` one, so the extension deliberately keeps filling `bool[]` in C
  (encode + render is cheaper that way; see BENCHMARK.md)
- `QRMatrix` no longer maintains a column-major copy; `clib/tests/CMakeLists.txt`
  only lists the tests that exist (the `BUILD_TESTS=ON` build was broken)
- `bench/benchmark_*.php` resolve the FFI library via
  `FfiEncoder::localBuildPath()` (`.dylib` on macOS) instead of a hardcoded `.so`
- Minimum PHP raised from 8.1 to 8.2 (`composer.json`, CI matrix). The
  precompiled extension binaries are still built for 8.1 in `release-build.yml`
- CI test matrix is now PHP 8.2, 8.3, 8.4 (8.1 dropped)

### Fixed

- `SvgRenderer` swaps the drawn modules when `invert` is enabled. This fix was incomplete: the
  colours were swapped too, so the image did not change. Version 0.5.3 completes it (#32).
- `FullBlocksRenderer`, `HalfBlocksRenderer` and `SimpleRenderer` draw the bottom margin
  (quiet zone), which was missing (#35).
- `bin/gh-branch` is executable directly again — it was missing its PHP
  shebang, so running it as documented failed (#190, #191)
- `FastEncoder` produced a sub-optimal (still valid, but different from the
  reference) mask for v20–v27: penalty rules 2 and 4 only popcounted the low
  32 bits of the `hi` word, so modules in the first columns were not counted
  once the symbol exceeded 96 modules. The reference fixtures only cover
  v2–v11, which is why it went unnoticed; the new bitwise implementation
  matches `Encoder` and the C++ library for all of v1–v27
- `Builder::build()` now runs each build command (cmake, make) exactly once
  instead of twice (it previously ran `shell_exec()` for output and `exec()`
  again for the exit code). Stderr is no longer merged into captured output
  (`2>&1` removed), so local paths and environment details are not leaked via
  exception messages; build failures now throw a sanitised `BuildException`
  with the exit code only (#57)
- `QRCode::createDefaultEncoder()` now checks `extension_loaded('scanmeqr')`
  (the correct module name per `php-ext/scanme_qr.c`) instead of the misspelled
  `scanme_qr`, so the native C extension is actually selected when loaded (#39)
- `NativeEncoder` no-extension fallback no longer throws `ArgumentCountError`
  (`new FfiEncoder()` required a library path); it now resolves the FFI library
  via the shared `FfiEncoder::resolveLibraryPath()` and throws a clear
  `RuntimeException` when no library is available (#39)
- Centralized FFI library path resolution into `FfiEncoder::resolveLibraryPath()`
  as the single source of truth used by both `QRCode` and `NativeEncoder`, with
  a consistency test pinning all `extension_loaded('scanmeqr')` call sites (#39)
- `FfiEncoder::resolveLibraryPath()` and the FFI test entry points no longer
  hardcode the Linux `.so` suffix for the local CMake build, so the FFI fallback
  resolves on macOS (`.dylib`) instead of silently falling through to the
  pure-PHP encoder; the previously-skipped `QrReferenceTest` and `FfiEncoderTest`
  cases now run on macOS (#43)
- Applied `php-cs-fixer` and `rector` to the whole codebase: PSR-12
  formatting, `readonly` properties, removed unused promoted property in
  `FfiEncoder`
- Composer plugin (`src/Composer/Plugin.php`) now routes native binary
  downloads through `BinaryDownloader` with a `ChecksumManager`, reuses
  `PlatformDetector` instead of duplicating it, and refuses any download
  without a configured SHA-256 checksum — checksum verification is now
  mandatory (fail-closed) instead of fail-open (#48)
- Composer plugin no longer trusts binaries already present on disk without
  re-verification: when a SHA-256 checksum is pinned in the root
  `composer.json`, an existing extension/FFI binary whose hash does not match
  is removed and re-downloaded through the verified (fail-closed) path
  instead of being accepted as-is (#185)

### Removed

- Prebuilt **Windows** binaries. The Windows FFI job is gone from the release
  workflow, so `scanme_qr-windows-x86_64.dll` is no longer published (no
  Windows extension binary was ever built). Windows keeps working through the
  pure-PHP encoder, and a local MSVC build of `clib/` still produces a usable
  DLL; `PlatformDetector` deliberately still resolves a Windows binary name so
  the probe-then-fall-back path stays intact instead of throwing
- PHP 8.1 from the supported PHP range for the library code

## [0.4.11] - 2026-03-18

### Fixed

- `PngRenderer` now correctly respects `invert` option (#32)

## [0.4.10] - 2026-03-17

### Added

- CI builds PHP extension binaries for PHP 8.1, 8.2, 8.3, 8.4 on Linux (glibc/musl) and macOS (x86_64/arm64)
- Composer plugin now detects PHP version and downloads matching binary
- Binary naming convention includes PHP version (e.g., `php-ext-linux-glibc-x86_64-php84.so`)
- PHP version compatibility matrix in README

### Changed

- Updated release workflow to build 32 php-ext binaries (4 PHP versions × 4 platforms)

## [0.4.9] - 2026-03-17

### Added

- CI workflow to build and release PHP extension binaries alongside FFI library on version tag push (#26)
- `Composer\Plugin` updated to support automatic download and installation of both PHP extension and FFI library binaries
- PHP extension binaries for Linux (glibc/musl) and macOS (x86_64/arm64) in GitHub releases

### Changed

- Composer plugin now tries to install PHP extension first (13-21× faster), falls back to FFI library (10-12× faster)
- Updated README with comprehensive PHP extension installation instructions

### Fixed

- Test assertion in `InstallScriptTest::testGetPackageVersionFromComposer` to match normalized version format

## [0.4.8] - 2026-03-17

### Added

- PHP extension (`php-ext/`) with `NativeEncoderExt` class for maximum performance
- `bench/benchmark_all.php` - benchmark script comparing all 4 encoders
- `encodeMatrix()` method to NativeEncoderExt for direct Matrix return type

### Changed

- Renamed PHP extension from `scanme_qr` to `scanmeqr` for consistency
- Improved NativeEncoder.php fallback and namespace handling
- Cleaned up C++ encoder code (removed unused functions and comments)

### Performance

- NativeEncoderExt: 0.053-0.880ms (13-21× faster than pure PHP)
- FfiEncoder: 0.102-1.319ms (7-11× faster than pure PHP)
- FastEncoder: 0.629-5.724ms (1.6-2× faster than pure PHP)

## [0.4.7] - 2026-03-17

### Added

- Composer plugin for fully automatic FFI binary installation (zero configuration)
- Plugin auto-detects platform and downloads appropriate binary on `composer install`
- Automatic fallback to pure PHP encoder when FFI is unavailable or binary download fails

### Changed

- Replaced manual post-install-cmd scripts with Composer PluginInterface
- Binary installation now requires no user configuration - works out of the box

## [0.4.6] - 2026-03-17

### Changed

- FFI binaries stored in `vendor/crazy-goat/scanmephp/ffi-binaries/` for proper isolation
- `QRCode::createDefaultEncoder()` auto-selects FFI encoder from vendor directory
- Version detection prefers git tag over composer/installed.json for GitHub releases

### Fixed

- The download URL has the `v` prefix of the release tag when the version has none

## [0.4.5] - 2026-03-17

### Added

- Composer post-install/post-update hooks to auto-download prebuilt FFI binaries (#23)
- `BinaryDownloader` — downloads FFI binaries from GitHub releases with checksum verification
- `ChecksumManager` — optional SHA256 checksum validation, pinned in the composer.json `extra` section
- `PlatformDetector` — automatic OS and architecture detection (Linux glibc/musl, macOS x86_64/arm64, Windows)
- `InstallScript` — Composer script handler with fallback support for manual download instructions
- `Builder` — builds the library from source when the download fails
- `DownloadException` for download-related error handling

## [0.4.4] - 2026-03-17

### Fixed

- The CMake build of `clib/` defines `SCANME_QR_EXPORTS` itself, so the Windows DLL exports are
  declared for every build, not only through a release workflow option

## [0.4.3] - 2026-03-17

No GitHub release was published for this tag.

### Changed

- The Windows release job passes `SCANME_QR_EXPORTS` to CMake

## [0.4.2] - 2026-03-17

No GitHub release was published for this tag.

### Fixed

- `clib/` uses an MSVC implementation of count-trailing-zeros, so it can compile with MSVC

## [0.4.1] - 2026-03-17

No GitHub release was published for this tag.

### Fixed

- `clib/` passes MSVC-compatible compiler flags on Windows

## [0.4.0] - 2026-03-17

No GitHub release was published for this tag.

### Added

- `SvgRenderer` now accepts optional `$moduleSize` constructor parameter (default: 10)
- `InvalidConfigurationException` for configuration validation errors
- Native C++ QR encoder library (`clib/`, C++20) that stores each matrix row as a bitset of 64-bit words
- `EncoderInterface` extracted from `Encoder` for dependency injection
- `FfiEncoder` — PHP FFI bridge to the native C++ library, producing byte-for-byte identical output to `Encoder`
- `FastEncoder` — 64-bit PHP encoder with int-pair packed matrix, ~2× faster than portable Encoder; it requires 64-bit PHP and throws `RuntimeException` otherwise
- `QRCode::createDefaultEncoder()` — auto-selects `FfiEncoder` when available, falls back to `FastEncoder`, then `Encoder`
- `QRCode` constructor now accepts optional `EncoderInterface $encoder` parameter
- `ReedSolomon::encodeWithInterleaving()` — multi-block RS interleaving for correct ECC across all QR versions
- Reference test suite — 1772 test cases × 3 encoders (Encoder, FastEncoder, FfiEncoder) verified against nayuki's QR Code generator
- CI workflow to automatically build and release FFI library binaries for Linux (glibc/musl) and macOS (x86_64/ARM64) on version tag push (#22)
- Windows x86_64 job in the release workflow for the FFI library
- `paratest` as a development dependency for parallel test runs

### Changed

- The root namespace is `CrazyGoat\ScanMePHP` (was `ScanMePHP`) (#19)
- `Encoder` encodes all data in Byte mode: it no longer selects Numeric, Alphanumeric or Kanji
  mode, and it ignores `$forcedMode`
- **Performance optimizations across all renderers (10-40% faster):**
  - `SvgRenderer`: Direct string concatenation instead of array+implode
  - `HtmlDivRenderer` & `HtmlTableRenderer`: Eliminated sprintf() in tight loops
  - `FullBlocksRenderer`, `HalfBlocksRenderer`, `SimpleRenderer`: Direct output instead of array buffering
  - `PngRenderer` + `PngEncoder`: Streaming scanline generation (major memory reduction)
- **Encoder performance improved 7–8× (5–58 ms → 0.7–7.7 ms)**
- Removed `docs/` directory from repository tracking and added to `.gitignore`

### Fixed

- Multi-block Reed-Solomon interleaving — `Encoder` was treating data as a single block instead of splitting into per-block slices per EC_BLOCKS table
- Penalty Rule 3 (finder pattern detection) — replaced naive pattern matching with nayuki's run-history algorithm
- Penalty Rule 4 (dark/light balance) — replaced floating-point formula with nayuki's integer formula
- Reserved module masking — MaskSelector now only masks data modules, not finder patterns, timing, etc.

## [0.3.0] - 2026-03-16

### Added

- `PngRenderer` - native 1-bit monochrome PNG renderer (pure PHP, no GD, no Imagick, no external libraries)
- `PngEncoder` - minimal PNG binary encoder (Signature + IHDR + IDAT + IEND) using `gzcompress()` and `crc32()`
- `ext-gd` added to `require-dev` for PNG validation in tests

### Fixed

- Removed `version` field from `composer.json` to pass `composer validate --strict` in CI

## [0.2.0] - 2026-03-16

### Added

- GitHub Actions CI workflow with permission checks
- Support for PHP 8.1, 8.2, 8.3, 8.4 in CI pipeline
- Automatic CI runs for repo owner and developers with write access

### Fixed

- PHP 8.1 compatibility - replaced `readonly class` with `readonly` properties

## [0.1.0] - 2026-03-16

### Added

- Pure PHP QR code encoding supporting versions 1-40 with all ECC levels (Low, Medium, Quartile, High)
- 7 built-in renderers:
  - `FullBlocksRenderer` - ASCII output using full block characters (`█`)
  - `HalfBlocksRenderer` - Compact ASCII using half-block characters (`▀▄█`)
  - `SimpleRenderer` - ASCII using dots (`●`) for terminals without Unicode block support
  - `SvgRenderer` - SVG XML output with customizable module styles
  - `HtmlDivRenderer` - HTML `<div>` flexbox grid with inline styles
  - `HtmlTableRenderer` - HTML `<table>` with `<td>` elements
- Module styles for SVG renderer: Square, Rounded, and Dot
- Label support - optional text displayed below QR code
- Custom colors support for SVG and HTML renderers (foreground and background)
- Invert/dark mode support - swap foreground and background colors
- Auto version detection - automatically selects optimal QR version based on data length
- Multiple output methods:
  - `render()` - returns string output
  - `saveToFile()` - writes to file
  - `getDataUri()` - returns data URI with base64 encoding
  - `toBase64()` - returns raw base64 string
  - `toHttpResponse()` - sends Content-Type header and outputs content
  - `getMatrix()` - returns raw Matrix object for custom processing
  - `validate()` - checks if data fits in selected QR version
  - `__toString()` - string casting support
- `RendererInterface` for creating custom renderers
- Comprehensive test suite with PHPUnit
- Full documentation and usage examples

[Unreleased]: https://github.com/crazy-goat/ScanMePHP/compare/v0.7.0...HEAD
[0.7.0]: https://github.com/crazy-goat/ScanMePHP/compare/v0.6.0...v0.7.0
[0.6.0]: https://github.com/crazy-goat/ScanMePHP/compare/v0.5.3...v0.6.0
[0.5.3]: https://github.com/crazy-goat/ScanMePHP/compare/v0.5.2...v0.5.3
[0.5.2]: https://github.com/crazy-goat/ScanMePHP/compare/v0.5.1...v0.5.2
[0.5.1]: https://github.com/crazy-goat/ScanMePHP/compare/v0.5.0...v0.5.1
[0.5.0]: https://github.com/crazy-goat/ScanMePHP/compare/v0.4.11...v0.5.0
[0.4.11]: https://github.com/crazy-goat/ScanMePHP/compare/v0.4.10...v0.4.11
[0.4.10]: https://github.com/crazy-goat/ScanMePHP/compare/v0.4.9...v0.4.10
[0.4.9]: https://github.com/crazy-goat/ScanMePHP/compare/v0.4.8...v0.4.9
[0.4.8]: https://github.com/crazy-goat/ScanMePHP/compare/v0.4.7...v0.4.8
[0.4.7]: https://github.com/crazy-goat/ScanMePHP/compare/v0.4.6...v0.4.7
[0.4.6]: https://github.com/crazy-goat/ScanMePHP/compare/v0.4.5...v0.4.6
[0.4.5]: https://github.com/crazy-goat/ScanMePHP/compare/v0.4.4...v0.4.5
[0.4.4]: https://github.com/crazy-goat/ScanMePHP/compare/v0.4.3...v0.4.4
[0.4.3]: https://github.com/crazy-goat/ScanMePHP/compare/v0.4.2...v0.4.3
[0.4.2]: https://github.com/crazy-goat/ScanMePHP/compare/v0.4.1...v0.4.2
[0.4.1]: https://github.com/crazy-goat/ScanMePHP/compare/v0.4.0...v0.4.1
[0.4.0]: https://github.com/crazy-goat/ScanMePHP/compare/v0.3.0...v0.4.0
[0.3.0]: https://github.com/crazy-goat/ScanMePHP/compare/v0.2.0...v0.3.0
[0.2.0]: https://github.com/crazy-goat/ScanMePHP/compare/v0.1.0...v0.2.0
[0.1.0]: https://github.com/crazy-goat/ScanMePHP/releases/tag/v0.1.0
