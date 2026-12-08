// BrickLink part numbers that differ from Rebrickable's (#162): found through the Rebrickable key
// (asked by the queue worker, kept in part-numbers.tsv), from an imported list that names both
// numbers, and plainly said when nobody knows the number.
import { writeFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { test, expect, readData, DATA, API_HEADERS } from './fixtures.js';
import { SIM_PORT } from '../../playwright.config.js';

async function withCatalog(page, extra = {}, lot = true) {
  writeFileSync(resolve(DATA, 'config.json'), JSON.stringify({ catalog: { base_url: `http://127.0.0.1:${SIM_PORT}/media/downloads` }, ...extra }));
  const res = await page.request.post('/api.php?action=catalog_refresh', { headers: API_HEADERS });
  expect(['updated', 'current']).toContain((await res.json()).result);
  if (lot) await page.request.post('/parts-api.php?action=lot_create', { headers: API_HEADERS, form: { name: 'Lot', date: '2026-11-01' } });
}
const withKey = (key) => ({ rebrickable: { api_key: key, base_url: `http://127.0.0.1:${SIM_PORT}` }, http: { delay_ms: 0 } });

test('a BrickLink number is found through the Rebrickable key and kept in a text file', async ({ page }) => {
  await withCatalog(page, withKey('sim-key'));
  await page.goto('/loose.php');
  const lot = page.locator('.loose-lot');
  await lot.locator('input[name="part"]').fill('973px5');
  await expect(lot.locator('.part-picker-none')).toContainText('Asking Rebrickable');
  const item = lot.locator('.part-picker-item');
  await expect(item).toHaveCount(1, { timeout: 30000 });
  await expect(item).toContainText('973c01');
  await expect(item).toContainText('BrickLink number 973px5');
  expect(readData('part-numbers.tsv')).toContain('973px5\t973c01\tapi\t');
  // the answer lists every BrickLink number of the part, so a second one is found without asking
  await lot.locator('input[name="part"]').fill('3001old');
  await expect(lot.locator('.part-picker-item')).toContainText('3001', { timeout: 30000 });
  await expect(lot.locator('.part-picker-item').first()).toContainText('BrickLink number 3001old');
});

test('a number nobody knows is said plainly, with and without a key', async ({ page }) => {
  await withCatalog(page, withKey('sim-key'));
  await page.goto('/loose.php');
  const lot = page.locator('.loose-lot');
  await lot.locator('input[name="part"]').fill('nobody1');
  await expect(lot.locator('.part-picker-none')).toContainText('Neither your catalog nor Rebrickable knows a part with this number', { timeout: 30000 });
  expect(readData('part-numbers.tsv')).toContain('nobody1\t-\tapi\t');
  await withCatalog(page, {}, false);
  await page.reload();
  await lot.locator('input[name="part"]').fill('zz9999');
  await expect(lot.locator('.part-picker-none')).toContainText('Rebrickable API key');
});

test('a BrickLink list that names both numbers teaches the pair', async ({ page }) => {
  await withCatalog(page);
  const xml = '<INVENTORY><ITEM><ITEMTYPE>P</ITEMTYPE><ITEMID>970px7</ITEMID><MINQTY>1</MINQTY><REMARKS>Rebrickable part 970c00</REMARKS></ITEM></INVENTORY>';
  const res = await page.request.post('/parts-api.php?action=lot_import', {
    headers: API_HEADERS,
    multipart: { name: 'Pairs', date: '2026-11-01', file: { name: 'pairs.xml', mimeType: 'application/xml', buffer: Buffer.from(xml) } },
  });
  expect((await res.json()).ok).toBe(true);
  expect(readData('part-numbers.tsv')).toContain('970px7\t970c00\timport\t');
  await page.goto('/loose.php');
  await page.locator('.loose-lot').first().locator('input[name="part"]').fill('970px7');
  await expect(page.locator('.loose-lot').first().locator('.part-picker-item')).toContainText('970c00');
});
