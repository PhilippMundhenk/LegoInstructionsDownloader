# 0009. Models of official sets: a link to the LDraw OMR and an import by hand, several per set

Date: 2026-12-10 · Status: accepted · Supersedes the OMR parts of [0006](0006-3d-viewer.md)

## Context

ADR 0006 (#42) fetched set models from the LDraw Official Model Repository automatically: it read the list of
sets from the paged HTML table `/omr/sets?page=N` into `ldraw/omr-sets.tsv`, found a set's model id in the
*Download* button of its page and loaded the packed model from the site's own 3D view, `/webgl/omr/<id>`.
It wrote "CC BY 4.0" as every model's licence without reading it.

The compliance check of #203 (read 2026-12-10, quoted in docs/SOURCES.md) found that LDraw.org offers no
interface for programs: no API, no OMR archive, no download address per set; *Download* is an internal,
session-bound Livewire action and `/webgl/omr/` is internal too. No page allows automated access or names a
rate. Each model carries its own licence: CC BY 4.0, CC0 1.0, "CC BY 2.0 and CC BY 4.0" (older models) or the
legacy CCAL 2.0 (= CC BY 2.0); CC BY asks for the creator, the work's address, the licence with its address and
whether the work was modified (CAreadme.txt §2). Philipp decided (2026-12-10): import by hand, no automated
fetching, no backfill; *Open in Studbench* only when the Studbench connection is configured.

## Decision

- **No access to the OMR by code.** `OmrClient`, `bin/ldraw.php omr`, the actions `omr_list` and `omr_fetch`, the
  OMR section of the parts library page and `ldraw.omr_base_url` are removed; the simulator no longer imitates the
  OMR. `tests/php/NoScrapingTest.php` keeps it that way. The parts library download (`complete.zip` of the
  official updates page) stays as in 0006.
- **A link.** `omr.enabled` (config.json, `STUDSTASH_OMR_ENABLED`, off by default): the set page of a LEGO set shows
  *Find the 3D model on LDraw.org* (`https://library.ldraw.org/omr/set/<number>-<variant>`, new tab) and a help
  text that says why the step is manual. Advanced mode only, next to the import.
- **Import by hand** (the existing upload of 0006, now for several files and by drag and drop), advanced mode:
  `SetModel::add()` stores the file **byte for byte** and reads its header (`ModelLicense`). The model's own files
  (`!LDRAW_ORG Model`/`Unofficial_Model`, or no such line) decide; embedded parts keep their own lines and are not
  checked. An accepted licence → a model of the OMR (`source: LDraw OMR`, the set's OMR page as its address); a
  model of the OMR without a licence line, or any other licence line → refused (422 `no_license` /
  `license_refused`, with the reason); neither line → the user's own model (`source: upload`). The same file twice
  is refused (409 `duplicate`), at most 20 models per set.
- **Several models per set**, flat in the set folder so backups (`sets/<brand>/<number>/<file>`) and every earlier
  folder keep working: `model.mpd|ldr` + `model.txt` (the model of earlier versions is model 1),
  `model-2.mpd|ldr` + `model-2.txt`, … `model-N.txt` (key: value) holds `name`, `source`, `url`, one `author:` line
  per creator, `license` and `checked`. The viewer and the API take `n` (`model.php?id=…&n=2`).
- **Credit next to every model** (set page and viewer), from the file: creators, the licence with links to its
  text(s), "file not modified", "from the LDraw Official Model Repository" linked to the set's page. The parts
  credit names "CC BY 2.0 and CC BY 4.0" with both texts and CAreadme.txt; no text claims one licence for all.
- **Migration**: a model of an earlier version has no `checked:` in its text file. On first read its header is
  read once and the text file completed (authors, licence; `LDraw OMR` and the OMR address when the header says so).
  A licence the file does not name is dropped, so the page says "licence unknown"; such a model is not offered to
  Studbench. Leftover `ldraw/omr-sets.tsv`/`omr.txt` stay untouched and unused. No backfill fetches anything.
- **Studbench** (#197, ADR 0008): only when `integrations.studbench_origins` is set, every model with a known
  licence (or the user's own) gets *Open in Studbench*, a link to `<first origin>/?open=<address of the file>`;
  `model-api.php?action=file&id=…&n=…` answers the file as imported, with CORS for the allowed origins only.

## Consequences

- A model of an official set takes three clicks by the user instead of one; nothing depends on LDraw.org's
  internal pages, and Studstash makes no request to library.ldraw.org except the parts library download.
- Imported OMR files are not packed with their parts: they need the parts library to show their parts (the
  viewer says how many are missing, as for own models).
- Studbench must open `?open=<url>` (studbench #146); until then the link opens Studbench without the model.
- Tests use hand-written, synthetic files in `tests/fixtures/omr/`, never files from LDraw.org.
