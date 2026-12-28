#!/usr/bin/env bash
# Write checksums.json from the binaries of a finished release-build.yml run.
# Usage: bin/pin-checksums.sh <run-id> X.Y.Z    (needs gh and jq)
set -euo pipefail
cd "$(dirname "$0")/.."
# shellcheck source=bin/release-assets.sh
. bin/release-assets.sh

[ $# -eq 2 ] || die "usage: bin/pin-checksums.sh <run-id> X.Y.Z"
run="$1" version="$2"
[[ "$run" =~ ^[0-9]+$ ]] || die "not a run id: $run"
[[ "$version" =~ ^[0-9]+\.[0-9]+\.[0-9]+(-[0-9A-Za-z.]+)?$ ]] || die "not a version (X.Y.Z, without v): $version"

add_pie_assets "$version"
run_commit "$run" >/dev/null
work="$(new_dir)"
trap 'rm -rf "$work"' EXIT
download_assets "$run" "$work/assets"

for name in "${ASSETS[@]}"; do
    printf '%s %s\n' "$name" "$(sha256_of "$work/assets/$name")"
done | jq -R -n --arg version "$version" --argjson run "$run" \
    '{version: $version, run: $run, sha256: ([inputs | split(" ") | {(.[0]): .[1]}] | add)}' >"$work/checksums.json"
cp "$work/checksums.json" checksums.json
echo "Wrote checksums.json for $version from run $run. Commit it before you tag."
