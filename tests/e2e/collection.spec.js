// The collection page: sets of every earlier format, search, sold filter, languages, log, scrolling.
import { mkdirSync, rmSync } from 'node:fs';
import { test, expect, resetData, exists, DATA } from './fixtures.js';

const cards = (page) => page.locator('#cards > .card:visible');

test('shows sets of every earlier format after the migration', async ({ page }) => {
  expect(exists('sets/lego/31099/set.txt')).toBe(true);
  expect(exists('31099')).toBe(false);
  await page.goto('/');
  await expect(page).toHaveTitle('Studstash');
  await expect(cards(page).locator('.card-title')).toHaveText(['Train Station', 'Cute Pug', 'Propellerflugzeug']);
  await expect(page.locator('#count')).toHaveText('3 sets');
  await expect(page.locator('#sold-count')).toHaveText('(1)');
  const v1 = page.locator('.card[data-id="lego/31099"]');
  await expect(v1.locator('.card-id')).toHaveText('#31099');
  // duplicate language copies stay hidden, the canonical PDFs open
  await expect(v1.locator('a.instruction')).toHaveCount(2);
  await expect(v1.locator('a.instruction').first()).toHaveAttribute('href', '/downloads/sets/lego/31099/1100001.pdf');
  const pdf = await page.request.get('/downloads/sets/lego/31099/1100001.pdf');
  expect(pdf.status()).toBe(200);
  expect(await v1.locator('.card-image img').evaluate((img) => img.naturalWidth)).toBe(1);
  await expect(page.locator('.card[data-id="lego/7696"] .pdf-badge')).toHaveCount(1);
  await expect(page.locator('.card[data-id="lego/7696"] .no-image')).toHaveText('No image');
});

test('reads old folders in place when they were not migrated', async ({ page }) => {
  resetData({ migrate: false });
  await page.goto('/');
  await expect(cards(page).locator('.card-title')).toHaveText(['Train Station', 'Cute Pug', 'Propellerflugzeug']);
  await expect(page.locator('.card[data-id="lego/31099"] a.instruction').first()).toHaveAttribute('href', '/downloads/31099/1100001.pdf');
  await expect(page.locator('.card[data-id="lego/31099"] a.instruction')).toHaveCount(2);
});

test('search filters by number and title', async ({ page }) => {
  await page.goto('/');
  await page.locator('#search').fill('pug');
  await expect(cards(page)).toHaveCount(1);
  await expect(page.locator('#count')).toHaveText('1 set');
  await page.locator('#search').fill('310');
  await expect(cards(page).locator('.card-title')).toHaveText(['Propellerflugzeug']);
  await page.locator('#search').fill('nothing like this');
  await expect(cards(page)).toHaveCount(0);
  await expect(page.locator('#empty-filtered')).toBeVisible();
  await page.locator('#search').fill('');
  await expect(cards(page)).toHaveCount(3);
  await expect(page.locator('#empty-filtered')).toBeHidden();
});

test('"/" focuses the search and Escape clears it', async ({ page }) => {
  await page.goto('/');
  await page.locator('body').press('/');
  await expect(page.locator('#search')).toBeFocused();
  await page.keyboard.type('pug');
  await expect(cards(page)).toHaveCount(1);
  await page.keyboard.press('Escape');
  await expect(page.locator('#search')).toHaveValue('');
  await expect(cards(page)).toHaveCount(3);
  // "/" while typing in a field is just a character
  await page.locator('#set_id').fill('');
  await page.locator('#set_id').press('/');
  await expect(page.locator('#set_id')).toHaveValue('/');
});

test('sold sets are hidden until "Show sold sets", and the choice is kept', async ({ page }) => {
  await page.goto('/');
  await expect(page.locator('.card[data-id="lego/30699"]')).toBeHidden();
  await page.locator('#show-sold').check();
  await expect(page.locator('.card[data-id="lego/30699"]')).toBeVisible();
  await expect(page.locator('.card[data-id="lego/30699"] .sold-badge')).toHaveText('Sold');
  await expect(page.locator('.card[data-id="lego/30699"] .card-sold-on')).toHaveText(' · Sold 2026-09-28');
  await expect(page.locator('#count')).toHaveText('4 sets');
  await page.reload();
  await expect(page.locator('#show-sold')).toBeChecked();
  await expect(page.locator('#count')).toHaveText('4 sets');
  await page.locator('#show-sold').uncheck();
  await expect(page.locator('#count')).toHaveText('3 sets');
});

test('the language follows the browser, the switcher and the cookie', async ({ browser }) => {
  resetData();
  const context = await browser.newContext({ locale: 'fr-FR' });
  const page = await context.newPage();
  await page.goto('/');
  await expect(page.locator('html')).toHaveAttribute('lang', 'fr');
  await page.locator('#lang').selectOption('de');
  await expect(page.locator('html')).toHaveAttribute('lang', 'de');
  await expect(page.locator('#count')).toHaveText('3 Sets');
  await page.goto('/');
  await expect(page.locator('html')).toHaveAttribute('lang', 'de');
  for (const lang of ['es', 'hi', 'zh', 'en']) {
    await page.goto(`/?lang=${lang}`);
    await expect(page.locator('html')).toHaveAttribute('lang', lang);
    await expect(page.locator('#download-btn .btn-label')).not.toHaveText('form.download');
  }
  await context.close();
});

test('the log view shows the migration and the actions', async ({ page }) => {
  await page.goto('/');
  await page.locator('.footer a').click();
  await expect(page.locator('body')).toContainText('lego/30640');
  const res = await page.request.get('/api.php?action=log');
  expect(res.headers()['content-type']).toContain('text/plain');
});

test('the header collapses on scroll and comes back at the top', async ({ page }) => {
  resetData({ extra: 40 });
  await page.goto('/');
  const topbar = page.locator('.topbar');
  await page.mouse.wheel(0, 600);
  await expect(topbar).toHaveClass(/is-scrolled/);
  await page.mouse.wheel(0, 50);
  await expect(topbar).toHaveClass(/is-scrolled/);
  await page.evaluate(() => window.scrollTo(0, 0));
  await expect(topbar).not.toHaveClass(/is-scrolled/);
});

test('an empty data folder says how to start', async ({ page }) => {
  rmSync(DATA, { recursive: true, force: true });
  mkdirSync(DATA);
  await page.goto('/');
  await expect(page.locator('main .empty')).toHaveText('No sets yet. Enter a Set ID above to download instructions.');
  await expect(page.locator('#count')).toHaveText('0 sets');
});
