#!/usr/bin/env bash
# For the release job: create the GitHub Release of a tag, or complete the draft of a failed run.
# A published release is not changed. Usage: bin/publish-release.sh vX.Y.Z <assets-directory> <notes-file>
set -euo pipefail

[ $# -eq 3 ] || { echo "usage: bin/publish-release.sh vX.Y.Z <assets-directory> <notes-file>" >&2; exit 2; }
tag="$1" dir="$2" notes="$3"

if view="$(gh release view "$tag" --json isDraft --jq .isDraft 2>&1)"; then
    case "$view" in
        false) echo "The release $tag is published; it stays as it is." ;;
        true)
            gh release upload "$tag" "$dir"/* --clobber
            gh release edit "$tag" --draft=false
            ;;
        *) echo "::error::unexpected answer of gh release view $tag: $view" >&2; exit 1 ;;
    esac
    exit 0
fi
# Only this answer means that there is no release; a network or token error must not create one
if [ "$view" != "release not found" ]; then
    echo "::error::cannot read the release $tag: $view" >&2
    exit 1
fi

flags=()
case "$tag" in *-*) flags+=(--prerelease) ;; esac
# ${flags[@]+...}: bash 3.2 of macOS calls an empty array unbound
gh release create "$tag" "$dir"/* --title "$tag" --notes-file "$notes" --verify-tag ${flags[@]+"${flags[@]}"}
