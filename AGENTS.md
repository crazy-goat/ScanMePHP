# ScanMePHP - Agent Guidelines

Pure PHP QR code generator with zero dependencies. PHP 8.4+.

## Build & Test Commands

```bash
# Install dependencies
composer install

# Run all tests
composer test            # OR: vendor/bin/phpunit

# Run a single test method / file
vendor/bin/phpunit --filter testBasicAsciiQrCode
vendor/bin/phpunit tests/QRCodeTest.php

# Decoder round-trip tests (Python 3.11+, installs into .decoders/). Skipped without it,
# unless SCANME_REQUIRE_DECODER=1 (CI)
composer decoders:install

# The FFI tests are skipped without the native library (see below), unless SCANME_REQUIRE_FFI=1 (CI)

# Write tests/fixtures/golden/ again after an intended change of renderer output, then review the diff
UPDATE_GOLDEN=1 vendor/bin/phpunit tests/GoldenTest.php

# Regenerate the QR reference fixtures (tests/fixtures/qr_*.csv) with Nayuki's qrcodegen
composer reference:qr

# Validate composer files
composer validate --strict

# Lint: PHP-CS-Fixer, Rector, PHPStan, clang-format, clang-tidy, shellcheck, hadolint
bin/lint.sh              # check only, runs every step, non-zero on any failure
bin/lint.sh --fix        # apply fixes first, then check
composer lint            # same as bin/lint.sh (composer lint-fix = --fix)
```

`bin/lint.sh` needs `clang-format` 23.1.2, `clang-tidy` 23.1.8, `cmake`, `php-config`, `shellcheck`
and `hadolint` on the `PATH`; a missing tool is a failure. clang-tidy configures `clib/build-tidy/`
for its compile flags; its checks are in `.clang-tidy`. CI installs pinned versions (see `.github/workflows/ci.yml`).

### C++ library and PHP extension

The PHP tests fall back to the pure-PHP encoder when no native build exists. Build these only
when you change `clib/` or `php-ext/`; CI builds and tests both:

```bash
# C++ FFI library (clib/) and its tests, also used by the FFI tests in tests/
cmake -S clib -B clib/build -DCMAKE_BUILD_TYPE=Release -DBUILD_TESTS=ON -DBUILD_BENCH=ON
cmake --build clib/build -j && (cd clib/build && ctest --output-on-failure)

# PHP extension (php-ext/), built with phpize
(cd php-ext && phpize && ./configure && make -j && make test TESTS=tests NO_INTERACTION=1)
# SCANME_REQUIRE_EXTENSION=1 (CI): the NativeEncoder tests fail, not skip, without the extension
php -d extension=php-ext/modules/scanmeqr.so vendor/bin/phpunit

# Assemble and build the qrcode-ext (PIE) mirror in build/ext-mirror
bash bin/build-ext-mirror.sh

# Build, test and zip one prebuilt PIE binary in Docker, as release-build.yml does. It builds in the
# mounted checkout, so mount a copy if you want to keep php-ext/ clean.
docker run --rm -v "$PWD:/src" ubuntu:22.04 /src/bin/build-ext-binary.sh 8.4 /src/build/pie
```

If `scanmeqr` is loaded when you run `bin/lint.sh`, build it from the current `php-ext/`. An old
build can make Rector and PHPStan fail. To lint with a new build, set `extension=<path>` in an ini
file and point `PHP_INI_SCAN_DIR` or `PHPRC` at it. A `-d` flag does not reach their workers.

C and C++ sources are formatted with `.clang-format` (whitespace only; `bin/lint.sh --fix`
applies it). `php-ext/` and `clib/` are the only places these sources are edited:
`crazy-goat/qrcode-ext` is generated from them by `bin/build-ext-mirror.sh`.

## Code Style Guidelines

### PHP Version & Strict Types
- **PHP 8.4+ required** - use modern features
- Always start files with: `<?php\ndeclare(strict_types=1);`
- Use constructor property promotion
- Use readonly properties where appropriate
- Use enums for fixed value sets

### Naming Conventions
- **Classes/Interfaces/Enums**: PascalCase (e.g., `QRCode`, `RendererInterface`)
- **Methods/Properties**: camelCase (e.g., `render()`, `errorCorrectionLevel`)
- **Enum Cases**: PascalCase (e.g., `ErrorCorrectionLevel::Medium`)
- **Constants**: UPPER_SNAKE_CASE. Prefer enums for closed sets of values; class constants are fine for
  lookup tables, limits and configuration
