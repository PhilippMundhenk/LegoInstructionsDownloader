# Contributing

Bug reports, fixes and small focused features are welcome. Work is tracked in
[GitHub issues](https://github.com/PhilippMundhenk/LegoInstructionsDownloader/issues); open one
before a larger change. The plan is in issue #1.

## Setup and checks

The project is plain PHP, vanilla JavaScript and one CSS file. The layout, the commands for the
tests and the development container are described in `docs/DEVELOPMENT.md` (added with the
restructuring in #7). Tests run in CI on every pull request; run only the quick static checks
(lint, formatter) locally.

Every file must stay at or above 95 % line coverage, for PHP and browser JavaScript; add tests
with the code, not after. Test both the working paths and the failures (unknown set, network
failure, invalid input, path traversal).

Rules that hold across changes:

- UI strings exist in all six languages (en, de, es, fr, hi, zh).
- User input never reaches a shell; set ids are validated; POST endpoints are CSRF-safe; all
  output is escaped.
- Everything is stored locally as plain, grep-able text files, and the folders of every earlier
  version keep working.
- No real collections, names or machine details in code, tests, screenshots, commits or issues;
  fixtures use made-up data or well-known public set numbers.
- Look and feel follows [docs/BRANDING.md](docs/BRANDING.md); page structure, words and behaviour
  follow [docs/UX.md](docs/UX.md).

## Pull requests

Branch off `main` (`feat/<issue>-<slug>`, `chore/...`, `docs/...`) and open a PR; CI runs the tests
and the image build. Commit subjects reference the issue (`feat: add-set dialog (#12)`), bodies
say what and why. Add a line under *Unreleased* in `CHANGELOG.md`.

## Releases

Add the notable changes to `CHANGELOG.md`, then `git tag vX.Y.Z && git push --tags`; the pipeline
publishes the image with the tags `X.Y.Z`, `X.Y` and `latest`.
