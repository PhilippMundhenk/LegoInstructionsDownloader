# 0006. 3D models: bundled three.js, LDraw OMR models, an on-demand parts library

Date: 2026-12-06 · Status: accepted; the automated OMR access (set models, the OMR list) is superseded by
[0009](0009-omr-by-hand.md): the OMR offers no interface for programs, models are imported by hand (#203)

## Context

A set's model in 3D (#42, research in #23) helps children see what they build. Studstash must stay
self-hosted and work offline: nothing may come from a CDN when a model is looked at, and big
third-party data must not be shipped in the image.

What exists (checked 2026-12-06):

- **Viewer.** three.js (MIT) ships `LDrawLoader`, which reads `.ldr`/`.mpd` files with colours,
  edge lines and building steps (`0 STEP`). buildinginstructions.js (Unlicense) renders
  step-by-step instructions but has a single maintainer and needs the parts library as loose files.
- **Parts library.** LDraw.org's `complete.zip`: 137 MB packed, 37,815 files, 548 MB unpacked
  (537 MB of it in `parts/`), updated a few times a year. Licence CC BY 4.0 (older parts CC BY 2.0),
  attribution to the part authors and LDraw.org.
- **Set models.** The Official Model Repository (OMR, `library.ldraw.org/omr`, CC BY 4.0, by their
  authors) lists about 1,500 official LEGO sets with Rebrickable-style numbers (`6080-1`). It has
  no API: the list is a paged HTML table (`/omr/sets?page=N`, 25 rows per page), a set page names
  its models (`downloadModel` with a model id), and the site's own 3D view loads
  `/webgl/omr/<model id>`: JSON with the model as a *packed* MPD (every part and primitive it uses
  as embedded `0 FILE` blocks, e.g. 745 KB for a 300-file set) and the colour table
  `ldconfig.ldr` (68 KB), as data: URLs. `robots.txt` allows everything.

## Decision

- **three.js r187 with LDrawLoader, OrbitControls and LDrawConditionalLineMaterial** in
  `public/vendor/three/` (about 2.2 MB, unminified files of the npm package; the addons' `'three'`
  import points at `./three.module.js` because the page's CSP allows no inline import map). The
  page loads them with dynamic `import()` only when a model is opened, so nothing else gets slower.
- **The server packs every model** (`LdrawPacker`, `model-api.php?action=model`): the stored model
  plus each part, sub-part and primitive it uses, found by the names three.js uses (`s/` below
  `parts/`, `48/` below `p/`, then `parts/`, `p/`, `models/`). The browser makes one request and never
  searches for files; a part that cannot be found becomes an empty block and is counted in
  `X-Studstash-Missing`, so the page can say what is left out.
- **Set models**: `model.mpd` or `model.ldr` in the set folder, `model.txt` with source, URL, author,
  licence and date (grep-able, like `set.txt`). In advanced mode the set page fetches the main model
  from the OMR (the packed MPD from `/webgl/omr/`, which needs no parts library; its colour table is
  kept as `ldraw/LDConfig.ldr`) or takes an uploaded file. The OMR list is fetched on the
  `ldraw.php` page in the background (`bin/ldraw.php omr`) into `ldraw/omr-sets.tsv`
  (number, OMR id, name); a set maps to `<number>-1`, or its own variant.
- **Parts library**: downloaded only when asked for on `ldraw.php` (advanced mode, background
  `bin/ldraw.php library`), kept as the packed zip `ldraw/complete.zip` (137 MB instead of 548 MB and
  38,000 files) with `ldraw/library.tsv`, an index of name, offset, sizes and checksum per part, so
  `ZipReader` reads one part without the zip's directory. `LDConfig.ldr` is copied out next to it.
- Licences and authors are shown on the viewer (model author, OMR link, CC BY 4.0, parts credit)
  and on `ldraw.php`; the README credits LDraw and three.js.
- Viewing is allowed in simple mode; fetching, uploading, removing and the downloads are advanced
  mode only (403 `simple_mode`).

## Consequences

- No LDraw data in the image; a model of the OMR works right after its fetch (about 1 MB per set).
  Uploaded models need the parts library, 137 MB in the data folder.
- The OMR access depends on its page structure and the internal `/webgl/omr/` endpoint; when they
  change, the fetch reports `omr_changed` and the simulator (`tools/source-sim/LdrawSim.php`) is the
  place to update the expected format. Uploading a model stays possible.
- three.js updates are manual (docs/DEVELOPMENT.md, "Updating three.js").
- Browser tests need WebGL: Playwright starts Chromium with the software renderer (SwiftShader).
- Backups include `model.mpd`/`model.ldr`/`model.txt`; `ldraw/` is not backed up (downloaded again).
