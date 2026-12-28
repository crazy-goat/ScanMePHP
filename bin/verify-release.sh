#!/usr/bin/env bash
# For the release job: download the binaries that checksums.json of the checked out tag names,
# and fail unless they are exactly those. Usage: bin/verify-release.sh vX.Y.Z <empty-directory>
set -euo pipefail
cd "$(dirname "$0")/.."
# shellcheck source=bin/release-assets.sh
. bin/release-assets.sh

[ $# -eq 2 ] || die "usage: bin/verify-release.sh vX.Y.Z <empty-directory>"
tag="$1" dir="$2"

[ -f checksums.json ] || die "no checksums.json in $tag (see docs/release-workflow.md)"
version="$(jq -er .version checksums.json)" || die "checksums.json has no version"
[ "v$version" = "$tag" ] || die "checksums.json is for version $version, not for the tag $tag"
run="$(jq -er '.run | numbers' checksums.json)" || die "checksums.json has no run id"
add_pie_assets "$version"
sha="$(run_commit "$run")"

# The commit of the run may be on a release branch that was squash merged and deleted
git cat-file -e "$sha^{commit}" 2>/dev/null || git fetch --no-tags --depth=1 origin "$sha" \
    || die "cannot fetch commit $sha of run $run"
# The workflow file is the build recipe: its flags, containers and steps make the binaries too
git diff --quiet "$sha" HEAD -- clib php-ext src/ffi .github/workflows/release-build.yml bin/build-ext-binary.sh \
    || die "clib/, php-ext/, src/ffi, release-build.yml or build-ext-binary.sh changed since run $run; build again"

download_assets "$run" "$dir"

[ "$(jq -r '.sha256 | keys | length' checksums.json)" -eq "${#ASSETS[@]}" ] \
    || die "checksums.json does not name exactly the release assets"
for name in "${ASSETS[@]}"; do
    [ "$(sha256_of "$dir/$name")" = "$(jq -r --arg n "$name" '.sha256[$n]' checksums.json)" ] \
        || die "the SHA-256 of $name differ from checksums.json"
    # Keyless build provenance: release-build.yml attested this file in a run of commit $sha
    gh attestation verify "$dir/$name" --repo crazy-goat/ScanMePHP \
        --signer-workflow crazy-goat/ScanMePHP/.github/workflows/release-build.yml \
        --source-digest "$sha" --deny-self-hosted-runners \
        || die "no build attestation of run $run for $name (or gh cannot read it)"
done
echo "The binaries of run $run match checksums.json and have a build attestation."
