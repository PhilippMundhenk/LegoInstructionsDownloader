// Storage bins (#45): the suggested sorting scheme, the user's bins, find a part and the bin per
// part on a set's page; simple mode only looks.
import { writeFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { test, expect, readData, exists, DATA, API_HEADERS, axe } from './fixtures.js';
import { SIM_PORT } from '../../playwright.config.js';

async function withCatalog(page) {
  writeFileSync(resolve(DATA, 'config.json'), JSON.stringify({ catalog: { base_url: `http://127.0.0.1:${SIM_PORT}/media/downloads` } }));
  const res = await page.request.post('/api.php?action=catalog_refresh', { headers: API_HEADERS });
  expect((await res.json()).result).toBe('updated');
}

const card = (page, name) => page.locator('.bin-card', { has: page.getByRole('heading', { name, exact: true }) });

test('suggested bins, own bins, find a part and the set page', async ({ page }) => {
  await withCatalog(page);
  await page.goto('/bins.php');
  await expect(page.locator('.bins-suggestion')).toContainText('17 pieces in 4 different parts: a small collection. Sort by colour into 3 bins');
  await expect(page.locator('.bins-suggested .bin-name')).toHaveText(['Blue', 'Black', 'Everything else']);
  // the rules only say the bin's own name: not repeated, and the columns line up row by row (#129)
  await expect(page.locator('.bins-suggested .bin-rules')).toHaveText(['', '', '']);
  const xs = await page.locator('.bins-suggested li').evaluateAll((rows) => rows.map((r) => [...r.children].map((c) => Math.round(c.getBoundingClientRect().x))));
  expect(new Set(xs.map((x) => x.join(','))).size).toBe(1);
  await page.getByRole('button', { name: 'Create these bins' }).click();
  await expect(page.locator('.bin-card h4')).toHaveText(['Black', 'Blue', 'Everything else']);
  expect(readData('bins/blue.txt')).toContain('color: 1\n');
  await expect(page.getByRole('button', { name: 'Add the bins I do not have yet' })).toBeVisible();

  // find a part: nothing shows until something is typed
  await expect(page.locator('#bins-find-list .part-row:visible')).toHaveCount(0);
  await page.locator('#bins-find').fill('plate 1 x 2');
  await expect(page.locator('#bins-find-list .part-row:visible .part-bin')).toHaveText(['Bin: Blue', 'Bin: Everything else', 'Bin: Blue']); // 3024 matches too: its number holds the 2
  await page.locator('#bins-find').fill('nothing like it');
  await expect(page.locator('#bins-find-none')).toBeVisible();

  // an own bin for the 1 x 1 plates
  const create = page.locator('form[data-action="bin_create"]');
  await create.getByLabel('Name').fill('Small plates');
  await create.getByLabel('Location').fill('Drawer 1');
  await create.getByRole('button', { name: 'Create bin' }).click();
  const small = card(page, 'Small plates');
  await expect(small).toContainText('Drawer 1');
  await small.locator('form[data-action="bin_rule_add"] input[name="part"]').fill('3024');
  await small.getByRole('button', { name: 'Add' }).click();
  await expect(card(page, 'Small plates').locator('.correction > span')).toHaveText(['3024 Plate 1 x 1']);
  await page.locator('#bins-find').fill('3024');
  await expect(page.locator('#bins-find-list .part-row:visible .part-bin')).toHaveText('Bin: Small plates · Drawer 1');
  await expect(card(page, 'Small plates').locator('.loose-meta')).toHaveText('Drawer 1 · 2 pieces');

  await card(page, 'Small plates').getByRole('button', { name: 'Remove' }).click();
  await expect(card(page, 'Small plates').locator('.correction')).toHaveCount(0);
  const update = card(page, 'Small plates').locator('form[data-action="bin_update"]');
  await update.getByLabel('Name').fill('Tiny plates');
  await update.getByRole('button', { name: 'Save' }).click();
  await expect(card(page, 'Tiny plates')).toBeVisible();
  page.once('dialog', (dialog) => dialog.accept());
  await card(page, 'Tiny plates').getByRole('button', { name: 'Delete' }).click();
  await expect(page.locator('.bin-card h4')).toHaveText(['Black', 'Blue', 'Everything else']);
  expect(exists('bins/small-plates.txt')).toBe(false);

  await page.goto('/set.php?id=lego/31099');
  await expect(page.locator('.part-row', { hasText: '3023' }).locator('.part-bin')).toHaveText('Bin: Blue');
});

test('errors are shown and nonsense is refused', async ({ page }) => {
  await withCatalog(page);
  await page.goto('/bins.php');
  await page.route(/action=bin_create/, (route) => route.fulfill({ status: 400, json: { ok: false, error: 'Could not write the bin' } }));
  const create = page.locator('form[data-action="bin_create"]');
  await create.getByLabel('Name').fill('Red');
  await create.getByRole('button', { name: 'Create bin' }).click();
  await expect(create.locator('.form-status')).toHaveText('Could not save: Could not write the bin');
  const post = (action, form) => page.request.post(`/parts-api.php?action=${action}`, { headers: API_HEADERS, form });
  await post('bin_create', { name: 'Red' });
  const bad = await post('bin_rule_add', { bin: 'red', category: 'bricks' });
  expect([bad.status(), (await bad.json()).error]).toEqual([400, 'Invalid part, category or colour']);
  expect((await post('bin_delete', { bin: '../config' })).status()).toBe(400);
  expect((await page.request.post('/parts-api.php?action=bin_create', { form: { name: 'x' } })).status()).toBe(403);
});

test('without a catalog there is nothing to sort', async ({ page }) => {
  await page.goto('/bins.php');
  await expect(page.locator('.empty')).toContainText('Parts lists come from the local catalog.');
});

test.describe('simple mode', () => {
  test.use({ mode: 'simple' });

  test('shows the bins and finds parts, but changes nothing', async ({ page }) => {
    // the catalog is fetched in advanced mode, then the browser is back in simple mode
    await page.context().addCookies([{ name: 'studstash_mode', value: 'advanced', url: 'http://127.0.0.1:8864/' }]);
    await withCatalog(page);
    await page.context().clearCookies();
    const res = await page.request.post('/parts-api.php?action=bins_apply', { headers: API_HEADERS });
    expect([res.status(), (await res.json()).kind]).toEqual([403, 'simple_mode']);
    expect(exists('bins')).toBe(false);
    await page.goto('/bins.php');
    await expect(page.locator('.bins-suggested li')).toHaveCount(3);
    await expect(page.getByRole('button', { name: 'Create these bins' })).toHaveCount(0);
    await expect(page.locator('form[data-action]')).toHaveCount(0);
    await page.locator('#bins-find').fill('3001');
    await expect(page.locator('#bins-find-list .part-row:visible .part-bin')).toHaveText(['No bin yet', 'No bin yet']);
  });
});

test.describe('simple mode cards', () => {
  test.use({ mode: 'simple' });

  test('a bin does not repeat its name as a rule, a grown-up still sees the rules', async ({ page }) => {
    await page.context().addCookies([{ name: 'studstash_mode', value: 'advanced', url: 'http://127.0.0.1:8864/' }]);
    await withCatalog(page);
    await page.request.post('/parts-api.php?action=bins_apply', { headers: API_HEADERS });
    await page.goto('/bins.php');
    await expect(page.locator('.bin-card .corrections-list')).toHaveCount(3);
    await page.context().clearCookies();
    await page.goto('/bins.php');
    await expect(page.locator('.bin-card')).toHaveCount(3);
    await expect(page.locator('.bin-card .corrections-list')).toHaveCount(0);
  });
});

for (const theme of ['light', 'dark']) {
  test(`bins are accessible: ${theme}`, async ({ page }) => {
    await withCatalog(page);
    await page.request.post('/parts-api.php?action=bins_apply', { headers: API_HEADERS });
    await page.emulateMedia({ colorScheme: theme });
    await page.goto('/bins.php');
    await page.locator('#bins-find').fill('plate');
    await axe(page, `bins ${theme}`);
  });
}
