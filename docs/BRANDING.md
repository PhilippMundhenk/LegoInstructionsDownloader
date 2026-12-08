# Studstash: branding guide

One product, one surface: the web page. This file is the single source of the names, colours,
type and the few components the page shares. Code references: the CSS variables at the top of
`public/css/main.css`, `src/templates/layout.php`, `public/icons/`, `public/manifest.webmanifest`.

> Studstash is an independent open-source project. It has no relation to the LEGO Group, Nanoblock
> (Kawada), Blocki or any of the sites it can fetch instructions from, and is neither endorsed
> nor supported by them. "LEGO", "Nanoblock", "Blocki" and other brand names are trademarks of
> their owners and only say which brick systems and sources Studstash works with. The icon uses a
> generic toy-brick silhouette and imitates no brand's logo.


How pages behave (structure, navigation, lists, pictures, words, forms) is in [UX.md](UX.md).
## 1. Name

| Where | Name |
| --- | --- |
| Product (titles, docs, UI) | **Studstash** |
| Code name (config, env prefix, identifiers) | `studstash`: `STUDSTASH_*` |
| Repository and image | `PhilippMundhenk/LegoInstructionsDownloader`, `ghcr.io/philippmundhenk/legoinstructionsdownloader` (unchanged, see #1) |

Casing: **Studstash** in prose and titles, `studstash` in identifiers, never "StudStash" or
"STUDSTASH" except in environment variable names. Do not write "Lego Instructions Downloader" in
new text except when naming the repository. Brand names of third parties are written the way
their owners write them and only used to say what Studstash works with.

## 2. Colours

| Token (CSS) | Light | Dark | Used for |
| --- | --- | --- | --- |
| `--primary` | `#2A6FDB` | `#8AB4F8` | brand bar, primary button, selected state |
| `--on-primary` | `#FFFFFF` | `#0B2A5B` | text on primary |
| `--link` | `#1D5BC4` | `#8AB4F8` | links, secondary and link buttons |
| `--bg` | `#F3F4F6` | `#121212` | page background |
| `--card` | `#FFFFFF` | `#1E1E1E` | cards, dialogs |
| `--field` | `#F7F7F7` | `#262626` | inputs, log box |
| `--fg` | `#1A1A1A` | `#EEEEEE` | text |
| `--muted` | `#666666` | `#AAAAAA` | labels, hints, section titles |
| `--line` | `#E3E3E3` | `#333333` | borders |
| `--ok` | `#2E7D32` | `#81C995` | success, available |
| `--warn` | `#8F5600` | `#FDD663` | notices that need attention |
| `--bad` | `#C62828` | `#F28B82` | errors, destructive actions |

Light is the default; dark applies when the user picks it in the theme switch of the menu, or
under `prefers-color-scheme: dark` while the switch is on *System* (the default). The server
renders the choice as `data-theme` on `<html>` from the `theme` cookie, so the first paint has the
right colours. Both sets are defined on `:root`, the dark set is never derived by filters.

The brand bar is `--primary` with `--on-primary` text in light. In dark it is `--card` with `--fg`
text and a 2 px `--primary` line at the bottom: a light-blue bar is too bright at night. The
`theme-color` meta follows the bar (`#2A6FDB` light, `#1E1E1E` dark).

### Contrast (WCAG 2.1 AA)

Text needs 4.5:1, borders and graphical objects 3:1. Measured with the WCAG relative luminance
formula:

| Pair | Light | Dark |
| --- | --- | --- |
| `--fg` on `--bg` / `--card` | 15.8 / 17.4 | 16.2 / 14.4 |
| `--muted` on `--bg` / `--card` / `--field` | 5.2 / 5.7 / 5.4 | 8.1 / 7.2 / 6.5 |
| `--on-primary` on `--primary` | 4.8 | 6.7 |
| `--link` on `--bg` / `--card` | 5.7 / 6.3 | 8.9 / 7.9 |
| `--ok` on `--bg` / `--card` | 4.7 / 5.1 | 9.6 / 8.5 |
| `--warn` on `--bg` / `--card` | 5.5 / 6.0 | 13.4 / 11.9 |
| `--bad` on `--bg` / `--card` | 5.1 / 5.6 | 7.8 / 7.0 |
| `--primary` on `--card` (focus ring, selected border) | 4.8 | 7.9 |

`--line` is decoration only (1.3:1); anything that must be recognised without text (input
borders, focus rings) uses `--primary` or `--muted`. State is never shown by colour alone: it
always comes with a word or a mark.

## 3. Typography

System font stack (`system-ui`), 15 px / 1.5. Section titles 13 px, muted, all caps, 0.04 em
spacing. Set numbers in the body font with tabular figures (`font-variant-numeric: tabular-nums`); no
monospace anywhere, paths and the log included (docs/UX.md, rule 9, #157). Simple mode (children) uses larger text
and targets of at least 48 px.

## 4. Components

Brand bar with icon, name, navigation and the menu (theme, language) · set cards (picture,
brand badge, number with tabular figures, name, instruction thumbnails, three-dot menu) · one filled
primary button per screen, secondary buttons outlined · the three-dot menu on a card · dialogs
(add set, rename, delete confirmation) · the round **+** button (64 px, `--primary`, bottom right) that
opens the add-set dialog · toasts for results · notices on `--card` with a `--warn`
or `--bad` left border · footer with the independence disclaimer and the link to the log.

## 5. Icon

Source: `docs/branding/icon.svg` (64 x 64, solid shapes, no text, no gradients). A white sorting
box with 2 x 2 light-blue compartments, each holding one brick (red `#E53935`, amber `#FFC83D`,
green `#43A047`, blue `#2A6FDB`), stands on an open white instruction booklet, on the primary-blue
rounded square. It says what Studstash is for: your bricks, sorted, with their instructions.
Chosen by Philipp from several variants (#70); the previous "round pieces dropping into a box"
read as a waste bin.

The brick is a generic two-stud silhouette after the `toy-brick` icon of
[Material Design Icons](https://pictogrammers.com/library/mdi/icon/toy-brick/) by Pictogrammers
(Pictogrammers Free License / Apache 2.0). No brand logo or lettering. White on `#2A6FDB` has 4.8:1.

Derived files (`node docs/branding/render-icons.mjs <repo-root>`, needs Playwright and
`CHROME=<chromium>`):

| File | Use |
| --- | --- |
| `public/icons/icon.svg` | favicon and brand mark in the page (same drawing, copy of the source) |
| `public/icons/apple-touch-icon.png` | 180 px, iOS home screen |
| `public/icons/icon-192.png`, `icon-512.png` | web manifest |
| `public/icons/icon-maskable-512.png` | web manifest, full-bleed with the drawing inside the safe zone |
| `docs/branding/social-preview.png` | 1280 x 640, upload in the repository's *Settings, Social preview* (manual step for the owner) |

## 6. Tone

Short sentences, plain words, no exclamation marks. Errors say what to do next ("Set 12345 was not
found. Check the number on the box."). In simple mode no technical terms. Menu paths in italics
in the docs.
