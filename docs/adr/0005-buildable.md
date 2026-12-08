# 0005. What can be built: a precomputed build index, one pass per search, cached results

Date: 2026-12-06 · Status: accepted

## Context

#22 asks which sets of the catalog the parts in the house make, completely or with up to N pieces
missing, optionally ignoring colours, optionally including the sets already owned, and the same
for MOCs whose parts lists the user imports. The catalog (ADR 0002) has about 21,000 sets with
parts and 1.6 million inventory lines; their parts are spread over 256 bucket files by inventory,
and a set's minifigures and a multipack's sets are separate inventories. Reading all of that per
search would take seconds; the search must stay fast on a small home server (a Raspberry Pi, a
NAS) and needs no database (ADR 0001). MOCs come from files the user imports and, since #144, from
Rebrickable's API with the user's own key: `lego/sets/{set}/alternates/`,
which the public OpenAPI description does not list (the research in #22 missed it); the MOC parts list
of the same family answers 403 to ordinary keys (#178) and is not used.

## Decision

### Build index

`BuildIndex` writes `catalog/rebrickable/build/sets.tsv` (plus `build/version.txt`), one line per
set with parts:

```
set_num <TAB> name <TAB> year <TAB> pieces <TAB> part,color=qty;... <TAB> part=qty;... <TAB> theme_id <TAB> figs
```

The latest inventory version, minifigures as their parts, the sets of a multipack added in, spare
parts left out; the `part=qty` column adds up each part over its colours for searches in any colour;
`figs` is 1 for a set made of nothing but minifigures (format version 2, #144; an index of version 1
is rebuilt on the next visit).
It is built from the index files of ADR 0002, one bucket at a time in two passes (minifigures and
multipack contents first, then the sets), so memory stays small. It is built with every catalog
update (in the temporary folder, swapped in with the rest) and, for a catalog downloaded by an
earlier version, once by the hourly `bin/catalog.php scheduled` or on the first visit of the
*Build* page (under a lock, so it is never built twice). It stays grep-able:
`grep -P "^6080-1\t" build/sets.tsv`.

### Search

`Buildable::find()` reads `sets.tsv` from top to bottom once. The owned parts are the parts
library (ADR 0001: sets not sold × copies, corrections, missing parts subtracted, loose parts and
figures) as a map `part,color => pieces` (or `part => pieces` in any colour). Per set:

1. skip it when it is owned and owned sets are left out, or when its size minus all owned pieces
   is already above N;
2. compare its items one by one (each key appears once per line) and stop at the first item that
   pushes the missing pieces above N.

Before step 1, sets that are not real builds are left out unless the user asks for them (#144):
books, gear (key chains, magnets, storage), bulk bricks, supplementary and service packs and
collectible minifigures (by Rebrickable theme id, and by theme name for the sub-themes of the same
kind under many parents), minifigure packs (`figs`), and sets under a minimum size (default 30
pieces). Most sets fail within their first items, so the time is spent mostly on reading the file.
The best 60 results are kept (fewest missing, then largest; or largest, newest, by name). For those
60, the owned sets (or loose lots) that supply most of their parts are named: each item takes what
the house has of it from the owners with the most of that part first. In any colour, a missing part is named
in the first colour the set uses it in, for its picture and the wanted list.

MOCs (`mocs/<slug>.tsv`, imported from a Rebrickable CSV or BrickLink XML file) are compared the
same way on every page view; there are few of them.

MOCs from Rebrickable (#144, changed by #178): the first runs with a real key showed that Rebrickable
answers 403 for a MOC's parts list (`lego/mocs/{moc}/parts/`) to ordinary API keys, so the parts are
not fetched and not compared. The worker stores only the alternates of each owned set
(`mocs/rebrickable/alternates/<set>.tsv`); the Build tab lists them as "built from the parts of
<set>" with designer, size and link, and a design counts as buildable when that set is complete (no
missing parts recorded, `MissingParts`). For an exact comparison the user imports the MOC's parts list
(above). Files `parts/` and `index.tsv` of earlier versions are no longer read.

### Cache instead of a background job

The result of a search is stored in `cache/buildable/<sha1>.json`, keyed by the build index
(version and file time), the owned map, N, the colour option and the excluded sets; the last 20
are kept. Any change to the collection or the catalog changes the key. With the times below, a
background job with polling would add complexity for no gain, so the page computes on request.

## Measurements

Full dumps of 2026-12-06, `tools/build-bench.php` in the *Catalog benchmark* workflow on
GitHub-hosted runners. Collections are the parts of 10, 50 and 300 random catalog sets (fixed
seed), those sets left out of the search. Memory is the search's own, on top of PHP.

| Measurement | x86_64 (PHP 8.5) | Arm64 (PHP 8.3) |
| --- | --- | --- |
| Build index: two passes over `contents/` | 4.4 s, peak 54.5 MB | 2.9 s, peak 54.5 MB |
| Build index size | 21,395 sets, 27.8 MB | 21,396 sets, 27.8 MB |
| 10 sets owned, complete only | 0.08 s | 0.06 s |
| 10 sets owned, up to 5 missing | 0.16 s | 0.11 s |
| 10 sets owned, up to 20 missing | 0.34 s | 0.24 s |
| 10 sets owned, up to 5 missing, any colour | 0.19 s | 0.12 s |
| 50 sets owned (about 8,400 pieces), complete only | 0.09 s | 0.07 s |
| 50 sets owned, up to 5 missing | 0.19 s | 0.15 s |
| 50 sets owned, up to 20 missing | 0.41 s | 0.31 s |
| 50 sets owned, up to 5 missing, any colour | 0.28 s | 0.21 s |
| 300 sets owned (about 65,000 pieces), complete only | 0.13 s | 0.10 s |
| 300 sets owned, up to 5 missing | 0.31 s | 0.24 s |
| 300 sets owned, up to 20 missing | 0.61 s | 0.47 s |
| 300 sets owned, up to 5 missing, any colour | 0.50 s | 0.40 s |
| Memory of a search | under 10 MB | under 9 MB |
| Cached result | 0.3 to 5 ms | 0.1 to 4 ms |

The x86 runner measured a collection drawn from a slightly different dump (2,157 instead of 830
pieces for 10 sets); the times are of the same order. The first version, which parsed every set's
whole item list before comparing, took 0.7 to 2.1 s for the same searches; comparing item by item
with the early stop and the per-part column made it 4 to 9 times faster.

### Real builds, MOCs and substitutes (#144, #104)

Dumps of 2026-12-08, same workflow and collections, up to 5 missing pieces, with the owned sets that
supply the parts named. "Real builds only" (the page's default: no books, gear, packs, minifigure
packs; at least 30 pieces) leaves out 3,665 of the 21,397 sets before any comparison. The MOC index
holds 5,000 synthetic MOCs made of random catalog sets' parts (a few thousand is what a collection's
alternates come to).

| Measurement | x86_64 (PHP 8.5) | Arm64 (PHP 8.3) |
| --- | --- | --- |
| 10 / 50 / 300 sets owned, real builds only | 0.16 / 0.18 / 0.32 s | 0.13 / 0.16 / 0.29 s |
| the same with substitutes | 0.36 / 0.27 / 0.72 s | 0.30 / 0.26 / 0.63 s |
| 5,000 MOCs, 10 / 50 / 300 sets owned | 0.04 / 0.04 / 0.10 s | 0.03 / 0.04 / 0.10 s |
| 5,000 MOCs, any colour | 0.05 / 0.07 / 0.17 s | 0.03 / 0.06 / 0.16 s |
| 5,000 MOCs with substitutes | 0.06 / 0.08 / 0.23 s | 0.04 / 0.07 / 0.22 s |
| Substitute groups (part_relationships, per search with substitutes) | 34,884 parts in 2,695 groups, 0.13 s | the same |
| Memory of a search | up to 15.7 MB | up to 15.7 MB |

Substitutes cost the group table (0.13 s) plus one lookup per item; they find more: 34 instead of
19 sets for 50 owned sets. A tag only makes the owned map smaller, so it is never slower.

A Raspberry Pi 4 is about three to four times slower than these runners per core, so the slowest
search above takes about 2 s there the first time and milliseconds after that.

## Consequences

- No database; the build index is a plain text file next to the catalog index (about 28 MB more
  disk) and is rebuilt with the catalog.
- A search reads the whole file once; when the catalog grows a lot, a pre-filter (for example by
  the rarest part of each set) can be added without changing the format.
- "Only the parts of the sets with a tag" (#104) changes only the owned map (the parts library's
  totals for that tag; loose parts and figures carry no tags).
- Substitutes (#104): the catalog downloads Rebrickable's `part_relationships` too; prints (P),
  moulds (M), patterns (T) and alternates (A) form groups (union-find, named after their first part
  number), pairs and sub-parts do not. With the option on, owned pieces are added up per group and
  every item is looked up under its group, keeping the early stop; a set that passes is compared once
  more with the items of one group added up, so two parts of a group never share the same owned
  pieces. A catalog downloaded before #104 has no relationships until its next update (the new table
  changes the catalog's fingerprint, so the next check downloads it).
