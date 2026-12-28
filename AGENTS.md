# ScanMePHP - Agent Guidelines

Pure PHP barcode library with zero dependencies, plus optional native C++
acceleration for QR. PHP 8.4+.

## Build & Test Commands

```bash
# Install dependencies
composer install

# Run all tests
composer test            # OR: vendor/bin/phpunit

# Run a single test method
vendor/bin/phpunit --filter testTheFamilyIsRegisteredAndDescribesItself

# Run tests from a specific file
vendor/bin/phpunit tests/ScanmeTest.php

# Decoder round-trip tests (Python 3.11+, installs into .decoders/). Skipped without it,
# unless SCANME_REQUIRE_DECODER=1 (CI)
composer decoders:install

# Regenerate tests/fixtures/qr_reference.csv with Nayuki's qrcodegen
composer reference:qr

# Round-trip every symbology through an independent decoder (zxing-cpp)
composer test:roundtrip

# Validate composer files
composer validate --strict

# Lint: PHP-CS-Fixer, Rector, PHPStan, clang-format, shellcheck, hadolint
bin/lint.sh              # check only, runs every step, non-zero on any failure
bin/lint.sh --fix        # apply fixes first, then check
composer lint            # same as bin/lint.sh (composer lint-fix = --fix)
```

`bin/lint.sh` needs `clang-format` 23.1.2, `shellcheck` and `hadolint` on the `PATH`; a missing
tool is a failure. CI installs pinned versions (see `.github/workflows/ci.yml`).

### C++ library and PHP extension

The PHP tests fall back to the pure-PHP encoder when no native build exists. Build these only
when you change `clib/` or `php-ext/`; CI builds and tests both:

