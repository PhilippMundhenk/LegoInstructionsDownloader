// Adding a set by name or picture (#24): words instead of a number search the local catalog; big
// pictures to tap, a year to narrow them down; without a catalog the dialog says what to do.
import { writeFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { test, expect, DATA, API_HEADERS, axe, reloadedBy } from './fixtures.js';
import { SIM_PORT } from '../../playwright.config.js';

async function installCatalog(page) {
  writeFileSync(resolve(DATA, 'config.json'), JSON.stringify({ catalog: { base_url: `http://127.0.0.1:${SIM_PORT}/media/downloads` } }));
  const r = await page.request.post('/api.php?action=catalog_refresh', { form: {}, headers: { ...API_HEADERS, Cookie: 'studstash_mode=advanced' } });
  expect((await r.json()).ok).toBe(true);
}

async function search(page, words) {
  if (!(await page.locator('#add-dialog').isVisible())) await page.locator('#add-open').click();
  await page.locator('#add-number').fill(words);
  await page.locator('#add-submit').click();
}

test('without the catalog the dialog says what to do', async ({ page }) => {
  await page.goto('/');
  await search(page, 'castle');
  await expect(page.locator('#add-error')).toHaveText('Searching by name needs the catalog. Download it on the Catalog page in advanced mode, or type the number on the box.');
  await expect(page.locator('#add-number')).toHaveValue('castle');
  await expect(page.locator('#add-number')).toBeFocused();
});

test('a name shows the sets with pictures; a tap adds the set', async ({ page }) => {
  await installCatalog(page);
  await page.goto('/');
  await search(page, 'Castle');
  const results = page.locator('#add-choices .search-result');
  await expect(page.locator('#add-choices .choices-question')).toHaveText('Is it one of these? Tap your set.');
  await expect(results.locator('strong')).toHaveText(['Old Castle', 'Castle', 'Castle, Yellow']);
  await expect(results.first().locator('span')).toHaveText('#6080-1 · 1984');
  await expect(results.first()).toBeFocused();
  await expect(results.first().locator('img')).toHaveAttribute('src', 'part-image.php?set=6080-1');
  await axe(page, 'search results');
  // the year narrows them down
  await expect(page.locator('#add-choices .search-year option')).toHaveText(['All years', '1984', '1978']);
  await page.locator('#add-choices .search-year').selectOption('1978');
  await expect(results.filter({ visible: true })).toHaveCount(2);
  await page.locator('#add-choices .search-year').selectOption('');
  await expect(results.filter({ visible: true })).toHaveCount(3);
  await reloadedBy(page, () => results.first().click());
  await expect(page.locator('.card[data-id="lego/6080-1"]')).toHaveClass(/is-new/);
});

test('nothing found, and the network fails', async ({ page }) => {
  await installCatalog(page);
  await page.goto('/');
  await search(page, 'spaceship');
  await expect(page.locator('#add-error')).toHaveText('Nothing found for “spaceship”. Try another word or the number on the box.');
  await page.route('**/api.php?action=search_sets**', (route) => route.abort(), { times: 1 });
  await search(page, 'castle');
  await expect(page.locator('#add-error')).toHaveText('Studstash did not answer. Check the connection and try again.');
  // one result: no year to choose
  await search(page, 'old castle');
  await expect(page.locator('#add-choices .search-result')).toHaveCount(1);
  await expect(page.locator('#add-choices .search-year')).toHaveCount(0);
  // a set without a picture
  await search(page, 'og title');
  await expect(page.locator('#add-choices .search-result img')).toHaveCount(0);
});

test.describe('simple mode', () => {
  test.use({ mode: 'simple' });

  test('children search by name too', async ({ page }) => {
    await installCatalog(page);
    await page.goto('/');
    await search(page, 'pug');
    await expect(page.locator('#add-choices .search-result strong')).toHaveText(['Pug']);
  });
});
