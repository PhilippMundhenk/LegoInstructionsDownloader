# 0008. Studbench by URL: CORS on two endpoints for exact origins, a token for the import

Date: 2026-12-08 · Status: accepted

## Context

Studbench (the sister project) runs on another origin, usually another port or host on the home network, over
plain `http`. It should read the owned parts and send the parts list of a MOC without exchanging files (#197).
A browser only lets a page read an answer from another origin when the server sends CORS headers, and it sends
a preflight (`OPTIONS`) first for a request with custom headers. Everything else in Studstash must stay closed
to other origins, and Studstash must never fetch anything for this: it only answers its own data to the user's own app.

## Decision

- `integrations.studbench_origins` in config.json (env `STUDSTASH_INTEGRATIONS_STUDBENCH_ORIGINS`, comma-separated)
  lists allowed origins. Empty means off, the default. Origins are compared exactly (scheme, host, port, lower case):
  no wildcards, no sub-domains, no `null`. Plain `http` is allowed because the LAN has no certificates.
- Exactly two endpoints answer an allowed origin with CORS headers (`Access-Control-Allow-Origin` of that one origin,
  `Vary: Origin`, no credentials) and handle the preflight:
  - `GET parts-export.php`, read-only: CSV, XML and the new `format=json` (part, colour, quantity, missing; `tag=` filter);
  - `POST parts-api.php?action=moc_import`, the existing MOC import (new imported MOC).
- A cross-origin request from an origin that is not allowed is refused with 403 `origin_denied` and no CORS headers.
- The import needs the secret `integrations.studbench_token`, sent as `X-Studstash-Token`. A browser sends no cookie
  across origins, so Studstash cannot know the mode of the person using Studbench: the request counts as simple mode
  and is refused (403 `simple_mode`, with CORS headers so Studbench can show the reason) unless the token matches
  (constant-time compare). Without a token set, nothing can be imported this way. Same-origin use is unchanged
  (advanced mode as before).
- The token is in `Secrets::KEYS`: shown only as its last four characters, never logged, not in backups or on the status page.

## Consequences

- Connecting Studbench takes two settings: its address here, and the same token in both apps.
- Anyone on the LAN who knows the token can import a MOC; the export of the parts list is readable for
  a page of an allowed origin only in a browser (CORS does not stop a script outside a browser), as the web UI is on the LAN anyway.
- Tests: allowed and denied origin, preflight, simple mode, missing and wrong token, no CORS elsewhere, secrecy.
