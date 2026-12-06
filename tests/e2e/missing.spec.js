// Missing and lost parts (#26): marked on a set's page, listed on the missing parts page, exported
// as a wanted list, subtracted in the parts library.
import { writeFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { test, expect, readData, DATA, API_HEADERS, axe } from './fixtures.js';
import { SIM_PORT } from '../../playwright.config.js';

async function withCatalog(page) {
  writeFileSync(resolve(DATA, 'config.json'), JSON.stringify({ catalog: { base_url: `http://127.0.0.1:${SIM_PORT}/media/downloads` } }));
  const res = await page.request.post('/api.php?action=catalog_refresh', { headers: API_HEADERS });
  expect((await res.json()).result).toBe('updated');
}

const brick = (page) => page.locator('.part-row', { hasText: 'Brick 2 x 4' });

test('mark a part missing, count it, list it, export it and find it again', async ({ page }) => {
  await withCatalog(page);
  await page.goto('/set.php?id=lego/31099');
  await expect(page.locator('#set-incomplete')).toBeHidden();
  await brick(page).getByRole('button', { name: 'Missing' }).click();
  await expect(brick(page).getByRole('button', { name: 'Missing' })).toHaveAttribute('aria-pressed', 'true');
  await expect(page.locator('#set-incomplete')).toHaveText('Incomplete: 1 pieces missing');
  await expect(brick(page)).toHaveClass(/part-row--missing/);
  await brick(page).getByRole('spinbutton').fill('2');
  await brick(page).getByRole('spinbutton').press('Tab');
  await expect(page.locator('#set-incomplete')).toHaveText('Incomplete: 2 pieces missing');
  expect(readData('sets/lego/31099/missing.tsv')).toMatch(/^3001\t14\t2\t0\tpart\t\t\d{4}-\d{2}-\d{2}$/m);

  // the library no longer counts them: 3001 in Yellow is gone
  await page.goto('/parts.php');
  await expect(page.locator('#parts-summary')).toHaveText('5 different parts, 15 pieces');

  await page.goto('/missing.php');
  await expect(page.locator('.count')).toHaveText('1 incomplete sets, 2 pieces missing');
  await expect(page.locator('.missing-set-title a')).toHaveAttribute('href', 'set.php?id=lego%2F31099');
  await expect(page.locator('.missing-set .part-row .qty')).toHaveText('2');
  const csv = await page.request.get('/parts-export.php?format=rebrickable&list=missing');
  expect(await csv.text()).toBe('Part,Color,Quantity\n3001,14,2\n');
  expect(csv.headers()['content-disposition']).toMatch(/studstash-missing-\d{4}-\d{2}-\d{2}\.csv/);
  const xml = await (await page.request.get('/parts-export.php?format=bricklink&list=missing')).text();
  expect(xml).toContain('<ITEMID>3001</ITEMID>');
  expect(xml).toContain('<MINQTY>2</MINQTY>');

  // found it: the set is complete again
  await page.goto('/set.php?id=lego/31099');
  await brick(page).getByRole('button', { name: 'Missing' }).click();
  await expect(page.locator('#set-incomplete')).toBeHidden();
  await expect(brick(page).getByRole('button', { name: 'Missing' })).toHaveAttribute('aria-pressed', 'false');
  await page.goto('/missing.php');
  await expect(page.locator('.empty')).toHaveText("No set misses parts. Mark missing parts on a set's page.");
});

test('errors while marking are shown, the server refuses what is not in the set', async ({ page }) => {
  await withCatalog(page);
  await page.goto('/set.php?id=lego/31099');
  await page.route(/action=missing/, (route) => route.fulfill({ status: 400, json: { ok: false, error: 'At most 2 can be missing' } }));
  await brick(page).getByRole('button', { name: 'Missing' }).click();
  await expect(page.locator('#missing-status')).toHaveText('Could not save: At most 2 can be missing');
  await expect(page.locator('#missing-status')).toHaveClass(/err/);
  await page.unroute(/action=missing/);
  await page.route(/action=missing/, (route) => route.abort());
  await brick(page).getByRole('button', { name: 'Missing' }).click();
  await expect(page.locator('#missing-status')).toHaveText(/^Network error/);
  const post = (form) => page.request.post('/parts-api.php?action=missing', { headers: API_HEADERS, form });
  const res = await post({ set_id: 'lego/31099', part: '9999', color: '4', spare: '0', kind: 'part', quantity: '1' });
  expect([res.status(), (await res.json()).error]).toEqual([400, 'This part is not in the parts list of the set']);
  expect((await post({ set_id: '../../etc', part: '3001', color: '14', quantity: '1' })).status()).toBe(400);
  const cross = await page.request.post('/parts-api.php?action=missing', { form: { set_id: 'lego/31099', part: '3001', color: '14', quantity: '1' } });
  expect(cross.status()).toBe(403);
  expect((await page.request.get('/parts-export.php?format=zip&list=missing')).status()).toBe(400);
});

for (const theme of ['light', 'dark']) {
  test(`missing parts are accessible: ${theme}`, async ({ page }) => {
    await withCatalog(page);
    await page.request.post('/parts-api.php?action=missing', { headers: API_HEADERS, form: { set_id: 'lego/31099', part: '3001', color: '14', spare: '0', kind: 'part', quantity: '1' } });
    await page.emulateMedia({ colorScheme: theme });
    await page.goto('/set.php?id=lego/31099');
    await axe(page, `set with missing parts ${theme}`);
    await page.goto('/missing.php');
    await axe(page, `missing parts ${theme}`);
  });
}
