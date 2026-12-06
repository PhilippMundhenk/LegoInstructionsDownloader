# Development

## Layout

| Path | What |
| --- | --- |
| `src/` | PHP library (namespace `Studstash`, PHP 8.2, no Composer at runtime; `bootstrap.php` loads it) |
| `src/templates/` | page markup, rendered by `Page` |
| `src/i18n/` | UI strings in en, de, es, fr, hi, zh |
| `public/` | document root: `index.php`, `api.php`, `js/app.js`, `css/main.css`, icons |
| `bin/migrate.php` | moves set folders of earlier versions into `sets/lego/` (run at container start) |
| `tools/source-sim/` | source simulator: synthetic lego.com, archive.org and brickinstructions.com pages, PDFs and pictures (`sets.json`) |
| `tools/dev/` | development image: PHP with pcov, php-cgi, lighttpd, Composer, Node, Chromium |
| `tools/e2e-server.sh` | the app on lighttpd + php-cgi for the browser tests |
| `tools/container-smoke.sh` | smoke test of the built image against the simulator |
| `tests/php/` | PHPUnit tests |
| `tests/e2e/` | Playwright tests |
| `tests/shell/` | static checks on `start.sh` and the `Dockerfile` |
| `docs/adr/` | architecture decisions; storage format in [0001](adr/0001-storage.md) |

The main classes: `Library` lists and changes sets in the data folder, `Legacy` reads folders of
earlier versions, `Migrator` moves them, `Downloader` fetches a set through a `Source`
(`SourceChain` over `LegoSource`, `ArchiveOrgSource` and `BrickInstructionsSource`, see [SOURCES.md](SOURCES.md)) with `HttpClient`, `Api` serves `api.php`, `Config`
reads `config.json` with its environment overrides.

## Commands

Everything runs in the development container; nothing but Docker is needed on the host.

    tools/dev.sh composer install && tools/dev.sh npm ci   # after dependency changes
    tools/dev.sh composer coverage                          # PHPUnit + 95 % line gate per file
    tools/dev.sh npm test                                   # ESLint, Playwright, 95 % JS line gate per file
    tools/dev.sh npx playwright test tests/e2e/download.spec.js   # one browser test file
    bash tests/shell/test_start_sh.sh && bash tests/shell/test_dockerfile.sh
    docker build -t studstash:dev . && sh tools/container-smoke.sh studstash:dev

The simulator alone: `php -S 127.0.0.1:8865 tools/source-sim/router.php`, then point the app at it
with `STUDSTASH_LEGO_BASE_URL=http://127.0.0.1:8865`.

CI (`.github/workflows/ci.yml`) runs the same steps: lint (php -l, shellcheck, static checks),
PHPUnit and Playwright with both coverage gates in the development image, and the container build
with the smoke test. Reports are uploaded as the `test-reports` artifact.

## Rules for changes

- Every file in `src/`, `tools/source-sim/` and `public/js/` keeps 95 % line coverage.
- Test the working and the failing path (unknown set, network failure, invalid input, path
  traversal) against the simulator; new source behaviour goes into the simulator first.
- Never pass user input to a shell; set ids go through `SetId::parse()`; output is escaped.
- Changes go through `api.php` as POST with the `X-Studstash: 1` header (cross-site forms cannot
  send it); `Api::sameOrigin()` also checks the Origin.
- Files in the data folder are written with `AtomicFile`, set changes hold the set's `Lock`.
- New UI strings go into all six files in `src/i18n/`; `I18nTest` checks that every language has
  every key.
