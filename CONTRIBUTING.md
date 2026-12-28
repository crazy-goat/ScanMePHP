# Contributing

Thanks for contributing to this project.

The full process (issue, worktree, review, pull request, merge) is in
[docs/workflow.md](docs/workflow.md); releases are described in
[docs/release-workflow.md](docs/release-workflow.md). Build, test and lint commands are in
[AGENTS.md](AGENTS.md).

## Setup

1. Fork and clone this repository.
2. Run `composer install`.
3. Run `composer test` and `bin/lint.sh` before opening a pull request. `bin/lint.sh` needs
   `clang-format`, `clang-tidy`, `cmake`, `shellcheck` and `hadolint`; `bin/lint.sh --fix` applies the fixes.

## macOS

CI does not test on macOS. If your change touches platform code, run the tests on a Mac if you
have one, and say in the pull request what you ran.

## Lint tool versions

`composer.json` pins exact versions of PHP-CS-Fixer, PHPStan and Rector. `composer.lock` is not
committed, so the pins keep a new tool release from changing the `lint` result. Dependabot opens
a weekly pull request for a new version. PHPStan and Rector are in one group, so they move
together. Fix new findings in the same pull request. To update by hand, run
`composer require --dev <package>:<version>`.

## Pull requests

- Keep changes focused. One issue, one branch, one pull request.
- Use a Conventional Commit for the title (`fix: handle empty data (#42)`) and put
  `Closes #<N>` in the description.
- Add or update tests, and update `CHANGELOG.md` under `[Unreleased]`.
- Write everything in English: code, comments, commits, docs.
- The required check is `ci-ok`. The pull request is squash merged when it is green.

## Conduct

Be respectful and constructive in reviews and discussions.
