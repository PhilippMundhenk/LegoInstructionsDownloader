// The health check stays green while the parts page loads many part pictures from a slow CDN
// (#118): the simulator's pictures below /slow/ take 1.5 s each, many are asked for at once, and
// the health check is timed meanwhile. The times are printed for the pull request.
import { readFileSync, writeFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { test, expect, DATA, API_HEADERS } from './fixtures.js';
import { SIM_PORT } from '../../playwright.config.js';

test.setTimeout(120000);

test('health answers fast while 40 part pictures are fetched from a slow CDN', async ({ page }) => {
  writeFileSync(resolve(DATA, 'config.json'), JSON.stringify({ catalog: { base_url: `http://127.0.0.1:${SIM_PORT}/slow/media/downloads` } }));
  const refresh = await page.request.post('/api.php?action=catalog_refresh', { headers: API_HEADERS });
  expect((await refresh.json()).ok).toBe(true);
  // every part in every colour of the synthetic catalog, twice
  const rows = readFileSync(resolve(import.meta.dirname, '../../tools/source-sim/rebrickable/inventory_parts.csv'), 'utf8').trim().split('\n').slice(1);
  const pairs = [...new Set(rows.map((r) => r.split(',').slice(1, 3).join(',')))].map((p) => p.split(','));
  const urls = [...pairs, ...pairs].slice(0, 40).map(([part, color]) => `/part-image.php?part=${part}&color=${color}`);
  const pictures = urls.map((u) => page.request.get(u, { timeout: 110000 }));
  const times = [];
  for (let i = 0; i < 6; i += 1) {
    await new Promise((r) => setTimeout(r, 400));
    const start = Date.now();
    const health = await page.request.get('/api.php?action=health', { timeout: 60000 });
    times.push(Date.now() - start);
    expect(health.status()).toBe(200);
  }
  const statuses = await Promise.all(pictures.map(async (p) => (await p).status()));
  console.log(`#118 health check during ${urls.length} slow picture requests: ${times.join(', ')} ms; pictures: ${statuses.filter((s) => s === 200).length} served, ${statuses.filter((s) => s === 503).length} busy (503)`);
  expect(Math.max(...times), 'the health check never waits for the pictures').toBeLessThan(1000);
  // a picture, none in the catalog (404), or busy (503): never a hung or failed worker
  expect(statuses.every((s) => [200, 404, 503].includes(s))).toBe(true);
});

test('pages answer fast while 40 part pictures are fetched from a slow CDN (#122)', async ({ page }) => {
  writeFileSync(resolve(DATA, 'config.json'), JSON.stringify({ catalog: { base_url: `http://127.0.0.1:${SIM_PORT}/slow/media/downloads` } }));
  const refresh = await page.request.post('/api.php?action=catalog_refresh', { headers: API_HEADERS });
  expect((await refresh.json()).ok).toBe(true);
  const rows = readFileSync(resolve(import.meta.dirname, '../../tools/source-sim/rebrickable/inventory_parts.csv'), 'utf8').trim().split('\n').slice(1);
  const pairs = [...new Set(rows.map((r) => r.split(',').slice(1, 3).join(',')))].map((p) => p.split(','));
  // the empty loose parts page on its own first
  const quiet = [];
  for (let i = 0; i < 3; i += 1) {
    const start = Date.now();
    expect((await page.request.get('/loose.php')).status()).toBe(200);
    quiet.push(Date.now() - start);
  }
  // then while the parts page's pictures load
  const urls = [...pairs, ...pairs].slice(0, 40).map(([part, color]) => `/part-image.php?part=${part}&color=${color}&n=${Math.random()}`);
  const pictures = urls.map((u) => page.request.get(u, { timeout: 110000 }));
  const busy = [];
  for (let i = 0; i < 6; i += 1) {
    await new Promise((r) => setTimeout(r, 400));
    const start = Date.now();
    expect((await page.request.get('/loose.php', { timeout: 60000 })).status()).toBe(200);
    busy.push(Date.now() - start);
  }
  await Promise.all(pictures);
  console.log(`#122 empty loose parts page: ${quiet.join(', ')} ms alone; ${busy.join(', ')} ms during ${urls.length} slow picture requests`);
  expect(Math.max(...busy), 'pages never wait for the pictures').toBeLessThan(1500);
});
