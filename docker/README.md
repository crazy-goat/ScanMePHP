# Test image

This image runs the ScanMePHP test suite on Linux. Use it for development and CI-like checks only.
Do not use it in production.

The container runs as user ID 1000, not as `root`. `docker/test.sh` runs it with your user and
group ID. Thus the files that the container writes belong to you.

The image has PHP (default 8.4), the `ffi` and `gd` extensions, Composer, CMake, `g++` and Git.
ScanMePHP needs PHP 8.4 or newer. CI tests PHP 8.4.

## Run the tests

This command builds the image, installs the Composer dependencies in the container and runs the
test suite:

```bash
docker/test.sh
```

Other commands:

```bash
docker/test.sh build                  # build the image only
docker/test.sh vendor/bin/phpunit     # run one command
SCANMEPHP_PHP=8.5 docker/test.sh      # use another PHP version
```

## Open a shell

`docker/test.sh shell` does not give you an interactive shell, because it runs `docker run` without
`-it`. Build the image, then run Docker directly from the root of the repository:

```bash
docker/test.sh build
docker run --rm -it --user "$(id -u):$(id -g)" -v "$PWD":/app scanmephp-test:8.4 bash
```

On Linux, a direct `docker run` needs the `--user` option. If you do not use it, the container
possibly cannot write to your checkout.

## Files in your checkout

The repository is mounted at `/app`. Thus the files that the container writes stay in your checkout.

- Older versions of the image ran as `root`. On Linux, delete a `vendor/` or `clib/build/` directory
  that `root` owns.
- The default command builds the C++ library in `clib/build/` only if that directory does not exist.
  If you built the library on the host, delete `clib/build/` before you run the container.
- The container builds a Linux library. On a macOS host, delete `clib/build/` before you run the
  tests on the host again.

## What the image does not cover

- macOS and Windows.
- The PHP extension in `php-ext/`.
- The C++ tests (the default command builds the library with `BUILD_TESTS=OFF`).
- The decoder round-trip tests: the image has no Python, so these tests are skipped.
- The `ImagickRenderer` tests: the image has no `ext-imagick`, so these tests are skipped.
- Lint (`bin/lint.sh`).
