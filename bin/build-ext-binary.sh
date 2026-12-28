#!/bin/sh
# Builds scanmeqr inside an ubuntu, alpine or official php:*-nts-alpine container, runs its tests and
# writes the PIE zip.
# Usage: bin/build-ext-binary.sh <php-version> <output-directory>    (NTS, non-debug PHP only)
# release-build.yml runs it as root in a container; it installs packages and builds in php-ext/.
set -eu

php="$1"
mkdir -p "$2"
out="$(cd "$2" && pwd)"
root="$(cd "$(dirname "$0")/.." && pwd)"
export TZ=UTC

if [ -f /etc/alpine-release ] && [ -x /usr/local/bin/php-config ]; then
    # The official php image, for a PHP that Alpine has no package of. Its default tags are ZTS
    # since PHP 8.6, and a ZTS build must not get an "nts" name.
    libc=musl
    built="$(php -r 'echo PHP_MAJOR_VERSION, ".", PHP_MINOR_VERSION, PHP_ZTS ? "-zts" : "", PHP_DEBUG ? "-debug" : "";')"
    [ "$built" = "$php" ] || { echo "this image has PHP $built, not NTS PHP $php" >&2; exit 1; }
    apk add --no-cache autoconf g++ make linux-headers zip
    phpize=phpize
    php_config=/usr/local/bin/php-config
elif [ -f /etc/alpine-release ]; then
    libc=musl
    short="$(echo "$php" | tr -d '.')"
    apk add --no-cache g++ make linux-headers zip "php$short" "php$short-dev"
    phpize="phpize$short"
    php_config="/usr/bin/php-config$short"
else
    libc=glibc
    export DEBIAN_FRONTEND=noninteractive
    apt-get -o Acquire::Retries=3 update
    apt-get -o Acquire::Retries=3 install -y g++ make zip software-properties-common
    add-apt-repository -y ppa:ondrej/php
    apt-get -o Acquire::Retries=3 update
    apt-get -o Acquire::Retries=3 install -y "php$php-cli" "php$php-dev"
    phpize="phpize$php"
    php_config="/usr/bin/php-config$php"
fi

case "$(uname -m)" in
    x86_64) arch=x86_64 ;;
    aarch64) arch=arm64 ;;
    *) echo "unsupported architecture: $(uname -m)" >&2; exit 1 ;;
esac

version="$(sed -n 's/#define PHP_SCANME_QR_VERSION "\([^"]*\)".*/\1/p' "$root/php-ext/php_scanme_qr.h")"
[ -n "$version" ] || { echo "cannot read PHP_SCANME_QR_VERSION" >&2; exit 1; }

cd "$root/php-ext"
"$phpize"
./configure --with-php-config="$php_config" --with-scanmeqr-clib="$root/clib"
make -j"$(nproc)"

# The official php:alpine images have no libstdc++, so the musl binary must
# carry it. libtool drops -static-libstdc++, so link the objects again.
if [ "$libc" = musl ]; then
    g++ -shared -static-libstdc++ -static-libgcc -Wl,--exclude-libs,ALL \
        -Wl,-soname,scanmeqr.so -o modules/scanmeqr.so .libs/*.o
fi

make test TESTS=tests NO_INTERACTION=1 REPORT_EXIT_STATUS=1

# The name PIE looks for (PrePackagedBinaryAssetName); {Version} is the tag, with its "v".
zip -j "$out/php_scanmeqr-v${version}_php$php-$arch-linux-$libc-nts.zip" modules/scanmeqr.so
