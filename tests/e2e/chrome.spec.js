// The shared chrome (#13): brand bar, navigation, menu, theme switch (light, dark, system), footer.
import { test, expect } from './fixtures.js';

const bg = (page) => page.evaluate(() => getComputedStyle(document.body).backgroundColor);
const LIGHT = 'rgb(243, 244, 246)';
const DARK = 'rgb(18, 18, 18)';
const themeColors = (page) => page.locator('meta[name="theme-color"]').evaluateAll((ms) => ms.map((m) => `${m.content}${m.media ? ' ' + m.media : ''}`));

test('brand bar, navigation, icon, manifest and footer', async ({ page }) => {
  await page.goto('/');
  await expect(page.locator('.brand-name')).toHaveText('Studstash');
  await expect(page.locator('.topbar .brand-mark')).toHaveAttribute('src', 'icons/icon.svg');
  await expect(page.locator('.nav-link[aria-current="page"]')).toHaveText('Sets');
  await expect(page.locator('link[rel="icon"]')).toHaveAttribute('href', 'icons/icon.svg');
  await expect(page.locator('link[rel="apple-touch-icon"]')).toHaveAttribute('href', 'icons/apple-touch-icon.png');
  await expect(page.locator('link[rel="manifest"]')).toHaveAttribute('href', 'manifest.webmanifest');
  expect(await themeColors(page)).toEqual(['#2A6FDB (prefers-color-scheme: light)', '#1E1E1E (prefers-color-scheme: dark)']);
  await expect(page.locator('.footer .disclaimer')).toContainText('no relation to the LEGO Group, Nanoblock (Kawada), Blocki');
  for (const path of ['/icons/apple-touch-icon.png', '/icons/icon-192.png', '/icons/icon-512.png', '/icons/icon-maskable-512.png']) {
    expect((await page.request.get(path)).status(), path).toBe(200);
  }
  // the skip link leads to the content
  await page.keyboard.press('Tab');
  await expect(page.locator('.skip-link')).toBeFocused();
  await page.keyboard.press('Enter');
  await expect(page).toHaveURL(/#main$/);
});

test('the disclaimer and the title are translated in every language', async ({ page }) => {
  const seen = new Set();
  for (const lang of ['en', 'de', 'es', 'fr', 'hi', 'zh']) {
    await page.goto(`/?lang=${lang}`);
    await expect(page).toHaveTitle('Studstash');
    const text = await page.locator('.footer .disclaimer').textContent();
    expect(text, lang).toContain('Studstash');
    expect(text, lang).toContain('Nanoblock');
    seen.add(text);
  }
  expect(seen.size).toBe(6);
});

test('the drawer opens from the menu button and closes with its button, Escape and the backdrop', async ({ page }) => {
  await page.goto('/tags.php');
  const drawer = page.locator('#drawer');
  const button = page.locator('#menu-open');
  await expect(drawer).toBeHidden();
  await expect(button).toHaveAttribute('aria-expanded', 'false');
  await button.click();
  await expect(drawer).toBeVisible();
  await expect(button).toHaveAttribute('aria-expanded', 'true');
  // the current page is marked and has the focus
  await expect(drawer.locator('.drawer-link[aria-current="page"]')).toHaveText('Tags');
  await expect(drawer.locator('.drawer-link[aria-current="page"]')).toBeFocused();
  await expect(drawer.locator('.section-title')).toHaveText(['Collection', 'Parts', 'Manage', 'Mode, theme and language']);
  await expect(drawer.locator('.drawer-link')).toHaveText(['Sets', 'Tags', 'Wishlist', 'Statistics', 'Parts', 'Loose parts', 'Catalog', 'Import', 'Backup', 'Status', 'Settings']);
  // clicks inside keep it open
  await drawer.locator('.theme-switch legend').click();
  await expect(drawer).toBeVisible();
  await page.locator('#menu-close').click();
  await expect(drawer).toBeHidden();
  await expect(button).toBeFocused();
  await expect(button).toHaveAttribute('aria-expanded', 'false');
  await button.click();
  await page.keyboard.press('Escape');
  await expect(drawer).toBeHidden();
  await button.click();
  await page.mouse.click(10, 300);
  await expect(drawer).toBeHidden();
  // a link in the drawer opens its page
  await button.click();
  await drawer.locator('.drawer-link', { hasText: 'Statistics' }).click();
  await expect(page).toHaveURL(/stats\.php$/);
  await expect(page.locator('.nav-link[aria-current="page"]')).toHaveText('Statistics');
});

test.describe('simple mode', () => {
  test.use({ mode: 'simple' });

  test('the drawer shows what children need', async ({ page }) => {
    await page.goto('/');
    await page.locator('#menu-open').click();
    await expect(page.locator('#drawer .drawer-link')).toHaveText(['Sets', 'Tags', 'Wishlist', 'Statistics', 'Parts']);
    await expect(page.locator('.nav-link')).toHaveText(['Sets', 'Tags', 'Wishlist', 'Statistics', 'Parts']);
  });
});

test('the bar never wraps: on a phone only the menu button, on a narrow window what fits', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await page.goto('/');
  await expect(page.locator('.nav')).toBeHidden();
  const bar = await page.locator('.topbar').boundingBox();
  expect(bar.height).toBeLessThan(80);
  await expect(page.locator('#menu-open')).toBeVisible();
  await page.setViewportSize({ width: 730, height: 900 });
  await expect(page.locator('.nav')).toBeVisible();
  const tops = await page.locator('.nav li:visible').evaluateAll((lis) => lis.map((li) => Math.round(li.getBoundingClientRect().top)));
  expect(new Set(tops).size).toBe(1);
  expect(tops.length).toBeLessThan(7);
  await page.setViewportSize({ width: 1600, height: 900 });
  await expect(page.locator('.nav li:visible')).toHaveCount(7);
});

