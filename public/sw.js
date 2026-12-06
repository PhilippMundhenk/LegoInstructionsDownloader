// Studstash service worker (#33): the app and the instructions that were opened keep working
// without a network inside the home network. It is registered by js/pwa.js as sw.js?v=<version of
// the app>; a new release changes the version, which installs a new worker that takes over at once
// and drops the old shell cache.
//
// Strategy, so that an app that is online is never stale:
//  - pages and assets (the shell): network first, a copy of the last good answer is the fallback
//    when the network fails or is slow; nothing is served from the cache while the network works;
//  - instruction PDFs: cached when the viewer opens them (message "keep"), served from the cache
//    first (a PDF does not change); pictures of sets: network first, kept for offline;
//  - api.php and anything that is not a GET: never touched.
'use strict';

const VERSION = new URL(self.location.href).searchParams.get('v') || '0';
const SHELL = 'studstash-shell-' + VERSION;
const FILES = 'studstash-files';
const PDFS = 'studstash-pdfs';
const MAX_FILES = 400;
const MAX_PDFS = 25;
// how long a page may take before the saved copy is shown instead (a server that is switched off)
const SLOW_MS = 6000;
// the shell that is saved at install, so the collection opens offline right after installing
const PRECACHE = ['./', 'offline.html', 'manifest.webmanifest', 'css/main.css', 'js/chrome.js', 'js/app.js', 'icons/icon.svg', 'icons/icon-192.png'];
// files of the sets (pdf and pictures): everything with these endings outside the app's own folders
const USER_FILE = /\.(pdf|jpe?g|png|webp|gif)$/i;
const OWN_FOLDERS = /\/(icons|vendor)\//;

self.addEventListener('install', (event) => {
  event.waitUntil((async () => {
    const cache = await caches.open(SHELL);
    // a file that cannot be fetched now (a page that is not there yet) must not stop the install
    await Promise.allSettled(PRECACHE.map((url) => cache.add(url)));
    await self.skipWaiting();
  })());
});

self.addEventListener('activate', (event) => {
  event.waitUntil((async () => {
    for (const name of await caches.keys()) {
      if (name.startsWith('studstash-shell-') && name !== SHELL) await caches.delete(name);
    }
    await self.clients.claim();
  })());
});

/** The key a page or file is saved under: assets without their ?v=, the viewer without its page. */
function keyFor(url) {
  const key = new URL(url);
  if (/\.(css|js|mjs|webmanifest)$/.test(key.pathname)) key.search = '';
  else if (key.pathname.endsWith('/viewer.php')) key.searchParams.delete('page');
  return key.href;
}

async function save(name, max, request, response) {
  const cache = await caches.open(name);
  await cache.put(keyFor(request.url), response);
  const keys = await cache.keys();
  // the oldest go first
  for (const old of keys.slice(0, Math.max(0, keys.length - max))) await cache.delete(old);
}

/** Network first; the saved copy when the network fails or takes longer than SLOW_MS. */
async function networkFirst(event, name, max) {
  const request = event.request;
  const saved = () => caches.match(keyFor(request.url));
  let timer = 0;
  const slow = new Promise((resolve) => {
    timer = setTimeout(() => resolve(saved()), SLOW_MS);
  });
  const network = fetch(request).then((answer) => {
    clearTimeout(timer);
    // only complete answers are kept (not a 206 part of a file, not an error page)
    if (answer.status === 200) event.waitUntil(save(name, max, request, answer.clone()).catch(() => {}));
    return answer;
  }, async () => {
    clearTimeout(timer);
    const copy = await saved();
    if (copy) return copy;
    return (request.mode === 'navigate' && await caches.match('offline.html')) || Response.error();
  });
  // a slow network with a saved copy shows the copy; without one the network is waited for
  return (await Promise.race([network, slow])) || network;
}

self.addEventListener('fetch', (event) => {
  const request = event.request;
  const url = new URL(request.url);
  if (request.method !== 'GET' || url.origin !== self.location.origin || url.pathname.endsWith('/api.php')) return;
  if (USER_FILE.test(url.pathname) && !OWN_FOLDERS.test(url.pathname)) {
    if (/\.pdf$/i.test(url.pathname)) {
      // a PDF that was opened before comes from the cache, whole, whatever range was asked for
      event.respondWith(caches.match(keyFor(request.url)).then((copy) => copy || fetch(request)));
    } else {
      event.respondWith(networkFirst(event, FILES, MAX_FILES));
    }
    return;
  }
  event.respondWith(networkFirst(event, SHELL, Infinity));
});

// the viewer asks to keep the PDF it opened: fetched whole once, for reading offline later
self.addEventListener('message', (event) => {
  const data = event.data || {};
  if (data.type !== 'keep' || typeof data.url !== 'string') return;
  const url = new URL(data.url, self.location.href);
  if (url.origin !== self.location.origin || !/\.pdf$/i.test(url.pathname)) return;
  event.waitUntil((async () => {
    if (await caches.match(keyFor(url.href), { cacheName: PDFS })) return;
    const response = await fetch(url.href);
    if (response.ok && response.status === 200) await save(PDFS, MAX_PDFS, new Request(url.href), response);
  })().catch(() => {}));
});
