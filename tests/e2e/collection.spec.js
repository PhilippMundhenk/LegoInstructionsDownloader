// The collection page: sets of every earlier format, search, sold filter, languages, log.
import { appendFileSync, mkdirSync, rmSync, writeFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { test, expect, resetData, exists, axe, DATA } from './fixtures.js';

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
  // duplicate language copies stay hidden, the canonical PDFs open in the viewer and download from the menu
  await expect(v1.locator('a.instruction')).toHaveCount(2);
  await expect(v1.locator('a.instruction').first()).toHaveAttribute('href', 'viewer.php?id=lego%2F31099&doc=1');
  await expect(v1.locator('a.card-menu-item[download]').first()).toHaveAttribute('href', '/downloads/sets/lego/31099/1100001.pdf');
  await expect(v1.locator('a.card-menu-item[download]')).toHaveText(['Download PDF 1', 'Download PDF 2']);
  const pdf = await page.request.get('/downloads/sets/lego/31099/1100001.pdf');
  expect(pdf.status()).toBe(200);
  expect(await v1.locator('.card-image-link img').evaluate((img) => img.naturalWidth)).toBe(1);
  await expect(page.locator('.card[data-id="lego/7696"] .pdf-badge')).toHaveCount(1);
  await expect(page.locator('.card[data-id="lego/7696"] .no-image')).toHaveText('No image');
});

test('reads old folders in place when they were not migrated', async ({ page }) => {
  resetData({ migrate: false });
  await page.goto('/');
  await expect(cards(page).locator('.card-title')).toHaveText(['Train Station', 'Cute Pug', 'Propellerflugzeug']);
  await expect(page.locator('.card[data-id="lego/31099"] a.instruction').first()).toHaveAttribute('href', 'viewer.php?id=lego%2F31099&doc=1');
  await expect(page.locator('.card[data-id="lego/31099"] a[download]').first()).toHaveAttribute('href', '/downloads/31099/1100001.pdf');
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
  await page.locator('#add-open').click();
  await page.locator('#add-number').press('/');
  await expect(page.locator('#add-number')).toHaveValue('/');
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
  await page.locator('#menu-open').click();
  await page.locator('#lang').selectOption('de');
  await expect(page.locator('html')).toHaveAttribute('lang', 'de');
  await expect(page.locator('#count')).toHaveText('3 Sets');
  await page.goto('/');
  await expect(page.locator('html')).toHaveAttribute('lang', 'de');
  for (const lang of ['es', 'hi', 'zh', 'en']) {
    await page.goto(`/?lang=${lang}`);
    await expect(page.locator('html')).toHaveAttribute('lang', lang);
    await expect(page.locator('#add-submit')).not.toHaveText('add.submit');
  }
  await context.close();
});

test('the log view shows the migration and the actions', async ({ page }) => {
  await page.goto('/');
  await page.locator('.footer a[href="log.php"]').click();
  // the log is a page of the app (#157): title, intro, the text in the body font
  await expect(page.locator('.page-title')).toHaveText('Log');
  await expect(page.locator('#log-text')).toContainText('lego/30640');
  expect(await page.locator('#log-text').evaluate((el) => getComputedStyle(el).fontFamily)).not.toContain('monospace');
  await axe(page, 'log page');
  const res = await page.request.get(await page.locator('#log-download').getAttribute('href'));
  expect(res.headers()['content-type']).toContain('text/plain');
});

test('an empty data folder says how to start', async ({ page }) => {
  rmSync(DATA, { recursive: true, force: true });
  mkdirSync(DATA);
  await page.goto('/');
  await expect(page.locator('main .empty')).toHaveText('No sets yet. Press + to add your first set.');
  await expect(page.locator('#count')).toHaveText('0 sets');
});

test('a card links to its set page and shows the copies (#80)', async ({ page }) => {
  appendFileSync(resolve(DATA, 'sets/lego/31099/set.txt'), 'quantity: 3\n');
  await page.goto('/');
  const card = page.locator('.card[data-id="lego/31099"]');
  await expect(card.locator('.copies-badge')).toHaveText('×33 copies');
  await expect(card.locator('.copies-badge [aria-hidden]')).toHaveText('×3');
  await expect(page.locator('.card[data-id="lego/30640"] .copies-badge')).toHaveCount(0);
  await expect(card.locator('.card-set-page')).toHaveAttribute('href', 'set.php?id=lego%2F31099');
  await card.locator('.card-link').click();
  await expect(page).toHaveURL(/\/set\.php\?id=lego%2F31099$/);
  await expect(page.locator('.set-title')).toHaveText('Propellerflugzeug');
  // after a rename the title still links to the set page
  await page.goto('/');
  await card.locator('.card-menu-btn').click();
  await card.locator('.card-rename').click();
  await card.locator('.rename-input').fill('Plane');
  await card.locator('.rename-input').press('Enter');
  await expect(card.locator('.card-link')).toHaveText('Plane');
  await expect(card.locator('.card-link')).toHaveAttribute('href', 'set.php?id=lego%2F31099');
});