test('the theme follows the system until one is picked, and the choice is kept', async ({ page }) => {
  await page.emulateMedia({ colorScheme: 'dark' });
  await page.goto('/');
  await expect(page.locator('html')).toHaveAttribute('data-theme', 'system');
  expect(await bg(page)).toBe(DARK);
  await page.emulateMedia({ colorScheme: 'light' });
  expect(await bg(page)).toBe(LIGHT);

  await page.locator('#menu-open').click();
  await page.locator('.segment', { hasText: 'Dark' }).click();
  await expect(page.locator('html')).toHaveAttribute('data-theme', 'dark');
  expect(await bg(page)).toBe(DARK);
  expect(await themeColors(page)).toEqual(['#1E1E1E']);
  await expect(page.locator('meta[name="color-scheme"]')).toHaveAttribute('content', 'dark');
  expect((await page.context().cookies()).find((c) => c.name === 'theme').value).toBe('dark');

  // the server renders the choice, so the first paint already has the right colours
  const html = await (await page.request.get('/')).text();
  expect(html).toContain('<html lang="en" data-theme="dark" data-mode="advanced">');
  expect(html).toContain('<meta name="theme-color" content="#1E1E1E">');
  await page.reload();
  await expect(page.locator('input[name="theme"][value="dark"]')).toBeChecked();
  expect(await bg(page)).toBe(DARK);

  await page.locator('#menu-open').click();
  await page.locator('.segment', { hasText: 'Light' }).click();
  await page.emulateMedia({ colorScheme: 'dark' });
  expect(await bg(page)).toBe(LIGHT);
  expect(await themeColors(page)).toEqual(['#2A6FDB']);

  await page.locator('.segment', { hasText: 'System' }).click();
  expect(await bg(page)).toBe(DARK);
  expect(await themeColors(page)).toEqual(['#2A6FDB (prefers-color-scheme: light)', '#1E1E1E (prefers-color-scheme: dark)']);
  await expect(page.locator('meta[name="color-scheme"]')).toHaveAttribute('content', 'light dark');
});

test('an unknown theme cookie falls back to the system theme', async ({ page }) => {
  await page.context().addCookies([{ name: 'theme', value: 'purple', url: 'http://127.0.0.1:8864/' }]);
  await page.goto('/');
  await expect(page.locator('html')).toHaveAttribute('data-theme', 'system');
  await expect(page.locator('input[name="theme"][value="system"]')).toBeChecked();
});

test('cards fit a phone screen in two columns with large targets', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await page.goto('/');
  const boxes = await page.locator('#cards > .card:visible').evaluateAll((cs) => cs.map((c) => c.getBoundingClientRect().toJSON()));
  expect(boxes[0].y).toBe(boxes[1].y);
  expect(boxes[2].y).toBeGreaterThan(boxes[0].y);
  expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(390);
  const menuBtn = await page.locator('.card-menu-btn').first().boundingBox();
  expect(menuBtn.height).toBeGreaterThanOrEqual(44);
});

test('the hidden attribute wins over component classes', async ({ page }) => {
  await page.goto('/');
  await page.evaluate(() => {
    for (const [tag, cls] of [['button', 'btn btn-primary'], ['a', 'drawer-link'], ['span', 'segment']]) {
      const el = document.createElement(tag);
      el.className = cls;
      el.hidden = true;
      el.textContent = 'x';
      el.dataset.probe = '1';
      document.querySelector('main').append(el);
    }
  });
  for (const el of await page.locator('[data-probe]').all()) await expect(el).toBeHidden();
});

test('every picture sits uncropped on the white plate, inset and dimmed in dark mode (#126, #127)', async ({ page }) => {
  const plate = (el) => {
    const s = getComputedStyle(el.parentElement);
    return { fit: getComputedStyle(el).objectFit, colour: s.backgroundColor, filter: s.filter, inset: getComputedStyle(el.closest('.card-image')).paddingLeft };
  };
  await page.goto('/');
  const img = page.locator('.card[data-id="lego/31099"] .card-image-link img');
  expect(await img.evaluate(plate)).toEqual({ fit: 'contain', colour: 'rgb(255, 255, 255)', filter: 'none', inset: '0px' });
  await page.emulateMedia({ colorScheme: 'dark' });
  const style = await img.evaluate(plate);
  expect(style.fit).toBe('contain');
  expect(style.colour).toBe('rgb(255, 255, 255)');
  expect(style.filter).toBe('brightness(0.88)');
  expect(style.inset).toBe('8px');
  const thumb = await page.locator('.card[data-id="lego/31099"] .instruction img').first().evaluate((el) => getComputedStyle(el).objectFit);
  expect(thumb).toBe('contain');
});
