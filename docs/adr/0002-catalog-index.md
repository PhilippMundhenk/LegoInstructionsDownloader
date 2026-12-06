# 0002. Local catalog: Rebrickable dumps with bucketed plain-text index files

Date: 2026-12-06 · Status: accepted

## Context

The catalog (#18) is Rebrickable's free CSV dumps: 11 tables, about 18 MB as `.csv.gz`, about
145 MB unpacked, `inventory_parts.csv` alone about 135 MB with 1.6 million lines. Studstash needs
quick lookups in it: a set by number (with its variants), the parts inventory of a set (#19), a
part, a colour, a minifigure, a picture of a part in a colour. ADR 0001 asks for plain text files
and a database only when measured performance requires it. PHP runs per request (php-cgi), so a
lookup cannot keep anything in memory between requests, and building the index must not need more
memory than a small NAS has.

## Decision

### Download and swap

`CatalogUpdater` downloads all tables from `catalog.base_url` (default
`https://cdn.rebrickable.com/media/downloads/<table>.csv.gz`) into
`catalog/.tmp-rebrickable-*`, checks that each is gzip, unpacks it, builds the index, writes
`meta.txt`, and swaps the folder in by rename (the old one is renamed aside first and deleted
afterwards). Any error removes the temporary folder and leaves the old catalog in place. A `HEAD`
request per table compares `Last-Modified` with the values in `meta.txt`; when nothing changed,
nothing is downloaded. `locks/catalog.lock` (non-blocking) keeps two refreshes apart;
`catalog/progress.txt` (`state`, `step`, `error`) tells the page what a running refresh does and
why the last one failed.

It runs when someone presses *Update catalog* on the catalog page (`api.php?action=catalog_refresh`)
and from `bin/catalog.php scheduled`, which `start.sh` runs at start and then every hour: it
refreshes when `catalog.refresh_days` (default 0 = off) has passed and then fills sets (below).

`catalog/rebrickable/meta.txt` (key: value): `downloaded`, `checked`, `source`, `index_version`,
`rows_<table>` and `modified_<table>` per table, `credit`.

### Index files

`CatalogIndex` streams every CSV once with `fgetcsv` (columns found by header name, so new columns
do not break it; a missing column fails the refresh) and writes tab-separated lines without a
header to `catalog/rebrickable/index/`:

| File | Columns | Key |
| --- | --- | --- |
| `themes.tsv`, `colors.tsv`, `part_categories.tsv` | the table's columns | read whole (a few KB) |
| `sets/NN.tsv` (64) | set_num, name, year, theme_id, num_parts, img_url | set number without variant |
| `minifigs/NN.tsv` (16) | fig_num, name, num_parts, img_url | fig_num |
| `parts/NN.tsv` (32) | part_num, name, part_cat_id, part_material | part_num |
| `inventories/NN.tsv` (64) | set_num, version, inventory_id | set_num or fig_num |
| `contents/NN.tsv` (256) | inventory_id, kind (part, minifig, set), number, color_id, quantity, spare | inventory_id |
| `images/NN.tsv` (64) | part_num, color_id, img_url (one per part and colour) | part_num |
| `elements/NN.tsv` (32) | element_id, part_num, color_id | element_id |

`NN` is `crc32(key) % buckets` as two hex digits. A lookup computes the bucket, reads that one
file line by line and keeps the lines that start with `key<TAB>`. Building needs no sorting: lines
are appended to the bucket files through 64 KB buffers, and the only thing held in memory is the
set of part/colour pairs that already have a picture. `inventory_parts`' picture URLs, two thirds
of its size, go into `images/` once per part and colour instead of once per inventory line.
Everything stays grep-able (`grep -h "^6080<TAB>" index/sets/*.tsv`); `index/README.txt` lists
the columns. `CatalogIndex::VERSION` is stored as `index_version`; a catalog with another version
counts as missing until it is downloaded again.

### Filling sets (#49)

`CatalogBackfill` (next to the general backfill of #49, `bin/backfill.php`, which asks the sources
again) matches every LEGO set against the catalog: a number with a variant must exist; a
number without one matches when the catalog has exactly one variant (`31099` is `31099-1`), and
is marked `catalog: ambiguous 375-1 375-2` otherwise, for #16 to let the user choose. It fills
`year`, `theme` (path, `Castle > Lion Knights`), `pieces` and `image_url` when they are missing,
and `name` only while it is the placeholder `Set <number>`, so names from lego.com, from
`name.txt` of earlier versions and names a person typed stay. `catalog: <set_num>|none|ambiguous …`
and `catalog_checked: <catalog date>` record the result, so each set is looked at once per
catalog; an interrupted run continues with the sets not checked yet. It runs after every refresh,
after a download of a set, and hourly for sets added in between.

## Measurements

Full dumps of 2026-12-06 (28,866 sets, 65,056 parts, 48,262 inventories, 1,576,250 inventory
lines), `tools/catalog-bench.php` in the *Catalog benchmark* workflow on a GitHub-hosted runner
(PHP 8.5, Linux x86_64):

| Measurement | Result |
| --- | --- |
| Refresh: download, unpack, index (11 tables) | 25.6 s |
| Index build alone | 22.6 s, peak memory 38.8 MB |
| Unpacked CSV files | 149.9 MB |
| Index files | 60.6 MB in 532 files |
| Set lookup by number (average of 1,000) | 0.66 ms |
| Parts inventory of a set (average of 200 random sets) | 2.65 ms |
| Parts inventory of 10179-1 (286 lines) | 2.99 ms |
| Parts inventory of 6080-1 (105 lines) | 2.45 ms |
| Variant match of 375 (375-1, 375-2, 375-3) | 1.01 ms |
| Part + picture lookup (average of 1,000) | 1.47 ms |
| Without index: scan the CSV files for the parts of 10179-1 | 8.9 s |

The same build in php-wasm on a development container took 42 s with a peak of 35 MB.

A full scan of the CSV files for one set, which the index avoids, is in the last row. The index
makes a lookup cost one small file read, so no database is needed (ADR 0001).

## Consequences

- No database and no extension beyond zlib (built into PHP); the catalog is plain text that can
  be read, grepped and deleted (`catalog/` is rebuilt by the next refresh).
- Disk: the unpacked CSV files plus about 60 MB of index files. The CSV files are kept so the
  index can be rebuilt and searched by hand.
- Lookups by name (part search for #47) scan `parts/` (about 6 MB); a name index can be added
  when that is measured to be too slow.
- The dumps' format may change; parsing by header name and failing the refresh on a missing column
  keeps the old catalog working until the code is updated.
- Rebrickable is credited on the catalog page, in the page footer and in the README. The dumps are
  downloaded on the user's server and never shipped in the image.