```bash
# C++ FFI library (clib/) and its tests, also used by the FFI tests in tests/
cmake -S clib -B clib/build -DCMAKE_BUILD_TYPE=Release -DBUILD_TESTS=ON -DBUILD_BENCH=ON
cmake --build clib/build -j && (cd clib/build && ctest --output-on-failure)

# PHP extension (php-ext/), built with phpize
(cd php-ext && phpize && ./configure && make -j && make test TESTS=tests NO_INTERACTION=1)
# SCANME_REQUIRE_EXTENSION=1 (CI) fails instead of skipping when the extension did not load
SCANME_REQUIRE_EXTENSION=1 php -d extension=php-ext/modules/scanmeqr.so vendor/bin/phpunit

# Assemble and build the qrcode-ext (PIE) mirror in build/ext-mirror
bash bin/build-ext-mirror.sh
```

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
- **Classes/Interfaces/Enums**: PascalCase (e.g., `Scanme`, `RendererInterface`)
- **Methods/Properties**: camelCase (e.g., `render()`, `errorCorrectionLevel`)
- **Enum Cases**: PascalCase (e.g., `ErrorCorrectionLevel::Medium`)
- **Constants**: No constants used - prefer enums
- **Namespaces**: `CrazyGoat\ScanMePHP\` for src, `CrazyGoat\ScanMePHP\Tests\` for tests

### Imports & Organization
- Group use statements together (no blank lines between)
- Order: core PHP, then project namespaces
- No unused imports
- Example:
  ```php
  use CrazyGoat\ScanMePHP\Encoding\Mode;
  use CrazyGoat\ScanMePHP\Exception\FileWriteException;
  use CrazyGoat\ScanMePHP\Exception\UnsupportedDataException;
  ```

### Type Declarations
- Always declare return types
- Use nullable types: `?string`, `?RenderOptionsInterface`
- Use `void` for methods that don't return
- Use union types where appropriate (PHP 8.0+)

### Error Handling
- Create custom exceptions in `src/Exception/`
- Use static factory methods on exceptions:
  ```php
  throw UnsupportedDataException::forSymbology($title, $description);
  throw FileWriteException::directoryNotWritable($directory);
  ```
- Use `sprintf()` for formatted messages in exceptions
- Catch with `\Exception` when type doesn't matter

### Class Structure
- Properties first (private, typed)
- Constructor with property promotion preferred
- Public methods follow
- Private helper methods last
- No docblocks unless complex logic requires explanation

### Testing
- Tests extend `PHPUnit\Framework\TestCase`
- Test methods: `testDescriptiveName(): void`
- Use try/finally for temp file cleanup
- Use `assertStringContainsString`, `assertIsString`, etc.
- Test file naming: `ClassNameTest.php`

### Zero Dependencies Principle
- **NO external runtime dependencies** (except PHPUnit for dev)
- **NO PHP extensions required** (except ext-gd for dev/testing)
- Implement everything in pure PHP
- All renderers (PNG, SVG, HTML, ASCII) are pure PHP implementations

### Architecture Patterns
- `Scanme` is the only entry point callers use; it resolves names, routes option
  bags by the interface they implement, and refuses pairs it cannot draw
  faithfully
- `Registry` holds generators and renderers by name; `Defaults::registry()` is
  what ships. Nothing in it is privileged — a registration under an existing
  name replaces it
- Generators implement `GeneratorInterface` and publish `GeneratorCapabilities`;
  renderers implement `RendererInterface` and publish `RendererCapabilities`.
  `Compatibility::check()` matches the two and reports mismatches by name rather
  than emitting a symbol that does not scan
- A generator composes a `BackendSelector` over one or more `BackendInterface`
  encoders (QR has four: native, ffi, bitset, portable) — no base class
- `Symbol` is the currency between the two halves: a rectangular two-level
  bitmap plus quiet zone, optional per-row heights, optional human-readable
  text and symbology metadata
- Option bags are readonly; render options extend `AbstractRenderOptions`,
  generator options are per-symbology (`QrOptions`, `DataMatrixOptions`)
- Enums for `Symbology`, `Format`, `ErrorCorrectionLevel`, `ModuleStyle`,
  `ModuleShape`, `Dimension`, `Mode` — but every API takes `string|Enum`, because
  the registry is open and a caller's own generator must be a first-class citizen

## Project Structure

```
src/
  Generator/          # One directory per symbology, each with Backend/
    Ean/              # Tables shared by the whole EAN/UPC family
  Renderer/           # Output format implementations
    Options/          # Render option bags
  Encoding/           # QR encoding logic
  Options/            # The two option interfaces
  Exception/          # Custom exceptions
  *.php               # Scanme, Registry, Defaults, Symbol, enums
tests/
  fixtures/           # Reference module strings from independent encoders
  Support/            # Decoder bridge and the ScansBack trait
  *Test.php           # PHPUnit tests
