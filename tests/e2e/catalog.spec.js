// The catalog page: download the Rebrickable dumps from the simulator, fill the sets, failures.
import { writeFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { test, expect, readData, DATA, axe } from './fixtures.js';
import { SIM_PORT } from '../../playwright.config.js';

const SIM = `http://127.0.0.1:${SIM_PORT}`;

// config.json in the data folder points the catalog at the simulator (a test can break it)
function catalogFrom(path) {
  writeFileSync(resolve(DATA, 'config.json'), JSON.stringify({ catalog: { base_url: SIM + path } }));
}

const status = (page) => page.locator('#catalog-status');
const fact = (page, field) => page.locator(`[data-field="${field}"]`);

test('downloads the catalog and fills in the sets', async ({ page }) => {
  catalogFrom('/media/downloads');
  await page.goto('/');
  await page.getByRole('link', { name: 'Catalog' }).click();
  await expect(page).toHaveTitle('Catalog · Studstash');
  await expect(fact(page, 'downloaded')).toHaveText('Not downloaded yet');
  await expect(page.locator('main').getByRole('link', { name: 'Rebrickable' })).toHaveAttribute('href', 'https://rebrickable.com/downloads/');
  await page.getByRole('button', { name: 'Download catalog' }).click();
  await expect(status(page)).toHaveText('Catalog updated. Details filled in for 4 sets.', { timeout: 20000 });
  await expect(status(page)).toHaveClass(/ok/);
  await expect(fact(page, 'sets')).toHaveText('11');
  await expect(fact(page, 'inventory_parts')).toHaveText('32');
  await expect(fact(page, 'downloaded')).toHaveText(/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/);
  // names from lego.com, name.txt or a person stay; year, theme and pieces are filled in
  const pug = readData('sets/lego/30640/set.txt');
  expect(pug).toContain('name: Cute Pug\n');
  expect(pug).toContain('year: 2018\n');
  expect(pug).toContain('theme: Sample Town\n');
  expect(pug).toContain('pieces: 40\n');
  expect(readData('sets/lego/31099/set.txt')).toContain('name: Propellerflugzeug\n');
  expect(readData('sets/lego/7696/set.txt')).toContain('catalog: 7696-1\n');

  await page.getByRole('button', { name: 'Download catalog' }).click();
  await expect(status(page)).toHaveText('The catalog is up to date.');
  await page.reload();
  await expect(page.getByRole('button', { name: 'Update catalog' })).toBeEnabled();
});

test('a broken download keeps the page usable and says why', async ({ page }) => {
  catalogFrom('/corrupt/media/downloads');
  await page.goto('/catalog.php');
  await page.getByRole('button', { name: 'Download catalog' }).click();
  await expect(status(page)).toHaveText('Update failed: sets.csv.gz: not a gzip file. The previous catalog is still in use.', { timeout: 20000 });
  await expect(status(page)).toHaveClass(/err/);
  await expect(fact(page, 'downloaded')).toHaveText('Not downloaded yet');
  // the error is still shown after a reload
  await page.reload();
  await expect(status(page)).toHaveText(/not a gzip file/);
});

test('shows the step while an update runs, a running update and network errors', async ({ page }) => {
  await page.route(/api\.php\?action=catalog$/, (route) => route.fulfill({ json: { ok: true, running: true, step: 'downloading' } }));
  await page.route(/action=catalog_refresh/, async (route) => {
    await new Promise((r) => setTimeout(r, 2000));
    await route.fulfill({ status: 409, json: { ok: false, result: 'busy', error: 'busy' } });
  });
  await page.goto('/catalog.php');
  await page.getByRole('button', { name: 'Download catalog' }).click();
  await expect(page.getByRole('button', { name: 'Download catalog' })).toBeDisabled();
  await expect(status(page)).toHaveText('Updating the catalog: downloading…');
  await expect(status(page)).toHaveText('An update is already running.');

  await page.unroute(/action=catalog_refresh/);
  await page.unroute(/api\.php\?action=catalog$/);
  await page.route(/api\.php\?action=catalog$/, (route) => route.abort());
  await page.route(/action=catalog_refresh/, async (route) => {
    await new Promise((r) => setTimeout(r, 2000));
    await route.abort();
  });
  await page.getByRole('button', { name: 'Download catalog' }).click();
  await expect(status(page)).toHaveText(/^Network error/);
  await expect(page.getByRole('button', { name: 'Download catalog' })).toBeEnabled();

  await page.unroute(/action=catalog_refresh/);
  await page.route(/action=catalog_refresh/, (route) => route.fulfill({ status: 500, json: { ok: false } }));
  await page.getByRole('button', { name: 'Download catalog' }).click();
  await expect(status(page)).toHaveText('Update failed: 500. The previous catalog is still in use.');
});

for (const theme of ['light', 'dark']) {
  test(`catalog page is accessible: ${theme}`, async ({ page }) => {
    catalogFrom('/corrupt/media/downloads');
    await page.emulateMedia({ colorScheme: theme });
    await page.goto('/catalog.php');
    await axe(page, `catalog ${theme}`);
    await page.getByRole('button', { name: 'Download catalog' }).click();
    await expect(status(page)).toHaveClass(/err/, { timeout: 20000 });
    await axe(page, `catalog error ${theme}`);
    catalogFrom('/media/downloads');
    await page.getByRole('button', { name: 'Download catalog' }).click();
    await expect(status(page)).toHaveClass(/ok/, { timeout: 20000 });
    await axe(page, `catalog updated ${theme}`);
  });
}