test('a set with missing parts says so on its card (#105)', async ({ page }) => {
  writeFileSync(resolve(DATA, 'sets/lego/31099/missing.tsv'), 'part\tcolor\tquantity\tspare\tkind\tnote\tdate\n3001\t4\t2\t0\tpart\t\t2026-12-06\n');
  await page.goto('/');
  const badge = page.locator('.card[data-id="lego/31099"] .incomplete-badge');
  await expect(badge).toHaveText('Incomplete: 2 missing');
  await expect(page.locator('.incomplete-badge')).toHaveCount(1);
  await badge.click();
  await expect(page).toHaveURL(/set\.php\?id=lego%2F31099$/);
});

test('the card picture opens the set, and at most four booklets show over it (#127)', async ({ page }) => {
  const dir = resolve(DATA, 'sets/lego/40000');
  mkdirSync(dir, { recursive: true });
  writeFileSync(resolve(dir, 'set.txt'), 'id: lego/40000\nname: Many Booklets\n');
  for (let i = 1; i <= 5; i += 1) writeFileSync(resolve(dir, `140000${i}.pdf`), '%PDF-1.4');
  await page.goto('/');
  const many = page.locator('.card[data-id="lego/40000"]');
  // three booklets and +2, which opens the set page with all of them
  await expect(many.locator('.card-image .instructions a.instruction')).toHaveCount(3);
  const more = many.locator('.booklet-more');
  await expect(more).toContainText('+2');
  await expect(more).toHaveAccessibleName('2 more booklets');
  await expect(more).toHaveAttribute('href', 'set.php?id=lego%2F40000');
  await expect(many.locator('a.card-menu-item[download]')).toHaveCount(5);
  // four booklets fit without the +N
  rmSync(resolve(dir, '1400005.pdf'));
  await page.reload();
  await expect(many.locator('a.instruction')).toHaveCount(4);
  await expect(many.locator('.booklet-more')).toHaveCount(0);
  await axe(page, 'compact cards');
  // the picture is a link to the set page, kept out of the tab order next to the title link
  const link = page.locator('.card[data-id="lego/31099"] .card-image-link');
  await expect(link).toHaveAttribute('tabindex', '-1');
  await link.click();
  await expect(page).toHaveURL(/set\.php\?id=lego%2F31099$/);
});

test('every card has the same picture height and nothing covers the picture (#161)', async ({ page }) => {
  await page.goto('/');
  const boxes = await page.locator('#cards > .card').evaluateAll((list) => list.map((card) => {
    const plate = card.querySelector('.card-image-link').getBoundingClientRect();
    const extras = card.querySelector('.card-extras').getBoundingClientRect();
    return { height: Math.round(plate.height), bottom: plate.bottom, extrasTop: extras.top };
  }));
  expect(boxes.length).toBeGreaterThan(2);
  expect(new Set(boxes.map((b) => b.height)).size).toBe(1);
  for (const b of boxes) expect(b.extrasTop).toBeGreaterThanOrEqual(b.bottom);
  // the booklets and badges are in the strip below the picture
  await expect(page.locator('.card[data-id="lego/31099"] .card-extras a.instruction')).toHaveCount(2);
  await expect(page.locator('.card[data-id="lego/31099"] .card-extras .brand-badge')).toBeVisible();
});

test('the collection is sorted by set number whatever the brand; advanced mode can choose another order (#151)', async ({ page }) => {
  // numeric numbers numerically, variants after their number, numbers with letters after the numeric ones
  for (const [id, name] of [['blocki/KB0401', 'Blocki Kit'], ['lego/375-2', 'Castle B'], ['lego/375-1', 'Castle A'], ['lego/100000', 'Big'], ['custom/MOC-12', 'Mine']]) {
    mkdirSync(resolve(DATA, 'sets', id), { recursive: true });
    writeFileSync(resolve(DATA, 'sets', id, 'set.txt'), `id: ${id}\nname: ${name}\n`);
  }
  await page.goto('/');
  const order = () => page.locator('#cards > .card').evaluateAll((list) => list.map((c) => c.dataset.id));
  await expect.poll(order).toEqual(['lego/375-1', 'lego/375-2', 'lego/7696', 'lego/30640', 'lego/31099', 'lego/100000', 'blocki/KB0401', 'custom/MOC-12']);
  // advanced mode: a sort choice, remembered in this browser
  await page.locator('#sort-order').selectOption('name');
  await expect.poll(order).toEqual(['lego/100000', 'blocki/KB0401', 'lego/375-1', 'lego/375-2', 'lego/30640', 'custom/MOC-12', 'lego/31099', 'lego/7696']);
  await page.reload();
  await expect(page.locator('#sort-order')).toHaveValue('name');
  await expect.poll(order).toEqual(['lego/100000', 'blocki/KB0401', 'lego/375-1', 'lego/375-2', 'lego/30640', 'custom/MOC-12', 'lego/31099', 'lego/7696']);
});

test.describe('simple mode', () => {
  test.use({ mode: 'simple' });

  test('keeps the number order and shows no sort choice (#151)', async ({ page, context }) => {
    await context.addCookies([{ name: 'sets_sort', value: 'name', url: 'http://127.0.0.1:8864/' }]);
    await page.goto('/');
    await expect(page.locator('#sort-order')).toHaveCount(0);
    await expect(page.locator('#cards > .card .card-id')).toHaveText(['#7696', '#30640', '#31099']);
  });
});
