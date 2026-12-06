# 0004. PWA: network first, a saved copy only as fallback

Date: 2026-12-06 · Status: accepted

## Context

Studstash runs on a home server; phones and tablets should be able to install it and keep reading
instructions when the Wi-Fi drops (#33). The pages are rendered by PHP from the data folder, so a
saved page is only a snapshot. An update must never leave the app stuck on old pages or scripts.

## Decision

A service worker (`public/sw.js`) with these rules:

- pages and assets: network first; the last good answer is the fallback when the network fails or
  takes longer than six seconds; assets are saved without their `?v=` and the viewer without its
  `page`, so any version of a URL finds the copy;
- instruction PDFs: cache first, but only those the viewer asked to keep (message `keep`, at most 25);
  a cached PDF is served whole, also to the range requests of pdf.js;
- pictures of sets: network first, at most 400 kept;
- `api.php`, other origins and anything that is not a GET: not touched;
- the version is `Page::appVersion()` (newest change time of the scripts, styles and the worker)
  in the worker's address; a release installs a new worker (`skipWaiting`, `clients.claim`) that
  deletes the old shell cache and the open tabs are told to reload.

No precache list of every page and no background sync: the data is local plain files and changes
need the network.

## Consequences

- Online the app is always current; offline it shows what was seen last.
- Installability and offline need HTTPS or localhost (browser rule); documented in docs/pwa.md.
- The worker is outside `public/js/` and so outside the JS coverage gate; the e2e spec drives it.
