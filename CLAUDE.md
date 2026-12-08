# CLAUDE.md

## Commands

The layout and the commands are in `docs/DEVELOPMENT.md` (restructuring in #7). Do not run the
test suites in the sandbox container: push and let CI test the pull request. Locally only quick
static steps (`php -l`, `node --check`, eslint, formatters).

Never start a shell command with `cd` and do not use `cd` inside one: use absolute paths,
`git -C <dir>`, `npm --prefix <dir>`.

## Rules

- Product name **Studstash**, code name `studstash`, env prefix `STUDSTASH_`. The repository is
  `PhilippMundhenk/studstash` and the image `ghcr.io/philippmundhenk/studstash` (renamed from
  `LegoInstructionsDownloader`, #44; the old image name is still published as a deprecated alias, see
  docs/DEVELOPMENT.md). Old environment variables
  (`DOWNLOADS_DIR`, `LEGO_LOG_FILE`, `LEGO_LOCALE`) stay accepted as fallbacks.
- Independence disclaimer in the README, the page footer and docs/BRANDING.md; no brand logos in
  the icon (a generic toy-brick silhouette is fine, see docs/BRANDING.md).
- Every file keeps 95 % line coverage (PHP and browser JavaScript), gated in CI. Test working and
  blocking paths against the source simulator.
- Never pass user input to a shell; validate set ids; no path traversal; escape output;
  CSRF-safe POST endpoints. Simple mode must have no way to destroy data.
- Storage is plain local text files; folders of every earlier version keep working.
- UI strings exist in en, de, es, fr, hi, zh.
- Colours and components come from docs/BRANDING.md (tokens for light and dark); page behaviour,
  words and layout follow docs/UX.md on every page.
- No private data (real collections, names, paths, host names) anywhere; fixtures are synthetic.
- Docs: README for users, docs/ for the rest, CHANGELOG line with the issue number for every
  change, ADRs in docs/adr, work tracked in GitHub issues (issue before work, label `in progress`).
