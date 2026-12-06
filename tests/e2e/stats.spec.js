// Collection statistics (#30): numbers and bar charts from the real data folder, read-only in both modes.
import { mkdirSync, writeFileSync, rmSync } from 'node:fs';
import { resolve } from 'node:path';
import { test, expect, DATA, axe } from './fixtures.js';

function put(relative, content = '') {
  const path = resolve(DATA, relative);
  mkdirSync(resolve(path, '..'), { recursive: true });
  writeFileSync(path, content);
}

/** Known sets on top of the synthetic collection of every earlier format. */
function collection() {
  put('sets/lego/6080/set.txt', 'name: Old Castle\nyear: 1984\npieces: 679\ntheme: Castle > Knights\nquantity: 2\ntag: location=Basement\n');
  put('sets/lego/10001/set.txt', 'name: Sample Plane <i>1</i>\nyear: 2019\npieces: 128\ntheme: Town\ntag: location=Shelf\n');
  put('sets/lego/10002/set.txt', 'name: Tiny Car\nyear: 2020\npieces: 40\ntheme: Town\n');
  put('sets/lego/375/set.txt', 'name: Sold Castle\nyear: 1978\npieces: 767\nsold: 2026-01-01\n');
  put('tags/location.txt', 'name: Location\nvalue: Basement\nvalue: Shelf\nvalue: Attic\n');
}

const tile = (page, stat) => page.locator(`[data-stat="${stat}"]`);
const rows = (page, section) => page.locator(`#stats-${section}`).locator('xpath=..').locator('tbody tr');

test('the page counts the sets that are in the house and draws a bar per row', async ({ page }) => {
  collection();
  await page.goto('/');
  await page.locator('.footer-links').getByRole('link', { name: 'Statistics' }).click();
  await expect(page).toHaveTitle('Statistics · Studstash');
  // 3 migrated sets that are not sold + 3 here (the sold ones are left out); 6080 has two copies
  await expect(tile(page, 'sets')).toHaveText('6');
  await expect(tile(page, 'copies')).toHaveText('7');
  await expect(tile(page, 'pieces')).toHaveText(String(679 * 2 + 128 + 40).replace(/(\d)(?=(\d{3})$)/, '$1 '));
  await expect(rows(page, 'theme')).toHaveCount(2);
  await expect(rows(page, 'theme').nth(0)).toContainText('Town');
  await expect(rows(page, 'theme').nth(0).locator('.chart-value')).toHaveText('2');
  await expect(rows(page, 'theme').nth(0).locator('svg')).toHaveAttribute('aria-label', 'Town: 2 sets');
  const wide = await rows(page, 'theme').nth(0).locator('rect').getAttribute('width');
  const narrow = await rows(page, 'theme').nth(1).locator('rect').getAttribute('width');
  expect([wide, narrow]).toEqual(['100', '50']);
  await expect(page.locator('#stats-year').locator('xpath=..').locator('tbody tr th')).toHaveText(['1984', '2019', '2020']);
  await expect(rows(page, 'brand')).toHaveCount(1);
  await expect(page.getByText('3 sets have no theme yet.')).toBeVisible();
  // a tag group: values nobody has are drawn with no bar, sets without a value are counted
  const tag = page.locator('.stats-tag[data-group="location"]');
  await expect(tag.locator('tbody tr th')).toHaveText(['Basement', 'Shelf', 'Attic', 'No value']);
  await expect(tag.locator('tbody tr').nth(2).locator('rect')).toHaveCount(0);
  await expect(tag.locator('tbody tr').nth(3).locator('.chart-value')).toHaveText('4');
  await expect(page.locator('#stats-oldest li').first()).toContainText('Old Castle');
  await expect(page.locator('#stats-oldest li').first()).toContainText('1984');
  await expect(page.locator('#stats-largest li').first().locator('a')).toHaveAttribute('href', 'set.php?id=lego%2F6080');
  await expect(page.locator('#stats-largest li').nth(1)).toContainText('Sample Plane <i>1</i>');
  await expect(page.locator('#stats-largest i')).toHaveCount(0);
  await expect(page.getByText('2 sold sets are not counted.')).toBeVisible();
});

test('the API gives the same numbers', async ({ page }) => {
  collection();
  const s = await (await page.request.get('/api.php?action=stats')).json();
  expect([s.ok, s.sets, s.copies, s.sold]).toEqual([true, 6, 7, 2]);
  expect(s.by_theme[0]).toEqual({ label: 'Town', count: 2 });
});

test('without sets there is nothing to count', async ({ page }) => {
  rmSync(resolve(DATA, 'sets'), { recursive: true, force: true });
  for (const legacy of ['31099', '30640', '7696']) rmSync(resolve(DATA, legacy), { recursive: true, force: true });
  await page.goto('/stats.php');
  await expect(page.locator('#stats-empty')).toContainText('There are no sets yet');
  await expect(page.locator('#stats-tiles')).toHaveCount(0);
});

test.describe('simple mode', () => {
  test.use({ mode: 'simple' });

  test('is read-only and open to everybody', async ({ page }) => {
    collection();
    await page.goto('/');
    await page.locator('.footer-links').getByRole('link', { name: 'Statistics' }).click();
    await expect(tile(page, 'sets')).toHaveText('6');
    await expect(page.locator('main button, main input, main select, main textarea, main form')).toHaveCount(0);
  });
});

for (const theme of ['light', 'dark']) {
  test(`statistics page is accessible: ${theme}`, async ({ page }) => {
    collection();
    await page.emulateMedia({ colorScheme: theme });
    await page.goto('/stats.php');
    await axe(page, `stats ${theme}`);
  });
}
