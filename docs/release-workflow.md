# Release workflow

One milestone = one release. Versions follow
[Semantic Versioning](https://semver.org/) and the changelog follows
[Keep a Changelog](https://keepachangelog.com/). Tags are `vX.Y.Z`.

Everything is written in **English**, including release notes.

## 1. Release gate

A release is ready when the milestone has **no open issues**:

```bash
gh api repos/{owner}/{repo}/milestones --jq '.[] | select(.title=="vX.Y.Z") | {title, open_issues, closed_issues}'
```

- Open issues that will not make it: move them to the next milestone
  (`gh issue edit <N> --milestone vX.Y.(Z+1)`).
- The default branch must have a green `ci-ok`.

## 2. Choose the version

| Change | Bump |
|---|---|
| Bug fixes only | patch (`1.2.3` → `1.2.4`) |
| New, backward compatible features | minor (`1.2.3` → `1.3.0`) |
| Breaking changes | major (`1.2.3` → `2.0.0`) |

Before `1.0.0`, breaking changes bump the minor version. The milestone title
already holds the planned version. Change the milestone title if the plan changed.

## 3. Prepare the CHANGELOG (pull request)

```bash
git switch main && git pull --ff-only && git switch -c chore/release-vX.Y.Z
```

In `CHANGELOG.md`:

- Rename `## [Unreleased]` to `## [X.Y.Z] - YYYY-MM-DD`.
- Add a fresh empty `## [Unreleased]` above it.
- Group entries under Added, Changed, Deprecated, Removed, Fixed, Security.
- Update the compare links at the bottom, if the file has them.
- Bump `PHP_SCANME_QR_VERSION` in `php-ext/php_scanme_qr.h` to `X.Y.Z`.
  `bin/build-ext-mirror.sh --push` refuses a tag that does not match it.
  `composer.json` carries no version: Packagist reads the git tag.

Then do these steps in order. `X.Y.Z` is the new version.

1. Bump the version: make the changes above on the branch `chore/release-vX.Y.Z`.
2. Commit and push:

   ```bash
   git commit -am "chore: release vX.Y.Z"
   git push -u origin chore/release-vX.Y.Z
   ```

3. Start the build for the branch:

   ```bash
   gh workflow run release-build.yml --ref chore/release-vX.Y.Z
   ```

4. Find the run of this branch and of your local commit. If the command prints nothing, wait some
   seconds and run it again. Then wait until the run succeeds:

   ```bash
   gh run list --workflow release-build.yml --branch chore/release-vX.Y.Z --event workflow_dispatch \
       --json databaseId,headSha --jq ".[] | select(.headSha == \"$(git rev-parse HEAD)\") | .databaseId"
   gh run watch <run-id> --exit-status
   ```

   If the run fails, fix the cause, commit, push, and do steps 3 and 4 again.

5. Pin the checksums. This writes `checksums.json`:

   ```bash
   bin/pin-checksums.sh <run-id> X.Y.Z
   ```

6. Commit and push:

   ```bash
   git add checksums.json && git commit -m "chore: pin the checksums of vX.Y.Z"
   git push
   ```

7. Open the pull request:

   ```bash
   gh pr create --title "chore: release vX.Y.Z" --fill
   ```

8. Wait for `ci-ok`, then squash merge. If `main` moved, first merge it into the branch and push:

   ```bash
   git fetch origin && git merge origin/main && git push
   ```

   If this merge changes `clib/`, `php-ext/`, `src/ffi`, `.github/workflows/release-build.yml` or
   `bin/build-ext-binary.sh`,
   do steps 3 to 6 again after the push. Then wait for `ci-ok` again.

   ```bash
   gh pr merge --squash --delete-branch
   ```

9. Run the release check on the merged default branch. It needs no tag, and it is the only way to
   run this check before the tag (a manual run of the workflow skips the release job):

   ```bash
   git switch main && git pull --ff-only
   mkdir -p ~/tmp && bin/verify-release.sh vX.Y.Z "$(mktemp -d ~/tmp/verify.XXXXXX)"
   ```

   If it fails, do not tag. Make the release branch again from the default branch and push it:

   ```bash
   git switch -c chore/release-vX.Y.Z && git push -u origin chore/release-vX.Y.Z
   ```

   Then do steps 3 to 8 again, and repeat this step.

10. Tag (section 4).

`checksums.json` ships in the Composer package. Between releases it holds the last release.

**Workflow artifacts expire after 90 days** in this repository. The tag workflow downloads them, so
push the tag within 90 days of the build run. After that, build and pin again.

## 4. Tag

After step 9 passes, tag the commit that it checked with an **annotated** tag. You are still on that
commit. Do not pull between step 9 and the tag: a new commit on the default branch is not checked.

```bash
git tag -a vX.Y.Z -m "Release vX.Y.Z"
git push origin vX.Y.Z
```

## 5. GitHub Release

Pushing the tag starts `.github/workflows/release-build.yml`. GitHub runs the workflow
file from the **tagged commit**, so the release PR with the `## [X.Y.Z]` section
must be **merged before** you tag.

The list of files is in `bin/release-assets.sh`. The Composer plugin asks only for a file of that
list (`PlatformDetector::PUBLISHED_BINARIES`, a test compares the two). The bare Linux `.so` of the
extension is the same build as the one in the PIE zip.

On a tag the workflow builds nothing. It publishes the binaries of the run that `checksums.json`
names:

| Asset | Platforms |
|---|---|
| `libscanme_qr-linux-{glibc,musl}-{x86_64,arm64}.so` | FFI library, Linux (4 files) |
| `libscanme_qr-macos-x86_64.dylib`, `libscanme_qr-macos-arm64.dylib` | FFI library, macOS |
| `php-ext-linux-{glibc,musl}-{x86_64,arm64}-php{8.4,8.5}.so` | PHP extension, Linux, NTS (8 files) |
| `php-ext-macos-{x86_64,arm64}-php8.4.so` | PHP extension, macOS (2 files) |
| `php_scanmeqr-vX.Y.Z_php{8.4,8.5}-{x86_64,arm64}-linux-{glibc,musl}-nts.zip` | Prebuilt PIE binaries, NTS (8 files) |
| `checksums.txt` | SHA-256 of every asset above, in `sha256sum` format |

`bin/verify-release.sh` downloads them and fails the release when:

- `checksums.json` is missing or its version is not the tag,
- the run is not a successful manual run of `release-build.yml`,
- a file is missing, is extra, or has another SHA-256,
- a file has no build attestation of `release-build.yml` for the commit of the run (`gh attestation
  verify`; the `attest` job of the manual run makes them, because that run builds the files),
- `clib/`, `php-ext/`, `src/ffi`, `.github/workflows/release-build.yml` or `bin/build-ext-binary.sh` differ between the commit of the run and the tag.

The job then extracts the notes of the matching `CHANGELOG.md` section (cut at 120000 characters,
below the GitHub limit of 125000), writes `checksums.txt` and runs `gh release create --verify-tag`
with the assets. It fails when the section is missing or empty. Tags with a `-` (for example
`v0.6.0-rc.1`) become pre-releases. `bin/publish-release.sh` does this step: a draft (left by a
failed run, or made by hand) gets the assets and is published. A published release is not changed,
so a second run of the job cannot replace its files.

Running the workflow by hand (`workflow_dispatch`) builds every binary and publishes nothing. Do
this also before the release when you touched the toolchain, `clib/` or `php-ext/`.

```bash
gh run watch
gh release view vX.Y.Z
```

A failed check means no release is created.
For a transient failure, use "Re-run failed jobs". Otherwise fix forward with the next
patch release: Packagist already holds the tag and it cannot be moved.

## 6. Close the milestone

```bash
gh api -X PATCH repos/{owner}/{repo}/milestones/<number> -f state=closed
```

Make sure the next milestone `vX.Y.(Z+1)` (or the next minor) exists.

## 7. After the release

- Publish the `crazy-goat/qrcode-ext` PIE package, which is generated from this
  repository, from a clean checkout of the tag:

  ```bash
  git switch --detach vX.Y.Z
  bash bin/build-ext-mirror.sh --push vX.Y.Z
  ```

  Do this after the GitHub Release of section 5 exists (needs `gh` and `jq`). The script downloads
  the PIE zips of that release and checks them against `checksums.json`. It stops before it pushes
  anything when a zip is missing or differs. Then it pushes the tag and creates the release of the
  mirror with the zips. If the last step fails, run the command again.

- Check that install instructions work with the new version (`composer require
  crazy-goat/scanmephp`, `pie install crazy-goat/qrcode-ext`). In a clean project with
  `"native-binaries": true` in `extra.scanmephp`, check that the plugin downloads a verified binary.
- If something is wrong, do not move the tag. Fix forward with a patch release.

## Checklist

- [ ] Milestone has no open issues, CI is green
- [ ] CHANGELOG section `[X.Y.Z] - date` written, `[Unreleased]` is empty
- [ ] `checksums.json` written by `bin/pin-checksums.sh` for `X.Y.Z`
- [ ] Release PR merged
- [ ] `PHP_SCANME_QR_VERSION` bumped
- [ ] `bin/verify-release.sh vX.Y.Z` passed on the merged default branch
- [ ] Annotated tag `vX.Y.Z` pushed
- [ ] GitHub Release exists with the CHANGELOG notes, all binaries and `checksums.txt`
- [ ] `qrcode-ext` mirror published
- [ ] Milestone closed, next milestone exists
