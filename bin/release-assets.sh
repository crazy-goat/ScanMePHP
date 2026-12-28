# shellcheck shell=bash
# Shared by pin-checksums.sh and verify-release.sh: the release assets and the build run they come from.

# PlatformDetector::PUBLISHED_BINARIES repeats this list for the Composer plugin (a test compares them)
ASSETS=(
    libscanme_qr-linux-glibc-arm64.so
    libscanme_qr-linux-glibc-x86_64.so
    libscanme_qr-linux-musl-arm64.so
    libscanme_qr-linux-musl-x86_64.so
    php-ext-linux-glibc-arm64-php8.4.so
    php-ext-linux-glibc-arm64-php8.5.so
    php-ext-linux-glibc-arm64-php8.6.so
    php-ext-linux-glibc-x86_64-php8.4.so
    php-ext-linux-glibc-x86_64-php8.5.so
    php-ext-linux-glibc-x86_64-php8.6.so
    php-ext-linux-musl-arm64-php8.4.so
    php-ext-linux-musl-arm64-php8.5.so
    php-ext-linux-musl-arm64-php8.6.so
    php-ext-linux-musl-x86_64-php8.4.so
    php-ext-linux-musl-x86_64-php8.5.so
    php-ext-linux-musl-x86_64-php8.6.so
)

# add_pie_assets X.Y.Z: the PIE zips carry the version in their names, so they join ASSETS here
add_pie_assets() {
    local libc arch php
    for libc in glibc musl; do
        for arch in arm64 x86_64; do
            for php in 8.4 8.5 8.6; do
                ASSETS+=("php_scanmeqr-v${1}_php$php-$arch-linux-$libc-nts.zip")
            done
        done
    done
}

die() {
    echo "::error::$*" >&2
    exit 1
}

sha256_of() {
    if command -v sha256sum >/dev/null; then
        sha256sum "$1" | cut -d ' ' -f 1
    else
        shasum -a 256 "$1" | cut -d ' ' -f 1
    fi
}

# The commit of a successful manual run of release-build.yml; nothing else may supply binaries
run_commit() {
    local run
    run="$(gh api "repos/{owner}/{repo}/actions/runs/$1")" || die "cannot read run $1"
    jq -er 'select(.conclusion == "success" and .event == "workflow_dispatch"
        and .path == ".github/workflows/release-build.yml") | .head_sha' <<<"$run" \
        || die "run $1 is not a successful workflow_dispatch run of release-build.yml"
}

# A new directory under $TMPDIR, or under ~/tmp (a CI runner has neither TMPDIR nor ~/tmp)
new_dir() {
    mkdir -p "${TMPDIR:-$HOME/tmp}"
    mktemp -d "${TMPDIR:-$HOME/tmp}/scanme-release.XXXXXX"
}

# download_assets <run-id> <directory>: the directory gets exactly the files of ASSETS
download_assets() {
    local raw file name
    mkdir -p "$2"
    [ -z "$(ls -A "$2")" ] || die "$2 is not empty"
    raw="$(new_dir)"
    gh run download "$1" --dir "$raw" || die "cannot download the artifacts of run $1"
    while IFS= read -r -d '' file; do
        name="${file##*/}"
        [ ! -e "$2/$name" ] || die "run $1 has two files named $name"
        mv "$file" "$2/$name"
    done < <(find "$raw" -type f -print0)
    rm -rf "$raw"

    local got want
    got="$(cd "$2" && printf '%s\n' * | LC_ALL=C sort)"
    want="$(printf '%s\n' "${ASSETS[@]}" | LC_ALL=C sort)"
    [ "$got" = "$want" ] || die "the artifacts of run $1 do not have the expected files:
$(diff <(echo "$want") <(echo "$got"))"
}

# download_pie_zips vX.Y.Z <directory>: the PIE zips of the ScanMePHP release, checked
# against checksums.json of the checked out tag
download_pie_zips() {
    local version="${1#v}" name
    [ "$(jq -er .version checksums.json)" = "$version" ] || die "checksums.json is not for version $version"
    ASSETS=()
    add_pie_assets "$version"
    mkdir -p "$2"
    for name in "${ASSETS[@]}"; do
        gh release download "$1" -R crazy-goat/ScanMePHP --pattern "$name" --dir "$2" \
            || die "the release $1 of ScanMePHP has no $name"
        [ "$(sha256_of "$2/$name")" = "$(jq -r --arg n "$name" '.sha256[$n]' checksums.json)" ] \
            || die "the SHA-256 of $name differ from checksums.json"
    done
}
