// The shared structure of every page (docs/UX.md, #157): a title, the one-sentence intro and, on
// list pages, the filter bar after it; axe clean; no monospace numbers; no internal ids such as
// lego/10848 or fig-000001 in the text people read. Each page in advanced mode on a wide screen in
// light, and in simple mode on a phone in dark.
import { test, expect, axe } from './fixtures.js';

// url, what the page has: intro (title + intro), bar (the filter bar after the intro), detail (a
// detail page: its title, no intro), bare (the viewer: no chrome)
const PAGES = [
  ['/', { intro: true, bar: true }],
  ['/set.php?id=lego%2F31099', { detail: true }],
  ['/viewer.php?id=lego%2F31099', { bare: true }],
  ['/model.php?id=lego%2F31099', { detail: true }],
  ['/tags.php', { intro: true }],
  ['/wishlist.php', { intro: true, bar: true }],
  ['/wishlist-share.php', { intro: true, bare: true }],
  ['/stats.php', { intro: true }],
  ['/parts.php', { intro: true }],
  ['/minifigs.php', { intro: true }],
  ['/missing.php', { intro: true }],
  ['/bins.php', { intro: true }],
  ['/build.php', { intro: true }],
  ['/loose.php', { intro: true }],
  ['/catalog.php', { intro: true }],
  ['/import.php', { intro: true }],
  ['/backup.php', { intro: true }],
  ['/status.php', { intro: true }],
  ['/settings.php', { intro: true }],
  ['/log.php', { intro: true, log: true }],
  ['/ldraw.php', { intro: true }],
];

// a set id (brand/number) or a Rebrickable figure number shown as text
const INTERNAL_ID = /\b(?:lego|cobi|nanoblock|blocki|manual|bluebrixx)\/[\w-]+|\bfig-\d{6}\b/i;

/** The text people read in <main>: without form fields, help texts with format examples and log lines (technical by design). */
async function readableText(page) {
  return page.locator('main').evaluate((main) => {
    const copy = main.cloneNode(true);
    copy.querySelectorAll('input, textarea, select, script, [hidden], .field-help, .hint, #log-text, .health-log, .visually-hidden').forEach((el) => el.remove());
    return copy.textContent.replace(/\s+/g, ' ');
  });
}

/** Elements whose own text has a digit and whose font is monospace. */
async function monospaceNumbers(page) {
  return page.evaluate(() => {
    const found = [];
    const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
    for (let node = walker.nextNode(); node; node = walker.nextNode()) {
      const el = node.parentElement;
      if (!el || !/\d/.test(node.textContent) || el.closest('script, style')) continue;
      const font = getComputedStyle(el).fontFamily.toLowerCase();
      if (/monospace|menlo|consolas|courier|sf mono|cascadia/.test(font)) found.push(`${el.tagName.toLowerCase()}.${el.className}: ${node.textContent.trim().slice(0, 40)}`);
    }
    return found;
  });
}

async function check(page, url, has, label) {
  await page.goto(url);
  if (!has.bare || has.intro) {
    await expect(page.locator('main .page-title'), `${label}: one title`).toHaveCount(1);
    await expect(page.locator('main .page-title')).toBeVisible();
  } else {
    // the viewer's bar (and its title) hides while the booklet is read
    await expect(page.locator('main h1, main .page-title').first(), `${label}: a title`).toBeAttached();
  }
  if (has.intro) {
    const intro = page.locator('main .page-intro').first();
    await expect(intro, `${label}: the intro`).toBeVisible();
    await expect(intro).not.toBeEmpty();
    // the title comes first, then the intro
    expect(await page.locator('main').evaluate((m) => {
      const title = m.querySelector('.page-title');
      const intro = m.querySelector('.page-intro');
      return Boolean(title.compareDocumentPosition(intro) & Node.DOCUMENT_POSITION_FOLLOWING);
    }), `${label}: intro after the title`).toBe(true);
  }
  if (has.bar) {
    const bar = page.locator('main .page-bar').first();
    await expect(bar, `${label}: the filter bar`).toBeVisible();
    expect(await page.locator('main').evaluate((m) => Boolean(m.querySelector('.page-intro').compareDocumentPosition(m.querySelector('.page-bar')) & Node.DOCUMENT_POSITION_FOLLOWING)), `${label}: bar after the intro`).toBe(true);
  }
  expect(await monospaceNumbers(page), `${label}: no monospace numbers`).toEqual([]);
  if (!has.log) {
    const text = await readableText(page);
    expect(text.match(INTERNAL_ID)?.[0] ?? null, `${label}: no internal ids`).toBeNull();
  }
  await axe(page, label);
}

for (const [url, has] of PAGES) {
  test(`${url}: shared structure, advanced, desktop, light`, async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 900 });
    await page.emulateMedia({ colorScheme: 'light' });
    await check(page, url, has, `${url} advanced light`);
  });
}

test.describe('simple mode', () => {
  test.use({ mode: 'simple' });
  for (const [url, has] of PAGES) {
    test(`${url}: shared structure, simple, phone, dark`, async ({ page }) => {
      await page.setViewportSize({ width: 390, height: 844 });
      await page.emulateMedia({ colorScheme: 'dark' });
      await check(page, url, has, `${url} simple dark`);
    });
  }
});

test('the offline page: axe clean, no monospace', async ({ page }) => {
  await page.goto('/offline.html');
  await expect(page.locator('h1')).toBeVisible();
  expect(await monospaceNumbers(page)).toEqual([]);
  await axe(page, 'offline page');
});
