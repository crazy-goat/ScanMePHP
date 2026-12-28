# Test image

This image runs the ScanMePHP test suite on Linux. Use it for development and CI-like checks only.
Do not use it in production: the container runs as `root`.

The image has PHP (default 8.4), the `ffi` and `gd` extensions, Composer, CMake, `g++` and Git.
ScanMePHP needs PHP 8.4 or newer. CI tests PHP 8.4.

## Run the tests

The image has no `unzip` and no `zip` extension, so `composer install` in the container cannot
download packages. Install the dependencies on the host first:

```bash
composer install
docker/test.sh                        # build the image and run the test suite
```

Other commands:

```bash
docker/test.sh build                  # build the image only
docker/test.sh shell                  # open a shell in the container
docker/test.sh vendor/bin/phpunit     # run one command
SCANMEPHP_PHP=8.5 docker/test.sh      # use another PHP version
```

The repository is mounted at `/app`, so files that the container writes stay in your checkout.
The default command builds the C++ library in `clib/build/` only when that directory does not exist.
If you built the library on the host, move that directory away first.

## What the image does not cover

- macOS and Windows.
- The PHP extension in `php-ext/`.
- The C++ tests (the default command builds the library with `BUILD_TESTS=OFF`).
- The decoder round-trip tests: the image has no Python, so these tests are skipped.
- Lint (`bin/lint.sh`).
