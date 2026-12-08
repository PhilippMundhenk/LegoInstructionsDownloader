# 0007. Part suggestions from a minifigure photo: Brickognize per region, opt-in

Date: 2026-12-08 · Status: accepted

## Context

A loose minifigure (#47, #131) often has a photo, and its parts are tedious to type in. The idea of
#142: identify the parts from the photo and offer them as suggestions, confirmed with one tap.
Everything else in Studstash stays local, so sending a photo anywhere is a decision of its own.
Philipp found that an image search works when the figure is **cut into regions** (hair/headgear,
head, torso with arms, legs, accessory) and each region is searched alone.

What exists (checked 2026-12-08, research in the issue):

- **Brickognize** (brickognize.com, by Piotr Rybak). `POST https://api.brickognize.com/predict/parts/`
  (also `/predict/figs/`, `/predict/sets/`, `/predict/`), `multipart/form-data` with `query_image`
  files, no API key. Answer: `{listing_id, bounding_box, items: [{id, name, img_url,
  external_sites, category, type, score}]}`. The ids and category names are **BrickLink's**; there is
  no colour and no Rebrickable number. 0.1–0.3 s per request; no rate-limit headers and no documented
  limit (a burst of 12 answered 200). Terms: uploads give Brickognize a perpetual, irrevocable licence
  to store them and to train models with them; time and IP address may be logged.
- **Quality**, with public catalog photos of three figures and a synthetic mixed figure: the regions
  were right for torso (4 of 4), legs (4 of 4), head (4 of 4) and hair (1 of 1; a helmet was missed).
  The whole figure was right for the three catalog figures but confidently wrong for the mixed one.
- **Google image search / Lens**: no free API; a link can only open Lens in the user's browser, where
  the user uploads the picture.
- **Mapping BrickLink → Rebrickable**: the numbers agree only for unprinted moulds (`88283`). Printed
  parts differ (`973pb2032c01` / `973c01h01pr3080`); the Rebrickable dumps carry no BrickLink ids.
  Matching by name inside the category found 1 of 8. Rebrickable's API maps exactly:
  `GET /api/v3/lego/parts/?bricklink_id=…`, with the user's own free key (config since #144).

## Decision

- **Off by default**: `photo_parts.enabled: false` in config.json. Advanced mode only (it adds parts).
  The button "Suggest parts from photo" is on a loose figure that has a photo; nothing is sent until
  the user presses "Send"; the panel says which pictures go to brickognize.com and what its terms
  allow.
- **The browser cuts the regions**: an automatic split by the proportions of a minifigure inside the
  figure's outline (found against the background), as boxes the user can move and resize; each region
  can be left out. Only the crops (at most 512 px, JPEG) are sent, never the photo itself.
- **A small proxy**, `parts-api.php?action=photo_suggest`: one crop per request, at most one request
  per `photo_parts.delay_ms` (1000) for the whole installation, `photo_parts.timeout` (20 s). The
  address is `photo_parts.base_url`, so the tests use a simulator.
- **Mapping**: Brickognize's answers are kept only if their BrickLink category fits the region; each
  id becomes a catalog part by the same number, else by Rebrickable's `bricklink_id` lookup (with a
  key; answers cached in `photo-parts/bricklink.tsv`), and is kept only if its Rebrickable category
  fits the region. The colour is the colour the part exists in that is nearest to the crop's average
  colour (any catalog colour when the catalog knows none for it).
- **One tap** adds a suggestion to the figure's parts list (the existing `fig_part_add`).
- **Fallback**: a region without a usable answer (nothing mapped, or a best score below 0.5) shows
  Brickognize's name with "Search the catalog" (the part picker, prefilled) and "Google Lens" (saves
  the crop and opens lens.google.com, where the user can upload it).

## Consequences

- No new dependency and no API key for the recognition. Without a Rebrickable key printed parts stay
  as names to search for; the settings say so.
- Photos stay local unless the user switches the feature on and presses Send; then only the crops
  leave the house, under Brickognize's terms.
- Brickognize is a free service without promises: when it fails, times out or changes its answer,
  the panel says so and the manual parts form still works.
