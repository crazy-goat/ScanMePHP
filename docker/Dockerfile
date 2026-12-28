# Dev/test image for ScanMePHP on a supported PHP version.
# For development and CI only: do not use it to run an application in production. It runs as
# a non-root user. On Linux, pass your own user ID so that it can write to the mounted tree.
# Matches the CI environment: PHP + ffi/gd extensions + composer + build tools
# for the C++ FFI library in clib/.
#
# Build:  docker build -t scanmephp-test --build-arg PHP_VERSION=8.4 docker
# Run:    docker run --rm --user "$(id -u):$(id -g)" -v "$PWD":/app scanmephp-test
#         docker run --rm --user "$(id -u):$(id -g)" -v "$PWD":/app scanmephp-test composer test
#         docker run --rm -it --user "$(id -u):$(id -g)" -v "$PWD":/app scanmephp-test bash

ARG PHP_VERSION=8.4
# The image must be NTS, as CI is. For PHP 8.6 and newer the "cli" tag is ZTS: use "nts".
ARG PHP_VARIANT=cli
FROM php:${PHP_VERSION}-${PHP_VARIANT}
RUN php -r 'exit((int) PHP_ZTS);' \
    || { echo "This image has a ZTS PHP: add --build-arg PHP_VARIANT=nts" >&2; exit 1; }

# Build tools for the C++ FFI library (clib/) and FFI extension build deps,
# same as CI (which uses shivammathur/setup-php with ffi,gd extensions).
# Package versions are not pinned: the base image tracks Debian, and a pin would break the build
# on the next point release.
# hadolint ignore=DL3008
RUN apt-get update \
    && apt-get install -y --no-install-recommends cmake g++ make git unzip libpng-dev libffi-dev \
    && rm -rf /var/lib/apt/lists/*

# PHP extensions used by the project and its tests.
# FFI needs libffi-dev and is built from source via docker-php-ext-install.
RUN docker-php-ext-install gd ffi

# Composer (cached layer; pinned to v2 for reproducibility).
COPY --from=composer/composer:2-bin /composer /usr/bin/composer

# The container runs code from the mounted working tree, so it must not be root (#58).
# COMPOSER_HOME is writable for any user ID given with --user.
RUN useradd --create-home --uid 1000 dev
ENV COMPOSER_HOME=/tmp/composer
USER 1000:1000

WORKDIR /app

# Default action: build the FFI library and run the test suite,
# mirroring the CI "test" job. CMake always runs: it rejects a clib/build from the host
# and does not rebuild what is up to date.
CMD ["sh", "-c", "cmake -S clib -B clib/build -DCMAKE_BUILD_TYPE=Release -DBUILD_TESTS=OFF && cmake --build clib/build -j$(nproc) && composer install --prefer-dist --no-progress && composer run-script test"]
