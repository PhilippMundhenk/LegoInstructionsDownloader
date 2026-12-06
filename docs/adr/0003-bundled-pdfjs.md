# 0003. The instructions viewer uses a bundled pdf.js

Date: 2026-12-06 · Status: accepted

## Context

Children read the instructions on a tablet while they build, in the home network and sometimes
without internet. The browsers' own PDF viewers are small on phones, have no big page buttons and
cannot remember the page (#25). Studstash must work offline, so nothing may be loaded from a CDN.

## Decision

The viewer (`public/viewer.php`, `public/js/viewer.js`) draws the pages with
[pdf.js](https://mozilla.github.io/pdf.js/) (Apache-2.0) from `public/vendor/pdfjs/`: the `legacy`
build of the `pdfjs-dist` npm package (older tablets), its worker and the three WebAssembly decoders
(JPEG 2000, JBIG2, colour profiles). The files are committed unchanged, with their licences, and
copied into the image with `public/`. The viewer page allows `'wasm-unsafe-eval'` for the decoders
and nothing from other hosts. The standard fonts and CMaps are not shipped: booklets embed their
fonts, and without them pdf.js falls back to a built-in font.

The remembered page lives in the browser (`localStorage`, key `studstash.viewer.<set id>/<file>`),
not on the server: it is per browser by design and needs no migration.

## Consequences

- About 2 MB more in the image; no build step and no `npm` at image build time.
- Updates are manual (docs/DEVELOPMENT.md, "Updating pdf.js"); Dependabot does not see the copy.
- A bookmark per tag value (#20) can use the same key with the tag value as a suffix (`data-tag`).
