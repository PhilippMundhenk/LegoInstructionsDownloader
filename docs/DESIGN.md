# Studstash: design notes

Status date: 2026-12-06

## Goal

A small self-hosted app that stores the building instructions of brick sets on a disk the owner
controls, and lets a family browse them. Local first: no account, no database, plain files.
Today it downloads LEGO instructions by set number; the plan (issue #1) widens it into a
collection manager for several brick brands.

## How it works today

```
browser  ->  lighttpd + php-cgi  ->  fetch.sh  ->  lego.com (instructions, pictures)
                  |
                  v
          /downloads/<set number>/   name.txt, sold.txt, data.json, *.pdf, *.png, *_Prod.*
```

- `index.php` lists the folders under the downloads directory and renders the grid; `list.php`,
  `download.php`, `rename.php`, `sold.php`, `delete.php` and `log.php` are the endpoints behind
  the page; `lib.php` holds the shared functions; `i18n.php` and `i18n/*.json` the six UI
  languages. (The restructuring in #7 moves these into `src/` and `public/`.)
- A download runs `fetch.sh` with the set number as an argument. It writes the raw response as
  `data.json`, then the PDFs and pictures.
- Rename, sold and delete operate on the set's folder only; the original downloaded files are
  never modified.

## Decisions

- **State lives with the set's files** (`name.txt`, `sold.txt`), so moving or backing up a folder
  keeps it, and it can be edited with `touch` and `rm`. The storage design for the planned
  features is decided in the storage ADR (#8).
- **No database.** Lookups must stay fast enough with plain files; the planned local catalog (#18)
  measures this on the full data before it decides on index files.
- **Names:** the product is Studstash; repository and image keep their old names so that links
  and pulls in the wild keep working (#9).
- **Compatibility:** download folders of every earlier version must keep working, and the old
  environment variable names stay accepted.

## Open questions

- Which further sources and brands can be fetched reliably (#15, #21).
- How old 4 and 5 digit set numbers and variants map onto the folder layout (#16).
- Whether the catalog needs more than index files (#18).

## Build and test notes

See `docs/DEVELOPMENT.md`. Tests run in CI; they are not run in the sandbox container.
