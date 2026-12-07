// Simple and advanced mode with the optional admin PIN (#14). Simple mode is the default and the
// server refuses every change that deletes or changes data in it, whatever the page shows.
import { writeFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { test, expect, exists, readData, log, DATA, API_HEADERS, axe, reloadedBy } from './fixtures.js';

test.use({ mode: 'simple' });

const form = (data) => ({ form: data, headers: API_HEADERS });
const pin = (value) => writeFileSync(resolve(DATA, 'config.json'), JSON.stringify({ admin: { pin: value } }));
const modeCookie = async (page) => (await page.context().cookies()).find((c) => c.name === 'studstash_mode');

async function pickMode(page, mode) {
  if (!(await page.locator('#drawer').isVisible())) await page.locator('#menu-open').click();
  await page.locator('.mode-switch .segment', { hasText: mode }).click();
}

test('simple mode is the default: add, browse and open, nothing that changes data', async ({ page }) => {
  await page.goto('/');
  await expect(page.locator('html')).toHaveAttribute('data-mode', 'simple');
  await expect(page.locator('#cards > .card:visible')).toHaveCount(3);
  await expect(page.locator('.card-menu')).toHaveCount(0);
  await expect(page.locator('#show-sold')).toHaveCount(0);
  await expect(page.locator('#add-open')).toBeVisible();
  await expect(page.locator('.card[data-id="lego/31099"] a.instruction').first()).toHaveAttribute('href', /^viewer\.php\?id=lego%2F31099/);
  // search still works, and the sold set stays hidden even with the old cookie
  await page.context().addCookies([{ name: 'show_sold', value: '1', url: 'http://127.0.0.1:8864/' }]);
  await page.reload();
  await expect(page.locator('.card[data-id="lego/30699"]')).toBeHidden();
  await page.locator('#search').fill('pug');
  await expect(page.locator('#count')).toHaveText('1 set');
  // larger targets for children
  const box = await page.locator('#search').boundingBox();
  expect(box.height).toBeGreaterThanOrEqual(48);
  await axe(page, 'simple mode');
});

test('the server refuses changes in simple mode', async ({ page }) => {
  await page.goto('/');
  for (const [action, data] of [['delete', { set_id: '30640' }], ['rename', { set_id: '30640', name: 'x' }], ['sold', { set_id: '30640', sold: '1' }], ['brand', { brand: 'acme', name: 'Acme' }], ['download', { set_id: '10002', source: 'lego.com' }], ['quantity', { set_id: '30640', quantity: '2' }], ['catalog_refresh', {}], ['backfill', {}]]) {
    const res = await page.request.post(`/api.php?action=${action}`, form(data));
    expect(res.status(), action).toBe(403);
    expect((await res.json()).kind, action).toBe('simple_mode');
  }
  expect(exists('sets/lego/30640')).toBe(true);
  expect(readData('sets/lego/30640/set.txt')).not.toContain('sold:');
  // a forged cookie value does not help
  await page.context().addCookies([{ name: 'studstash_mode', value: 'advanced.forged', url: 'http://127.0.0.1:8864/' }]);
  expect((await page.request.post('/api.php?action=delete', form({ set_id: '30640' }))).status()).toBe(403);
  // an owned set is not downloaded again in simple mode, even without only_new
  const again = await page.request.post('/api.php?action=download', form({ set_id: '30640' }));
  expect(again.status()).toBe(409);
  expect((await again.json()).owned['lego/30640'].name).toBe('Cute Pug');
  // a new set can be added
  expect((await page.request.post('/api.php?action=download', form({ set_id: '10002' }))).status()).toBe(200);
  expect(await (await page.request.get('/api.php?action=mode')).json()).toEqual({ ok: true, advanced: false, pin: false });
  // the set page shows the copies without the form, the catalog page without the update
  await page.goto('/set.php?id=lego/30640');
  await expect(page.locator('#quantity-form')).toHaveCount(0);
  await expect(page.locator('#quantity-shown')).toHaveText('1');
  await page.goto('/catalog.php');
  await expect(page.locator('#catalog-refresh')).toHaveCount(0);
  // part corrections and loose parts (#47, #81): no forms, and the server refuses them
  await expect(page.locator('.corrections-form')).toHaveCount(0);
  for (const [action, data] of [['lot_create', { name: 'Bulk lot' }], ['spares', { set_id: 'lego/30640', count: '0' }], ['fig_add', { name: 'A figure' }], ['fig_update', { fig: 'a-figure', name: 'B' }], ['lot_update', { lot: 'x', name: 'B' }], ['missing', { set_id: 'lego/30640', part: '3001', color: '4', count: '1' }]]) {
    const res = await page.request.post(`/parts-api.php?action=${action}`, form(data));
    expect(res.status(), action).toBe(403);
  }
  expect(exists('loose-parts')).toBe(false);
  await page.goto('/loose.php');
  await expect(page.locator('form.corrections-form')).toHaveCount(0);
  await page.goto('/minifigs.php');
  await expect(page.locator('form.corrections-form')).toHaveCount(0);
  await page.goto('/set.php?id=lego/30640');
  await expect(page.locator('.corrections-form')).toHaveCount(0);
  await expect(page.locator('.missing-toggle')).toHaveCount(0);
});

test('without a PIN the menu switches to advanced mode and back', async ({ page }) => {
  await page.goto('/');
  await expect(page.locator('input[name="mode"][value="simple"]')).toBeChecked();
  await reloadedBy(page, () => pickMode(page, 'Advanced'));
  await expect(page.locator('html')).toHaveAttribute('data-mode', 'advanced');
  await expect(page.locator('.card-menu').first()).toBeAttached();
  await expect(page.locator('#show-sold')).toBeVisible();
  const cookie = await modeCookie(page);
  expect([cookie.value, cookie.httpOnly, cookie.sameSite]).toEqual(['advanced', true, 'Strict']);
  expect(log()).toContain('[api] switched to advanced mode');
  // the change endpoints work now
  expect((await page.request.post('/api.php?action=sold', form({ set_id: '30640', sold: '1' }))).status()).toBe(200);
  await reloadedBy(page, () => pickMode(page, 'Simple'));
  await expect(page.locator('html')).toHaveAttribute('data-mode', 'simple');
  await expect(page.locator('.card-menu')).toHaveCount(0);
});

test('with a PIN, advanced mode needs it; a wrong PIN or Cancel keeps simple mode', async ({ page }) => {
  pin('2468');
  await page.goto('/');
  await expect(page.locator('.mode-switch')).toHaveAttribute('data-pin', '1');
  await pickMode(page, 'Advanced');
  await expect(page.locator('#pin-dialog')).toBeVisible();
  await expect(page.locator('#pin-input')).toBeFocused();
  await axe(page, 'PIN dialog');
  await page.locator('#pin-input').fill('1111');
  await page.locator('#pin-ok').click();
  await expect(page.locator('#pin-error')).toHaveText('That PIN is not right.');
  expect(log()).toContain('wrong admin PIN');
  await page.locator('#pin-cancel').click();
  await expect(page.locator('#pin-dialog')).toBeHidden();
  await expect(page.locator('input[name="mode"][value="simple"]')).toBeChecked();
  expect(await (await page.request.get('/api.php?action=mode')).json()).toEqual({ ok: true, advanced: false, pin: true });

  // the plain cookie of a PIN-less setup does not count once a PIN is set
  await page.context().addCookies([{ name: 'studstash_mode', value: 'advanced', url: 'http://127.0.0.1:8864/' }]);
  expect((await page.request.post('/api.php?action=delete', form({ set_id: '30640' }))).status()).toBe(403);

  // the click on Cancel closed the menu too
  await pickMode(page, 'Advanced');
  await page.locator('#pin-input').fill('2468');
  await reloadedBy(page, () => page.locator('#pin-input').press('Enter'));
  await expect(page.locator('html')).toHaveAttribute('data-mode', 'advanced');
  expect((await modeCookie(page)).value).toMatch(/^advanced\.[0-9a-f]{64}$/);
  expect((await page.request.post('/api.php?action=rename', form({ set_id: '30640', name: 'Pug' }))).status()).toBe(200);

  // a new PIN sends every browser back to simple mode
  pin('9999');
  await page.reload();
  await expect(page.locator('html')).toHaveAttribute('data-mode', 'simple');
  // a PIN written as a number in config.json counts too
  writeFileSync(resolve(DATA, 'config.json'), '{"admin": {"pin": 1357}}');
  expect((await page.request.post('/api.php?action=mode', form({ mode: 'advanced', pin: '1357' }))).status()).toBe(200);
});

test('switching fails cleanly when the server does not answer', async ({ page }) => {
  await page.goto('/');
  await page.route('**/api.php?action=mode', (route) => route.abort(), { times: 1 });
  await pickMode(page, 'Advanced');
  await expect(page.locator('#status')).toHaveText('The mode could not be switched. Try again.');
  await expect(page.locator('#status')).toHaveClass(/err/);
  await expect(page.locator('input[name="mode"][value="simple"]')).toBeChecked();
  await page.route('**/api.php?action=mode', (route) => route.fulfill({ status: 500, json: { ok: false } }), { times: 1 });
  await page.locator('.mode-switch .segment', { hasText: 'Advanced' }).click();
  await expect(page.locator('input[name="mode"][value="simple"]')).toBeChecked();
  expect((await page.request.post('/api.php?action=mode', form({ mode: 'expert' }))).status()).toBe(400);
});

test.describe('simple mode on every page (#130)', () => {
  test.use({ mode: 'simple' });

  // no disabled admin controls and no hint to switch to advanced mode in the page itself
  for (const url of ['/', '/catalog.php', '/ldraw.php', '/backup.php', '/settings.php', '/wishlist.php', '/tags.php', '/minifigs.php', '/parts.php', '/bins.php', '/loose.php', '/missing.php', '/build.php', '/stats.php', '/set.php?id=lego%2F31099', '/status.php', '/import.php']) {
    test(`${url} has no disabled controls`, async ({ page }) => {
      await page.goto(url);
      await expect(page.locator('main button:disabled, main input:disabled, main select:disabled, main textarea:disabled')).toHaveCount(0);
      await expect(page.locator('main')).not.toContainText(/advanced mode/i);
    });
  }
});
