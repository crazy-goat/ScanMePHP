#!/usr/bin/env bash
# For the release job: create the GitHub Release of a tag, or complete the draft of a failed run.
# A published release is not changed. Usage: bin/publish-release.sh vX.Y.Z <assets-directory> <notes-file>
set -euo pipefail

[ $# -eq 3 ] || { echo "usage: bin/publish-release.sh vX.Y.Z <assets-directory> <notes-file>" >&2; exit 2; }
tag="$1" dir="$2" notes="$3"

if draft="$(gh release view "$tag" --json isDraft --jq .isDraft 2>/dev/null)"; then
    if [ "$draft" != true ]; then
        echo "The release $tag is published; it stays as it is."
        exit 0
    fi
    gh release upload "$tag" "$dir"/* --clobber
    gh release edit "$tag" --draft=false
    exit 0
fi

flags=()
case "$tag" in *-*) flags+=(--prerelease) ;; esac
# ${flags[@]+...}: bash 3.2 of macOS calls an empty array unbound
gh release create "$tag" "$dir"/* --title "$tag" --notes-file "$notes" --verify-tag ${flags[@]+"${flags[@]}"}
