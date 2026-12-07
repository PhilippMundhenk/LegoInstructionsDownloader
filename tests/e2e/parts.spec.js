// The parts library: parts lists from the catalog (simulated Rebrickable dumps), filters, set
// quantities, pictures through the local cache, exports, and the page without a catalog.
import { writeFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { test, expect, readData, DATA, API_HEADERS, axe } from './fixtures.js';
import { SIM_PORT } from '../../playwright.config.js';

async function withCatalog(page) {
  writeFileSync(resolve(DATA, 'config.json'), JSON.stringify({ catalog: { base_url: `http://127.0.0.1:${SIM_PORT}/media/downloads` } }));
  const res = await page.request.post('/api.php?action=catalog_refresh', { headers: API_HEADERS });
  expect((await res.json()).result).toBe('updated');
}

const rows = (page) => page.locator('.part-row:visible');
const summary = (page) => page.locator('#parts-summary');

test('lists the parts of the owned sets and filters them', async ({ page }) => {
  await withCatalog(page);
  // the backfill wrote a parts list for every set the catalog knows, from the latest inventory
  expect(readData('sets/lego/31099/parts.tsv')).toContain('# version: 2\n');
  await page.goto('/');
  await page.getByRole('link', { name: 'Parts', exact: true }).click();
  await expect(page).toHaveTitle('Parts · Studstash');
  await expect(summary(page)).toHaveText('6 different parts, 17 pieces');
  await expect(rows(page)).toHaveCount(6);
  const first = rows(page).first();
  await expect(first.locator('.part-num')).toHaveText('3001');
  await expect(first.locator('.part-color')).toHaveText('Black');
  await expect(first.locator('.swatch')).toHaveCSS('background-color', 'rgb(5, 19, 29)');
  await expect(first.locator('.part-sets')).toContainText('7696 ×4');
  await expect.poll(() => first.locator('img.part-img').evaluate((img) => img.naturalWidth)).toBeGreaterThan(0);

  await page.locator('#parts-search').fill('plate');
  await expect(rows(page)).toHaveCount(3);
  await expect(summary(page)).toHaveText('3 different parts, 8 pieces');
  await page.locator('#parts-color').selectOption({ label: 'Blue' });
  await expect(rows(page)).toHaveCount(2);
  await page.locator('#parts-search').fill('');
  await page.locator('#parts-color').selectOption('');
  await page.locator('#parts-category').selectOption({ label: 'Bricks' });
  await expect(rows(page)).toHaveCount(3);
  await page.locator('#parts-category').selectOption('');

  // one set: its quantities, without the spare hint of the totals
  await page.locator('#parts-set').selectOption('lego/7696');
  await expect(rows(page)).toHaveCount(2);
  await expect(summary(page)).toHaveText('2 different parts, 6 pieces');
  await page.locator('#parts-search').fill('nothing like this');
  await expect(page.locator('#parts-none')).toBeVisible();
});

test('the search matches all words in any order, ignoring case and accents', async ({ page }) => {
  await withCatalog(page);
  await page.goto('/parts.php');
  await page.locator('#parts-search').fill('black brick');
  const n = await rows(page).count();
  expect(n).toBeGreaterThan(0);
  await page.locator('#parts-search').fill('BRÍCK  Black');
  await expect(rows(page)).toHaveCount(n);
  await page.locator('#parts-search').fill('blue plate');
  await expect(rows(page)).toHaveCount(2);
  await page.locator('#parts-search').fill('plate blue extra');
  await expect(page.locator('#parts-none')).toBeVisible();
});

test('opens with a set chosen, and a missing picture leaves an empty tile', async ({ page }) => {
  await withCatalog(page);
  await page.route(/part-image\.php\?part=3003/, (route) => route.fulfill({ status: 404, body: 'no picture' }));
  await page.goto('/parts.php?set=lego/30640');
  await expect(page.locator('#parts-set')).toHaveValue('lego/30640');
  await expect(rows(page)).toHaveCount(1);
  await expect(rows(page).first().locator('.qty')).toHaveText('3');
  await expect(rows(page).first().locator('span.part-img--none')).toHaveCount(1);
});

test('exports the parts as Rebrickable CSV and BrickLink XML', async ({ page }) => {
  await withCatalog(page);
  await page.goto('/parts.php');
  const download = page.waitForEvent('download');
  await page.getByRole('link', { name: 'Rebrickable CSV' }).click();
  expect((await download).suggestedFilename()).toMatch(/^studstash-parts-\d{4}-\d{2}-\d{2}\.csv$/);
  const csv = await (await page.request.get('/parts-export.php?format=rebrickable')).text();
  expect(csv).toBe('Part,Color,Quantity\n3001,0,4\n3001,14,2\n3003,15,3\n3023,1,4\n3023,71,2\n3024,1,2\n');
  const xml = await (await page.request.get('/parts-export.php?format=bricklink')).text();
  expect(xml).toContain('<ITEMID>3023</ITEMID>\n    <COLOR>86</COLOR>');
  expect((await page.request.get('/parts-export.php?format=x')).status()).toBe(400);
  expect((await page.request.get('/part-image.php?part=..%2Fx&color=1')).status()).toBe(400);
});

test('without a catalog the page says where to get it', async ({ page }) => {
  await page.goto('/parts.php');
  await page.getByRole('link', { name: 'Open the catalog' }).click();
  await expect(page).toHaveURL(/catalog\.php$/);
});

for (const theme of ['light', 'dark']) {
  test(`parts page is accessible: ${theme}`, async ({ page }) => {
    await withCatalog(page);
    await page.emulateMedia({ colorScheme: theme });
    await page.goto('/parts.php');
    await axe(page, `parts ${theme}`);
    await page.setViewportSize({ width: 390, height: 844 });
    await axe(page, `parts phone ${theme}`);
  });
}

test('a long list comes page by page, filters ask the server (#121)', async ({ page }) => {
  await withCatalog(page);
  let rows = 'part\tcolor\tquantity\tspare\tkind\n';
  for (let i = 0; i < 230; i += 1) rows += `x${String(i).padStart(4, '0')}\t4\t1\t0\tpart\n`;
  writeFileSync(resolve(DATA, 'sets/lego/30640/parts.tsv'), rows);
  await page.goto('/parts.php');
  await expect(page.locator('.part-row')).toHaveCount(200);
  await expect(summary(page)).toContainText('different parts');
  // the next rows come while the end of the list nears (#124)
  await page.locator('.part-row').last().scrollIntoViewIfNeeded();
  await expect.poll(() => page.locator('.part-row').count()).toBeGreaterThan(230);
  await expect(page.getByRole('link', { name: 'Show more' })).toBeHidden();
  await page.locator('#parts-search').fill('x00');
  await expect(page.locator('.part-row')).toHaveCount(100);
  await expect(page.getByRole('link', { name: 'Show more' })).toBeHidden();
  await page.route(/fragment=1/, (route) => route.abort());
  await page.locator('#parts-color').selectOption({ label: 'Red' });
  await expect(summary(page)).toHaveText(/^Network error: /);
  await page.unroute(/fragment=1/);
  // the filter form works without the script too: the address carries the filters
  await page.goto('/parts.php?q=x01&color=4');
  await expect(page.locator('#parts-search')).toHaveValue('x01');
  await expect(page.locator('.part-row')).toHaveCount(100);
  await page.locator('#parts-search').press('Enter');
  await expect(page.locator('.part-row')).toHaveCount(100);
});