examples/             # Runnable examples, executed by tests/ExamplesTest.php
bench/                # Encoder and renderer benchmarks
clib/                 # C++ QR core (FFI library and C++ tests)
php-ext/              # PHP extension (also the source of crazy-goat/qrcode-ext)
tools/                # decode.py and the reference-fixture generators
bin/                  # lint, worktree and release helper scripts
docs/                 # workflow and release process
```

Which symbologies are in scope, and which are deliberately deferred, is in
`ROADMAP.md`. Adding one that is not listed there is a scope decision, not a
chore — raise it rather than assuming.

### Verification Discipline

An encoder checked only against tables transcribed from the standard it
implements cannot catch a table that is wrong in the same direction as its
test — and a barcode that is wrong but scannable fails at the till, not in the
suite. So every symbology gets two independent checks:

- **A reference fixture** generated by an encoder we did not write (zxing-cpp),
  compared module for module — `tests/fixtures/*_reference.csv`, regenerated by
  `composer reference:ean-upc` and friends
- **A decoder round trip** — render a real PNG, hand it to zxing-cpp, require
  the payload and the symbology back (`tests/DecoderRoundTripTest.php`)

When adding a symbology, both are part of the work, not a follow-up.

If the decoder cannot read the symbology standalone — as with the EAN-2 and
EAN-5 add-ons, which zxing-cpp will only pick up beside a main symbol — the
round trip is not skipped. It is replaced by one that gates the same bars
through the decoder some other way, the substitution is declared in
`DecoderRoundTripTest::NO_STANDALONE_READER`, and a test asserts the reason
still holds so the exemption cannot quietly outlive it.

Where the independent encoder or the decoder cannot cover something, the gap is
declared with a test rather than left silent. There are three shapes of it so
far, and all three are the same rule: an exemption that cannot expire quietly
becomes a habit.

- **The decoder will not read the symbology standalone** — the EAN add-ons.
  Substitute a gate that puts the same bars through it another way, declare it
  in `DecoderRoundTripTest::NO_STANDALONE_READER`, and assert the reason still
  holds.
- **The decoder has a floor** — a two-digit ITF, a one-character Codabar. Its
  own writer produces the same unreadable symbol, so the case is left out of
  the provider with a test that fails if the floor ever moves.
- **Nothing can verify the table at all** — Codabar's check character, whose
  variants in circulation disagree and which zxing-cpp neither writes nor
  validates. Then it is not shipped, and a test asserts the option does not
  exist.

The second reference encoder, and what it is not. zxing-cpp neither writes nor
reads the four-state postal codes, so those are drawn against zint through
`pyzint` — `tools/four_state.py`, whose `--self-check` re-measures how zint
draws a bar, since a four-state symbol's states are recovered from the SVG
geometry rather than reported. Two limits belong next to every fixture it
produces: **zxing-cpp's writer is zint**, so this is the same engine through
another door rather than a second opinion; and no free decoder reads these at
all, which makes the round trip a substitution rather than a skip. Which
stand-in each one gets — the USPS validation file for Intelligent Mail, the
worked examples in the other three standards — is in `ROADMAP.md`, and it is
part of the symbology's own unit of work, not of this tooling.

A **reference** fixture and an **agreement** fixture are different things and
must not be confused. A reference fixture comes from an encoder we did not
write and is what says our output is right. An agreement fixture holds our own
output, frozen, and says only that two things still match — which is worth
having exactly once: the C++ core is tested from C++ and cannot call the PHP
encoder, so `tests/fixtures/qr_agreement.csv` stands in for it. The PHP
backends need no such file and compare in memory. A frozen copy is only useful
while it is still a copy, so a test asserts it still is
(`QrAgreementFixtureTest`); otherwise it rots into last month's symbols and
goes on reporting a pass, which is worse than a red build. QR spent a long time
with an agreement fixture named like a reference one and nothing verifying it
from outside — that is the mistake this paragraph exists to prevent repeating.

Where two symbologies are the same bars, the round trip names the format it is
asking for rather than accepting the decoder's default reading — `UPCA` for a
UPC-A, `Code39Std` for standard Code 39. That is not making the test easier:
the bars still have to decode, and it is the question the caller asked. But it
does mean the default reading is a fact worth pinning on its own, because it is
what a scanner out of the box will do — so Code 39's ambiguity has a test that
asserts the misreading (`A$B` read as two characters, not three) beside the one
that asserts the correct reading. A property of the symbology that is invisible
in the suite gets rediscovered in production.

## CI/CD

GitHub Actions (`.github/workflows/ci.yml`) runs on pull requests and pushes to `main` and `v2`:
`changes` (skips the heavy jobs for documentation-only changes), `docs`, `lint`
(`bin/lint.sh`) and `test` on PHP 8.4 (C++ tests on all SIMD kernels, extension
build, PIE package build, decoder round trip with `SCANME_REQUIRE_DECODER=1`, PHPUnit with and
without the extension), and `windows-path`.
The required check is `ci-ok`. `release-build.yml` builds the binaries and creates the GitHub
Release when a `v*` tag is pushed.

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
