// What can be built (#22): catalog sets from the parts in the house, options, wanted lists and
// imported MOCs; simple mode only looks.
import { appendFileSync, mkdirSync, writeFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { test, expect, exists, DATA, API_HEADERS, axe } from './fixtures.js';
import { SIM_PORT } from '../../playwright.config.js';

async function withCatalog(page, extra = {}) {
  writeFileSync(resolve(DATA, 'config.json'), JSON.stringify({ catalog: { base_url: `http://127.0.0.1:${SIM_PORT}/media/downloads` }, ...extra }));
  const res = await page.request.post('/api.php?action=catalog_refresh', { headers: API_HEADERS });
  expect((await res.json()).result).toBe('updated');
}

test('sets that can be built, in any colour, with the sets owned, and their wanted lists', async ({ page }) => {
  await withCatalog(page);
  expect(exists('catalog/rebrickable/build/sets.tsv')).toBe(true);
  await page.goto('/build.php?min=0');
  await expect(page.locator('#build-summary')).toContainText('1 sets found among 10.');
  const card = page.locator('.build-card', { hasText: 'Hedgehog Habitat' });
  await expect(card.locator('.build-badge')).toHaveText('2 missing');
  expect(await card.locator('.build-img').evaluate((img) => img.naturalWidth)).toBeGreaterThan(1);
  await card.getByText('What is missing').click();
  await expect(card.locator('.part-row')).toContainText('3001 Brick 2 x 4');
  const csv = await page.request.get(await card.getByRole('link', { name: 'Rebrickable CSV' }).getAttribute('href'));
  expect(await csv.text()).toBe('Part,Color,Quantity\n3001,71,2\n');
  expect(csv.headers()['content-disposition']).toMatch(/studstash-wanted-/);

  await page.getByLabel('Any colour').check();
  await page.getByLabel('Include sets I own').check();
  await page.getByRole('button', { name: 'Search' }).click();
  await expect(page).toHaveURL(/color=any/);
  await expect(page.locator('.build-name .part-num')).toHaveText(['31099-1', '7696-1', '30640-1', '30699-1', '10002-1']);
  await expect(page.locator('.build-card--complete')).toHaveCount(4);
  await page.reload();
  await expect(page.locator('#build-summary')).toContainText('(saved result)');
  await expect(page.locator('.build-sources').first()).toContainText(/^Most parts from .+ ×\d+/);
  await page.goto('/build.php?missing=0&min=0');
  await expect(page.locator('main > .empty')).toHaveText('No set fits. Allow more missing pieces, any colour or smaller sets.');
  expect((await page.request.get('/parts-export.php?format=bricklink&list=build&set=99999-1')).status()).toBe(404);
});

test('real builds only by default, size and sort choices, a brick for a missing picture', async ({ page }) => {
  await withCatalog(page);
  await page.goto('/build.php');
  // the sample catalog's sets are all small: none is a real build by default
  await expect(page.locator('main > .empty')).toHaveText('No set fits. Allow more missing pieces, any colour or smaller sets.');
  await page.getByLabel('Size').selectOption('0');
  await page.getByLabel('Sort').selectOption('name');
  await page.getByLabel('Include books, gear, packs and minifigure packs').check();
  await page.getByRole('button', { name: 'Search' }).click();
  await expect(page).toHaveURL(/min=0&sort=name.*all=1/);
  await expect(page.locator('.build-card')).toHaveCount(1);
  await page.route('**/part-image.php?set=*', (route) => route.fulfill({ status: 404, contentType: 'text/plain', body: 'no picture' }));
  await page.goto('/build.php?min=0&missing=5&color=any&owned=1&sort=size');
  await expect(page.locator('.build-img--none svg')).toHaveCount(5);
  await expect(page.locator('img.build-img')).toHaveCount(0);
});

test('only the parts of the sets with a tag, and substitute parts (#104)', async ({ page }) => {
  await withCatalog(page);
  mkdirSync(resolve(DATA, 'tags'), { recursive: true });
  writeFileSync(resolve(DATA, 'tags/location.txt'), 'name: Location\nmandatory: no\nvalue: Attic\n');
  appendFileSync(resolve(DATA, 'sets/lego/7696/set.txt'), 'tag: location=Attic\n');
  await page.goto('/build.php?min=0&missing=20&color=any&owned=1');
  const complete = await page.locator('.build-card--complete').count();
  await page.getByLabel('Allow substitutes (other moulds, prints, alternates)').check();
  await page.locator('#tag-filter').selectOption('location=Attic');
  await expect(page).toHaveURL(/tag=location%3DAttic/);
  await expect(page).toHaveURL(/subs=1/);
  await expect(page.locator('#tag-filter')).toHaveValue('location=Attic');
  await expect(page.getByLabel('Allow substitutes (other moulds, prints, alternates)')).toBeChecked();
  expect(await page.locator('.build-card--complete').count()).toBeLessThan(complete);
  const link = await page.locator('.build-missing a', { hasText: 'Rebrickable CSV' }).first().getAttribute('href');
  expect(link).toContain('tag=location%3DAttic&subs=1');
  expect((await page.request.get(link)).status()).toBe(200);
});

test('a MOC from a parts list file, its wanted list, and its removal', async ({ page }) => {
  await withCatalog(page);
  await page.goto('/build.php');
  const form = page.locator('form[data-action="moc_import"]');
  await form.locator('input[name="file"]').setInputFiles({ name: 'tower.csv', mimeType: 'text/csv', buffer: Buffer.from('Part,Color,Quantity\n3001,14,3\n3023,1,2\n') });
  await form.getByLabel('Source').fill('A designer');
  await form.getByRole('button', { name: 'Import' }).click();
  const moc = page.locator('.build-moc', { hasText: 'tower' });
  await expect(moc.locator('.build-badge')).toHaveText('1 missing');
  await expect(moc.locator('.loose-meta')).toHaveText('A designer · 5 pieces');
  const xml = await (await page.request.get('/parts-export.php?format=bricklink&list=build&moc=tower')).text();
  expect(xml).toContain('<ITEMID>3001</ITEMID>');
  expect(xml).toContain('<MINQTY>1</MINQTY>');

  await form.locator('input[name="file"]').setInputFiles({ name: 'broken.csv', mimeType: 'text/csv', buffer: Buffer.from('nothing here\n') });
  await page.locator('form[data-action="moc_import"]').getByRole('button', { name: 'Import' }).click();
  await expect(page.locator('form[data-action="moc_import"] .form-status')).toHaveText(/^Could not save: broken\.csv: Not a Rebrickable CSV/);

  page.once('dialog', (dialog) => dialog.accept());
  await moc.getByRole('button', { name: 'Delete' }).click();
  await expect(page.locator('#build-mocs .empty')).toHaveText('No MOCs imported yet.');
  expect(exists('mocs/tower.tsv')).toBe(false);
});

// the MOCs from Rebrickable (#144) against the simulated API; the queue worker fetches them
const rebrickable = (key) => ({ rebrickable: { api_key: key, base_url: `http://127.0.0.1:${SIM_PORT}` }, http: { delay_ms: 0 } });

test('alternate builds from Rebrickable: built from the parts of an owned set, no parts comparison, a link (#178)', async ({ page }) => {
  await withCatalog(page, rebrickable('sim-key'));
  await page.goto('/build.php?min=0&missing=5');
  await expect(async () => {
    await page.reload();
    await expect(page.locator('#rebrickable-summary')).toHaveText('4 designs found.', { timeout: 1000 });
  }).toPass({ timeout: 45000 });
  await expect(page.locator('#rebrickable-progress')).toHaveCount(0);
  // the page says in plain words what it can and cannot tell
  await expect(page.locator('#rebrickable-explain')).toContainText('does not know their exact parts');
  const moc = page.locator('.build-card--moc', { hasText: 'Yellow Racer' });
  await expect(moc.locator('.build-facts')).toHaveText('by Another Builder · 2021 · 9 pieces');
  await expect(moc.locator('.build-badge')).toHaveText(/^(Buildable: the set is complete|Not yet: the set has missing parts)$/);
  await expect(moc.locator('.build-sources')).toContainText('Built from the parts of 31099-1');
  await expect(moc.locator('.build-img--none')).toHaveCount(1);
  await expect(moc.locator('img')).toHaveCount(0);
  await expect(moc.getByText('What is missing')).toHaveCount(0);
  await expect(moc.getByRole('link', { name: 'Open on Rebrickable' })).toHaveAttribute('href', 'https://rebrickable.com/mocs/MOC-1002/');
  await expect(page.locator('#build-rebrickable .catalog-credit')).toContainText('MOC data from Rebrickable');
  expect(exists('mocs/rebrickable/alternates/31099-1.tsv')).toBe(true);
  expect(exists('mocs/rebrickable/parts')).toBe(false);
});

test('a key Rebrickable refuses is named; without a key the page says how to get one', async ({ page }) => {
  await withCatalog(page);
  await page.goto('/build.php');
  await expect(page.locator('#build-rebrickable')).toContainText('With your own free Rebrickable API key');
  writeFileSync(resolve(DATA, 'config.json'), JSON.stringify({ catalog: { base_url: `http://127.0.0.1:${SIM_PORT}/media/downloads` }, ...rebrickable('wrong-key') }));
  await expect(async () => {
    await page.goto('/build.php');
    await expect(page.locator('#rebrickable-error')).toHaveText('Rebrickable refused the API key. Check it in the settings.', { timeout: 1000 });
  }).toPass({ timeout: 45000 });
});

test('the API key is typed once and never shown again', async ({ page }) => {
  await page.goto('/settings.php');
  const field = page.locator('#setting-rebrickable-api_key');
  await expect(field).toHaveAttribute('type', 'password');
  await field.fill('abcd1234efgh5678');
  await field.press('Tab');
  await expect(page.locator('#setting-rebrickable-api_key-saved')).toHaveText('A key is saved (ends in 5678). Type a new one to replace it.');
  await expect(field).toHaveValue('');
  for (const url of ['/settings.php', '/status.php', '/build.php']) {
    await page.goto(url);
    expect(await page.content()).not.toContain('abcd1234efgh5678');
  }
});

test('without a catalog there is nothing to compare', async ({ page }) => {
  await page.goto('/build.php');
  await expect(page.locator('main > .empty')).toContainText('Parts lists come from the local catalog.');
});

test.describe('simple mode', () => {
  test.use({ mode: 'simple' });

  test('shows what can be built, imports and deletes nothing', async ({ page }) => {
    await page.context().addCookies([{ name: 'studstash_mode', value: 'advanced', url: 'http://127.0.0.1:8864/' }]);
    await withCatalog(page);
    await page.context().clearCookies();
    await page.goto('/build.php?min=0');
    await expect(page.locator('.build-card')).toHaveCount(1);
    await expect(page.locator('form[data-action]')).toHaveCount(0);
    const res = await page.request.post('/parts-api.php?action=moc_delete', { headers: API_HEADERS, form: { moc: 'x' } });
    expect([res.status(), (await res.json()).kind]).toEqual([403, 'simple_mode']);
  });
});

for (const theme of ['light', 'dark']) {
  test(`build page is accessible: ${theme}`, async ({ page }) => {
    await withCatalog(page);
    await page.emulateMedia({ colorScheme: theme });
    await page.goto('/build.php?missing=5&color=any&min=0');
    await page.locator('.build-missing summary').first().click();
    await axe(page, `build ${theme}`);
  });
}
