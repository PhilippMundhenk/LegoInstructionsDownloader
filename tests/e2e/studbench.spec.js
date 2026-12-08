// Studbench by URL (#197, ADR 0008): the read-only parts export and the MOC import for an allowed
// origin, with the real PHP endpoints. Requests carry an Origin header as a page on another port would.
import { writeFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { test, expect, readData, exists, log, DATA, API_HEADERS } from './fixtures.js';
import { SIM_PORT } from '../../playwright.config.js';

const BENCH = 'http://192.168.1.20:8080';
const TOKEN = 'bench-token-4711';

function configure(integrations) {
  writeFileSync(resolve(DATA, 'config.json'), JSON.stringify({ catalog: { base_url: `http://127.0.0.1:${SIM_PORT}/media/downloads` }, integrations }));
}

async function withCatalog(page, integrations) {
  configure(integrations);
  const res = await page.request.post('/api.php?action=catalog_refresh', { headers: API_HEADERS });
  expect((await res.json()).result).toBe('updated');
}

const csv = (rows) => ({ name: 'tower.csv', mimeType: 'text/csv', buffer: Buffer.from(rows) });

test('off by default: no CORS and a foreign page is refused', async ({ page }) => {
  await withCatalog(page, {});
  const same = await page.request.get('/parts-export.php?format=json');
  expect(same.status()).toBe(200);
  expect(same.headers()['access-control-allow-origin']).toBeUndefined();
  const foreign = await page.request.get('/parts-export.php?format=json', { headers: { Origin: BENCH } });
  expect(foreign.status()).toBe(403);
  expect((await foreign.json()).kind).toBe('origin_denied');
  expect(foreign.headers()['access-control-allow-origin']).toBeUndefined();
  const pre = await page.request.fetch('/parts-api.php?action=moc_import', { method: 'OPTIONS', headers: { Origin: BENCH } });
  expect(pre.status()).toBe(403);
});

test('an allowed origin reads the parts as JSON, and only from the export', async ({ page }) => {
  await withCatalog(page, { studbench_origins: [BENCH], studbench_token: TOKEN });
  const res = await page.request.get('/parts-export.php?format=json', { headers: { Origin: BENCH } });
  expect(res.status()).toBe(200);
  expect(res.headers()['access-control-allow-origin']).toBe(BENCH);
  expect(res.headers()['vary']).toContain('Origin');
  const body = await res.json();
  expect(body.ok).toBe(true);
  expect(body.parts[0]).toEqual({ part: '3001', color: '0', quantity: 4, missing: 0 });
  // plain CSV and XML work for it too
  expect((await page.request.get('/parts-export.php?format=rebrickable', { headers: { Origin: BENCH } })).headers()['access-control-allow-origin']).toBe(BENCH);
  // the exact origin only
  for (const origin of ['http://192.168.1.20:8081', 'https://192.168.1.20:8080', 'http://192.168.1.20', 'null']) {
    const no = await page.request.get('/parts-export.php?format=json', { headers: { Origin: origin } });
    expect([origin, no.status()]).toEqual([origin, 403]);
    expect(no.headers()['access-control-allow-origin']).toBeUndefined();
  }
  const pre = await page.request.fetch('/parts-export.php?format=json', { method: 'OPTIONS', headers: { Origin: BENCH, 'Access-Control-Request-Method': 'GET' } });
  expect(pre.status()).toBe(204);
  expect(pre.headers()['access-control-allow-origin']).toBe(BENCH);
  // no other endpoint is open: the library, the settings, the other actions
  for (const url of ['/api.php?action=list', '/settings-api.php?action=set', '/parts-api.php?action=lot_create']) {
    const other = await page.request.post(url, { headers: { ...API_HEADERS, Origin: BENCH } });
    expect(other.headers()['access-control-allow-origin'], url).toBeUndefined();
    expect(other.status(), url).toBeGreaterThanOrEqual(400);
  }
});

test('imports a MOC parts list with the token, even in simple mode', async ({ page }) => {
  await withCatalog(page, { studbench_origins: [BENCH], studbench_token: TOKEN });
  const headers = { ...API_HEADERS, Origin: BENCH };
  const pre = await page.request.fetch('/parts-api.php?action=moc_import', { method: 'OPTIONS', headers: { Origin: BENCH, 'Access-Control-Request-Method': 'POST', 'Access-Control-Request-Headers': 'x-studstash,x-studstash-token' } });
  expect(pre.status()).toBe(204);
  expect(pre.headers()['access-control-allow-headers']).toContain('X-Studstash-Token');
  const form = (rows) => ({ name: 'Tower', source: 'Studbench', file: csv(rows) });
  // no token, wrong token: refused as in simple mode, and the page can read why
  for (const extra of [{}, { 'X-Studstash-Token': 'wrong' }]) {
    const no = await page.request.post('/parts-api.php?action=moc_import', { headers: { ...headers, ...extra }, multipart: form('Part,Color,Quantity\n3001,0,2\n') });
    expect(no.status()).toBe(403);
    expect((await no.json()).kind).toBe('simple_mode');
    expect(no.headers()['access-control-allow-origin']).toBe(BENCH);
  }
  expect(exists('mocs/tower.tsv')).toBe(false);
  // another origin with the right token: refused
  const evil = await page.request.post('/parts-api.php?action=moc_import', { headers: { ...API_HEADERS, Origin: 'http://evil.lan', 'X-Studstash-Token': TOKEN }, multipart: form('Part,Color,Quantity\n3001,0,2\n') });
  expect(evil.status()).toBe(403);
  expect(evil.headers()['access-control-allow-origin']).toBeUndefined();
  // a file that is no parts list
  const bad = await page.request.post('/parts-api.php?action=moc_import', { headers: { ...headers, 'X-Studstash-Token': TOKEN }, multipart: form('nonsense') });
  expect(bad.status()).toBe(400);
  // the real import
  const ok = await page.request.post('/parts-api.php?action=moc_import', { headers: { ...headers, 'X-Studstash-Token': TOKEN }, multipart: form('Part,Color,Quantity\n3001,0,2\n3023,1,4\n') });
  expect(ok.status()).toBe(200);
  expect(await ok.json()).toEqual({ ok: true, slug: 'tower' });
  expect(ok.headers()['access-control-allow-origin']).toBe(BENCH);
  expect(readData('mocs/tower.tsv')).toContain('3023');
  // the token is a secret: not in the log, not in the settings page
  expect(log()).not.toContain(TOKEN);
  await page.goto('/settings.php');
  await expect(page.locator('#setting-integrations-studbench_token-saved')).toContainText('4711');
  expect(await page.content()).not.toContain(TOKEN);
});
