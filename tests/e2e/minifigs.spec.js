// Minifigures (#31): from the sets owned and loose ones, with pictures, searchable, lost ones marked.
import { mkdirSync, writeFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { test, expect, readData, DATA, API_HEADERS, axe } from './fixtures.js';
import { SIM_PORT } from '../../playwright.config.js';

async function withFigures(page) {
  writeFileSync(resolve(DATA, 'config.json'), JSON.stringify({ catalog: { base_url: `http://127.0.0.1:${SIM_PORT}/media/downloads` } }));
  const post = (action, form) => page.request.post(`/parts-api.php?action=${action}`, { headers: API_HEADERS, form });
  expect((await (await page.request.post('/api.php?action=catalog_refresh', { headers: API_HEADERS })).json()).result).toBe('updated');
  return post;
}

test('minifigures from sets and loose ones, searched, filtered and marked lost', async ({ page }) => {
  const post = await withFigures(page);
  // none of the sets has figures: a pilot from the catalog and an own figure, both loose
  const pilot = await (await post('fig_add', { catalog: 'fig-000002', quantity: '2', source: 'Gift', date: '2026-08-14' })).json();
  expect(pilot.slug).toBe('sample-pilot-blue');
  await post('fig_add', { name: 'Astronaut', source: 'LEGOLAND' });

  await page.goto('/minifigs.php');
  await expect(page.locator('.count')).toHaveText('3 minifigures, 0 lost');
  const pilotRow = page.locator('.fig-row', { hasText: 'Sample Pilot, Blue' });
  await expect(pilotRow.locator('img')).toHaveJSProperty('complete', true);
  expect(await pilotRow.locator('img').evaluate((img) => img.naturalWidth)).toBeGreaterThan(1);
  await expect(page.locator('.fig-row', { hasText: 'Astronaut' }).locator('.part-img--none')).toHaveCount(1);

  await page.locator('#minifigs-search').fill('astro');
  await expect(page.locator('.fig-row:visible')).toHaveCount(1);
  await page.locator('#minifigs-search').fill('nobody');
  await expect(page.locator('#minifigs-none')).toBeVisible();
  await page.locator('#minifigs-search').fill('');
  await page.locator('#minifigs-source').selectOption('loose');
  await expect(page.locator('.fig-row:visible')).toHaveCount(2);

  await pilotRow.getByRole('button', { name: 'Lost' }).click();
  await expect(page.locator('.count')).toHaveText('3 minifigures, 1 lost');
  await pilotRow.getByRole('spinbutton').fill('2');
  await pilotRow.getByRole('spinbutton').press('Tab');
  await expect(page.locator('.count')).toHaveText('3 minifigures, 2 lost');
  expect(readData('loose-minifigs/sample-pilot-blue/minifig.txt')).toContain('lost: 2\n');
  // the filter stays after the list is fetched again
  await expect(page.locator('.fig-row:visible')).toHaveCount(2);
  await page.locator('#minifigs-source').selectOption('lost');
  await expect(page.locator('.fig-row:visible')).toHaveCount(1);
  await pilotRow.getByRole('button', { name: 'Lost' }).click();
  await expect(page.locator('#minifigs-none')).toBeVisible();
  expect(readData('loose-minifigs/sample-pilot-blue/minifig.txt')).not.toContain('lost:');
});

test('a figure of a set is lost through the set\'s missing parts', async ({ page }) => {
  await withFigures(page);
  // 31099 has no figures; a hand-written parts list gives it one
  writeFileSync(resolve(DATA, 'sets/lego/31099/parts.tsv'), 'part\tcolor\tquantity\tspare\tkind\nfig-000001\t-\t1\t0\tminifig\n');
  await page.goto('/minifigs.php');
  const knight = page.locator('.fig-row', { hasText: 'Sample Knight' });
  await expect(knight.getByRole('link', { name: /^31099/ })).toHaveAttribute('href', 'set.php?id=lego%2F31099');
  await knight.getByRole('button', { name: 'Lost' }).click();
  await expect(knight.locator('.missing-count')).toHaveText('1 lost');
  expect(readData('sets/lego/31099/missing.tsv')).toMatch(/^fig-000001\t-\t1\t0\tminifig\t/m);
  await page.goto('/missing.php');
  await expect(page.locator('.missing-set .part-name')).toHaveText('Sample Knight');
});

test('errors while marking are shown, the server refuses too many', async ({ page }) => {
  const post = await withFigures(page);
  await post('fig_add', { name: 'Astronaut' });
  await page.goto('/minifigs.php');
  await page.route(/action=fig_lost/, (route) => route.fulfill({ status: 400, json: { ok: false, error: 'At most 1 can be lost' } }));
  await page.getByRole('button', { name: 'Lost' }).click();
  await expect(page.locator('#minifigs-status')).toHaveText('Could not save: At most 1 can be lost');
  await page.unroute(/action=fig_lost/);
  await page.route(/action=fig_lost/, (route) => route.abort());
  await page.getByRole('button', { name: 'Lost' }).click();
  await expect(page.locator('#minifigs-status')).toHaveText(/^Network error/);
  const res = await post('fig_lost', { fig: 'astronaut', quantity: '2' });
  expect([res.status(), (await res.json()).error]).toEqual([400, 'At most 1 can be lost']);
  expect((await post('fig_lost', { fig: '../sets', quantity: '1' })).status()).toBe(400);
  expect((await page.request.get('/part-image.php?fig=../x')).status()).toBe(400);
});

test('no minifigures yet', async ({ page }) => {
  await page.goto('/minifigs.php');
  await expect(page.locator('.empty')).toHaveText(/^No minifigures yet/);
});

for (const theme of ['light', 'dark']) {
  test(`minifigures are accessible: ${theme}`, async ({ page }) => {
    const post = await withFigures(page);
    await post('fig_add', { catalog: 'fig-000002', quantity: '2' });
    await post('fig_lost', { fig: 'sample-pilot-blue', quantity: '1' });
    await page.emulateMedia({ colorScheme: theme });
    await page.goto('/minifigs.php');
    await axe(page, `minifigures ${theme}`);
  });
}

test.describe('simple mode', () => {
  test.use({ mode: 'simple' });

  test('shows the figures and what is lost, but nothing to change', async ({ page }) => {
    // the fixture data is written directly: simple mode cannot add or mark anything
    mkdirSync(resolve(DATA, 'loose-minifigs/astronaut'), { recursive: true });
    writeFileSync(resolve(DATA, 'loose-minifigs/astronaut/minifig.txt'), 'name: Astronaut\nquantity: 1\nlost: 1\n');
    await page.goto('/minifigs.php');
    await expect(page.locator('.missing-count')).toHaveText('1 lost');
    await expect(page.getByRole('button', { name: 'Lost' })).toHaveCount(0);
    const res = await page.request.post('/parts-api.php?action=fig_lost', { headers: API_HEADERS, form: { fig: 'astronaut', quantity: '0' } });
    expect([res.status(), (await res.json()).kind]).toEqual([403, 'simple_mode']);
    expect(readData('loose-minifigs/astronaut/minifig.txt')).toContain('lost: 1\n');
  });
});