- **Namespaces**: `CrazyGoat\ScanMePHP\` for src, `CrazyGoat\ScanMePHP\Tests\` for tests

### Imports & Organization
- Group use statements together (no blank lines between)
- Order: core PHP, then project namespaces
- No unused imports
- Example:
  ```php
  use CrazyGoat\ScanMePHP\Encoding\Mode;
  use CrazyGoat\ScanMePHP\Exception\FileWriteException;
  use CrazyGoat\ScanMePHP\Exception\InvalidDataException;
  ```

### Type Declarations
- Always declare return types
- Use nullable types: `?string`, `?QRCodeConfig`
- Use `void` for methods that don't return
- Use `never` for methods that always exit (e.g., `toHttpResponse(): never`)
- Use union types where appropriate (PHP 8.0+)

### Error Handling
- Create custom exceptions in `src/Exception/`
- Use static factory methods on exceptions:
  ```php
  throw InvalidDataException::emptyData();
  throw FileWriteException::directoryNotWritable($directory);
  ```
- Use `sprintf()` for formatted messages in exceptions
- Catch with `\Exception` when type doesn't matter

### Class Structure
- Properties first (private, typed)
- Constructor with property promotion preferred
- Public methods follow
- Private helper methods last
- Public API: add docblocks only for what the signature does not say, and `@throws` on entry points
- Internal code: no docblocks unless complex logic requires explanation

### Testing
- `phpunit.xml` is strict: a deprecation, warning, notice, risky test or test output fails the run.
  Skipped tests do not. Use PHPUnit attributes, not doc-comment metadata
- Tests extend `PHPUnit\Framework\TestCase`
- Test methods: `testDescriptiveName(): void`
- Use try/finally for temp file cleanup
- Use `assertStringContainsString`, `assertIsString`, etc.
- Test file naming: `ClassNameTest.php`

### Zero Dependencies Principle
- **NO runtime libraries**: `require` holds only `php` and `composer-plugin-api` (for the installer
  plugin). Dev tools are in `require-dev`: PHPUnit, paratest, PHPStan, PHP-CS-Fixer, Rector, Composer
- **NO PHP extensions required** (except ext-gd: for dev/testing, and optional at runtime for `GdRenderer`; ext-imagick: optional at runtime for `ImagickRenderer`)
- Implement everything in pure PHP
- The PNG, SVG, HTML and ASCII renderers are pure PHP implementations; only `GdRenderer` uses ext-gd and only `ImagickRenderer` uses ext-imagick
- The `ImagickRenderer` tests are skipped without ext-imagick; its PDF tests also need Ghostscript (`gs`)

### Architecture Patterns
- Renderers implement `RendererInterface`
- Config uses immutable readonly properties via `QRCodeConfig`
- Matrix encoding in `Encoding/` namespace
- Enums for: `ErrorCorrectionLevel`, `ModuleStyle`, `Mode`, `GdFormat`, `ImagickFormat`
- Renderers in `Renderer/` subdirectory

## Project Structure

```
src/
  Renderer/          # Output format implementations
  Encoding/           # QR encoding logic
  Exception/          # Custom exceptions
  *.php               # Main classes, interfaces, enums
tests/
  *Test.php           # PHPUnit tests
phpstan/stubs/        # PHPStan declarations for the extension class and the FFI members
clib/                 # C++ core, FFI library and C++ tests
php-ext/              # PHP extension (also the source of crazy-goat/qrcode-ext)
bin/                  # lint, worktree and release helper scripts
docs/                 # workflow and release process
examples/             # Usage examples
```

## CI/CD

GitHub Actions (`.github/workflows/ci.yml`) runs on pull requests and pushes to `main`:
`changes` (skips the heavy jobs for documentation-only changes; `README.md` is not one, because
a test runs its PHP examples), `docs`, `lint`
(`bin/lint.sh`), `test` on PHP 8.4 and 8.5 (C++ tests, extension build, PHPUnit) and
`windows-path` (only the build-tool detection on Windows). The PHP 8.4 `test` job also fails when the
line coverage of `src/` is below the minimum in `ci.yml` (`bin/check-coverage.php`).
The required check is `ci-ok`. `macos.yml` builds the library and runs PHPUnit on macOS on
pushes to `main`, weekly and on demand; it fails when an FFI test is skipped and is not a part of
`ci-ok`.

`release-build.yml` builds the binaries when it is run by hand. The
same run attests their build provenance. The
release branch commits their SHA-256 values to `checksums.json` (`bin/pin-checksums.sh`). A pushed
`v*` tag builds nothing: it verifies those files (`bin/verify-release.sh`) and creates the GitHub
Release.

## Workflow

The development process (issue, worktree, code, review, PR, CI, merge, findings, cleanup) is
in [docs/workflow.md](docs/workflow.md); releases are in
[docs/release-workflow.md](docs/release-workflow.md). Short version:

- `bin/pick-issue.sh` picks an issue, `bin/worktree.sh <issue>` creates the worktree
  (`bin/worktree-setup.sh` runs `composer install`), `bin/worktree-done.sh <issue>` cleans up.
- **Never push directly to `main`.** One issue, one worktree, one branch, one pull request,
  squash merge once `ci-ok` is green.
- Commits and PR titles are Conventional Commits, for example `fix: handle empty data (#42)`.
- Everything is written in English: code, comments, commits, docs, issues.

### CHANGELOG Rules
- Format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/)
- Sections: `Added`, `Changed`, `Deprecated`, `Removed`, `Fixed`, `Security`
- Every PR that changes user-visible behaviour must have a CHANGELOG entry under `## [Unreleased]`
- On release the entries move to the new version section; see
  [docs/release-workflow.md](docs/release-workflow.md)
- `version` field must NOT be present in `composer.json` (Packagist uses git tags)
