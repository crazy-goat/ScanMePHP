#!/usr/bin/env bash
# Convenience wrapper to build/run the ScanMePHP test container.
#
# Usage:
#   docker/test.sh              # build (if needed) and run the test suite
#   docker/test.sh build        # build the image only
#   docker/test.sh shell        # drop into an interactive shell in the container
#   docker/test.sh <cmd...>     # run an arbitrary command, e.g. ./test.sh composer install
#
# Override the PHP version with SCANMEPHP_PHP, e.g. SCANMEPHP_PHP=8.4 ./docker/test.sh

set -euo pipefail

PHP_VERSION="${SCANMEPHP_PHP:-8.4}"
IMAGE="scanmephp-test:${PHP_VERSION}"
# The official image has no "nts" tag before PHP 8.6, and its "cli" tag is ZTS from 8.6 on.
case "$PHP_VERSION" in
  8.4*|8.5*) PHP_VARIANT=cli ;;
  *) PHP_VARIANT=nts ;;
esac
ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"

build() {
  docker build -t "$IMAGE" --build-arg "PHP_VERSION=${PHP_VERSION}" \
    --build-arg "PHP_VARIANT=${PHP_VARIANT}" "$ROOT_DIR/docker"
}

# run <tty: true|false> <command...>
run() {
  local tty="$1"
  shift
  # The user of the host, so that the container can write to the mounted tree.
  docker run --rm --interactive="$tty" --tty="$tty" \
    --user "$(id -u):$(id -g)" \
    -v "$ROOT_DIR":/app \
    -e SCANMEPHP_PHP="$PHP_VERSION" \
    "$IMAGE" "$@"
}

case "${1:-run}" in
  build) build ;;
  shell) run true bash ;;
  run)   build; run false ;;
  *)     build; run false "$@" ;;
esac
