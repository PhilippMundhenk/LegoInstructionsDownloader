# Install on a phone and use offline (PWA)

Studstash is an installable web app (a PWA, #33). There is no native Android or iOS app: the
page itself is added to the home screen and opens in its own window, with the icon, and the pages
and instructions you opened before keep working without a network inside your home network.

## Needs HTTPS (a reverse proxy)

Browsers only install apps and run service workers on **HTTPS** or on **`localhost`**. That is a
browser rule, not a Studstash setting.

| Address | Works |
| --- | --- |
| `http://localhost:8080` on the machine that runs Studstash | installable, offline works, screen stays on in the viewer |
| `http://192.168.1.20:8080` (plain http in the home network) | the page works as before; **no install, no offline copies, no screen-on lock** |
| `https://studstash.home.example` (a reverse proxy with a certificate) | everything |

For phones and tablets you therefore need a reverse proxy with a certificate in front of the
container. Keep it inside your home network or behind a VPN: Studstash has no login (see
[SECURITY.md](../SECURITY.md)). Examples (the container listens on port 8080 of the host):

Caddy (with a certificate from your own CA or `tls internal`; Caddy's CA certificate has to be
trusted on the phone):

    studstash.home.example {
        tls internal
        reverse_proxy 127.0.0.1:8080
    }

nginx (certificate files from your own CA or a DNS challenge):

    server {
        listen 443 ssl;
        server_name studstash.home.example;
        ssl_certificate     /etc/ssl/studstash.pem;
        ssl_certificate_key /etc/ssl/studstash.key;
        client_max_body_size 110m;
        location / { proxy_pass http://127.0.0.1:8080; proxy_set_header Host $host; }
    }

Traefik, Nginx Proxy Manager, Synology's reverse proxy and similar tools do the same. Let's Encrypt
certificates need a name that resolves publicly (a DNS challenge works for names that only exist at
home). Studstash works under a sub-path too: all its links are relative.

## Install

- **Android (Chrome):** open the HTTPS address, menu, *Install app* (or *Add to home screen*).
- **iPhone and iPad (Safari):** share button, *Add to Home Screen*.
- **Desktop Chrome and Edge:** the install icon in the address bar.

## What works offline

- The **page you opened last** (the collection, a set, the parts library, ...) with its
  pictures: Studstash asks the network first and only shows its saved copy when the network is
  away or does not answer within six seconds. Online you always see the current page, never an old
  copy.
- **Instructions you opened in the viewer**: the viewer asks the app to keep the PDF (the last 25
  are kept), the viewer itself is saved like any page, and the bundled pdf.js needs nothing from the
  internet. Open a booklet once while online, then read it anywhere in the house.
- A page you never opened shows a short *you are offline* page.
- Changes (adding, renaming, deleting a set, saving a quantity) need the network: the API is never
  answered from a copy, nothing is queued.

## Updates

Every release changes the version in the address of the service worker (`sw.js?v=...`). The browser
installs the new worker, which takes over at once and deletes the old saved pages and files of the
app (the saved PDFs and pictures of your sets stay). Because pages are fetched from the network
first, a new release is never hidden behind old copies; a tab that was open during the update shows
a note to reload it.

Saved copies sit in the browser (cache storage) of each device and can be cleared in the browser's
site settings. They are not part of the data folder or of a backup.

## For developers

`public/sw.js` is the worker, `public/js/pwa.js` registers it, `Page::appVersion()` makes the
version. The Playwright specs block service workers (`playwright.config.js`) so that `page.route()`
keeps working; `tests/e2e/pwa.spec.js` turns them on. The worker is not part of the JavaScript
coverage gate (V8 coverage of a page does not include its worker); its behaviour is tested in the
browser: offline pages, the saved PDF, the offline fallback, never-stale online pages and the
replacement of the old shell on a new version.
