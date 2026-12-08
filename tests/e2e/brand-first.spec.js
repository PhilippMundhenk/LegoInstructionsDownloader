// The add dialog asks for the brand first (#147): LEGO preselected, the last choice remembered,
// LEGO and COBI download by number, every other brand goes to the by-hand form.
import { test, expect, exists, axe } from './fixtures.js';

const chip = (page, brand) => page.locator(`.brand-chip[data-brand="${brand}"]`);

test('LEGO is preselected, the hint names the brands that download, the choice is remembered', async ({ page }) => {
  await page.goto('/');
  await page.locator('#add-open').click();
  await expect(chip(page, 'lego')).toHaveAttribute('aria-pressed', 'true');
  await expect(page.locator('#add-form')).toBeVisible();
  await expect(page.locator('#brand-hint')).toContainText('Automatic download for LEGO and COBI.');
  await axe(page, 'brand-first add dialog');
  await chip(page, 'nanoblock').click();
  await expect(page.locator('#manual-form')).toBeVisible();
  await expect(page.locator('#add-form')).toBeHidden();
  await expect(chip(page, 'nanoblock')).toHaveAttribute('aria-pressed', 'true');
  await expect(page.locator('#manual-brand')).toHaveValue('nanoblock');
  await page.locator('#manual-cancel').click();
  await page.reload();
  await page.locator('#add-open').click();
  await expect(chip(page, 'nanoblock')).toHaveAttribute('aria-pressed', 'true');
  await expect(page.locator('#manual-form')).toBeVisible();
});

test('COBI downloads by number; names are searched for LEGO only', async ({ page }) => {
  await page.goto('/');
  await page.locator('#add-open').click();
  await chip(page, 'cobi').click();
  await expect(page.locator('label[for="add-number"]')).toHaveText('COBI set number');
  await page.locator('#add-number').fill('tank');
  await page.locator('#add-submit').click();
  await expect(page.locator('#add-error')).toContainText('Searching by name works for LEGO only');
  await page.locator('#add-number').fill('9003');
  await page.locator('#add-submit').click();
  await expect(page.locator('#add-error')).toContainText('9003');
  await expect(page.locator('#add-error')).not.toContainText('cobi/');
  expect(exists('sets/cobi/9003')).toBe(false);
  await page.locator('#add-number').fill('9001');
  await page.locator('#add-submit').click();
  await page.waitForURL('/');
  await expect(page.locator('.card[data-id="cobi/9001"]')).toBeVisible();
});

test.describe('simple mode', () => {
  test.use({ mode: 'simple' });

  test('colour chips, no logos, and other brands go to the by-hand form', async ({ page }) => {
    await page.goto('/');
    await page.locator('#add-open').click();
    await expect(page.locator('.brand-chip img, .brand-chip svg')).toHaveCount(0);
    await chip(page, 'blocki').click();
    await expect(page.locator('#manual-form')).toBeVisible();
    await expect(page.locator('#manual-brand')).toHaveValue('blocki');
    await axe(page, 'brand-first add dialog, simple');
  });
});
