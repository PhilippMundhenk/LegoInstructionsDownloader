# Changelog

All notable changes to this project are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses
[Semantic Versioning](https://semver.org/).

## [Unreleased]

### Added

- Storage design in `docs/adr/0001-storage.md`: one folder per set with a `set.txt`, brands and
  variants, quantity, parts inventories with manual corrections, loose parts and loose minifigures, tags,
  `config.json`, catalog dumps, atomic writes and locking, migration of old folders (#8)
- Studstash icon (hand-drawn SVG), favicon, apple-touch and web app icons, web app manifest,
  social preview, and `docs/BRANDING.md` with the light and dark palette and its WCAG AA contrast
  values (#10)
- `SECURITY.md`, `CONTRIBUTING.md`, `CLAUDE.md`, `docs/DESIGN.md`, issue templates, `CODEOWNERS`
  and `.gitattributes` (#9)

### Changed

- The product is now called Studstash; the README is written for end users, states what works
  today and points to issue #1 for the plan, and carries the independence disclaimer (#9)
