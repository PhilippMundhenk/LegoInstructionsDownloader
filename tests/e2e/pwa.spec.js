// The installable app and offline use (#33): the real service worker (public/sw.js) in the real
// browser. Service workers are blocked in the other specs (playwright.config.js); here they are on.
import { test, expect, API_HEADERS } from './fixtures.js';

test.use({ serviceWorkers: 'allow' });

const VIEWER = '/viewer.php?id=lego%2F10001&doc=1';

async function addSet(page, number) {
  const res = await page.request.post('/api.php?action=download', { headers: API_HEADERS, form: { set_id: number } });
  expect((await res.json()).ok).toBe(true);
}

/** Opens the app until its service worker controls the page (the first visit installs it). */
async function controlled(page) {
  await page.goto('/');
  await page.evaluate(() => navigator.serviceWorker.ready);
  await page.reload();
  await page.waitForFunction(() => navigator.serviceWorker.controller !== null);
}

const cacheKeys = (page, name) => page.evaluate(async (n) => (await (await caches.open(n)).keys()).map((r) => new URL(r.url).pathname + new URL(r.url).search), name);
// the shell caches (one per version); the caches of pictures and PDFs are kept across versions
const cacheNames = (page) => page.evaluate(async () => (await caches.keys()).filter((n) => n.startsWith('studstash-shell-')).sort());

test('the manifest makes it installable and the worker is registered with the version of the app', async ({ page }) => {
  const manifest = await (await page.request.get('/manifest.webmanifest')).json();
  expect(manifest).toMatchObject({ name: 'Studstash', start_url: './', scope: './', display: 'standalone', id: './' });
  for (const size of ['192x192', '512x512']) expect(manifest.icons.some((i) => i.sizes === size && i.type === 'image/png')).toBe(true);
  expect(manifest.icons.some((i) => i.purpose === 'maskable')).toBe(true);
  await page.goto('/');
  const version = await page.locator('meta[name="app-version"]').getAttribute('content');
  expect(version).toMatch(/^\d{9,}$/);
  const script = await page.evaluate(async () => (await navigator.serviceWorker.ready).active.scriptURL);
  expect(new URL(script).pathname).toBe('/sw.js');
  expect(new URL(script).search).toBe(`?v=${version}`);
  // the worker is served as a script, and a page of the other sets carries the same version
  expect((await page.request.get('/sw.js')).headers()['content-type']).toContain('javascript');
  await page.goto('/parts.php');
  expect(await page.locator('meta[name="app-version"]').getAttribute('content')).toBe(version);
});

test('pages, pictures and the PDFs that were opened work without a network', async ({ page, context }) => {
  await addSet(page, '10001');
  await controlled(page);
  await expect(page.locator('.card[data-id="lego/10001"] .card-title')).toHaveText('Sample Propeller Plane');
  await expect(page.locator('.card[data-id="lego/10001"] .card-image-link img')).toHaveJSProperty('complete', true);
  // read the booklet: the viewer asks the worker to keep the PDF
  await page.goto(`${VIEWER}&page=2`);
  await expect(page.locator('#viewer-status')).toHaveText('Page 2 of 4');
  await expect(page.locator('#viewer-canvas')).toBeVisible();
  await expect.poll(() => cacheKeys(page, 'studstash-pdfs')).toEqual(['/downloads/sets/lego/10001/6000001.pdf']);
  // only PDFs of this app are kept
  await page.evaluate(() => {
    const worker = navigator.serviceWorker.controller;
    worker.postMessage({ type: 'keep', url: 'https://example.com/other.pdf' });
    worker.postMessage({ type: 'keep', url: '/downloads/notes.txt' });
    worker.postMessage({ type: 'other' });
    worker.postMessage(null);
  });
  await page.goto('/');

  await context.setOffline(true);
  await page.goto('/');
  await expect(page.locator('.card[data-id="lego/10001"] .card-title')).toHaveText('Sample Propeller Plane');
  await expect(page.locator('#status')).toContainText('You are offline');
  expect(await page.locator('.card[data-id="lego/10001"] .card-image-link img').evaluate((img) => img.naturalWidth)).toBeGreaterThan(0);
  // the booklet opens on another page than the one that was saved, and draws from the saved PDF
  await page.goto(`${VIEWER}&page=3`);
  await expect(page.locator('#viewer-status')).toHaveText('Page 3 of 4');
  await expect(page.locator('#viewer-canvas')).toBeVisible();
  await expect(page.locator('#viewer-message')).toBeHidden();
  // a page that was never opened says so, in plain words
  await page.goto('/catalog.php');
  await expect(page.locator('.empty[lang="en"]')).toContainText('You are offline, and this page was not saved.');
  await expect(page.locator('.empty[lang="de"]')).toContainText('Keine Verbindung');
  // changes are not queued: the API is never answered from the worker
  expect(await page.evaluate(() => fetch('api.php?action=health').then(() => 'answered', () => 'failed'))).toBe('failed');
  expect(await page.evaluate(() => fetch('/downloads/sets/lego/10001/6000002.pdf').then(() => 'answered', () => 'failed'))).toBe('failed');

  await context.setOffline(false);
  await page.goto('/catalog.php');
  await expect(page.locator('.page h2, .page h1').first()).toBeVisible();
  await expect(page.locator('.empty[lang="en"]')).toHaveCount(0);
});

test('online, the page is always the current one, never a saved copy', async ({ page, context }) => {
  await addSet(page, '10001');
  await controlled(page);
  await expect(page.locator('.card')).toHaveCount(4);
  await addSet(page, '10002');
  await page.goto('/');
  await expect(page.locator('.card[data-id="lego/10002"]')).toBeVisible();
  await expect(page.locator('.card')).toHaveCount(6);
  // what was seen last is what an offline start shows
  await context.setOffline(true);
  await page.goto('/');
  await expect(page.locator('.card[data-id="lego/10002"]')).toBeVisible();
  await context.setOffline(false);
});

test('a new release installs a new worker and drops the old shell', async ({ page }) => {
  await controlled(page);
  const old = await page.locator('meta[name="app-version"]').getAttribute('content');
  expect(await cacheNames(page)).toEqual([`studstash-shell-${old}`]);
  expect((await cacheKeys(page, `studstash-shell-${old}`)).length).toBeGreaterThan(3);
  await page.evaluate(() => navigator.serviceWorker.register('sw.js?v=next-release', { updateViaCache: 'none' }));
  await expect.poll(() => cacheNames(page)).toEqual(['studstash-shell-next-release']);
  // the page says so, and the new shell is filled again by the next visits
  await expect(page.locator('#status')).toHaveText('Studstash was updated. Reload the page to use the new version.');
  await page.reload();
  await expect.poll(async () => (await cacheKeys(page, 'studstash-shell-next-release')).length).toBeGreaterThan(0);
});

test('the offline notice follows the connection', async ({ page, context }) => {
  await page.goto('/');
  await expect(page.locator('#status')).toHaveText('');
  await context.setOffline(true);
  await expect(page.locator('#status')).toHaveText('You are offline. Pages and instructions you opened before still work.');
  await expect(page.locator('#status')).toHaveClass(/err/);
  await context.setOffline(false);
  await expect(page.locator('#status')).toHaveText('');
});

test('a browser without service workers just works', async ({ page }) => {
  await page.addInitScript(() => {
    delete Navigator.prototype.serviceWorker;
  });
  await page.goto('/');
  expect(await page.evaluate(() => 'serviceWorker' in navigator)).toBe(false);
  await expect(page.locator('.card')).toHaveCount(3);
  await expect(page.locator('#status')).toHaveText('');
});
