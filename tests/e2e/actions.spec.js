// The card menu: catalog links, rename, sold and delete, with their failure paths.
import { test, expect, resetData, readData, exists, log } from './fixtures.js';

const card = (page, id) => page.locator(`.card[data-id="lego/${id}"]`);

async function openMenu(page, id) {
  await card(page, id).locator('.card-menu-btn').click();
  await expect(card(page, id).locator('.card-menu-popover')).toBeVisible();
}

test('menus open one at a time and close on outside click and Escape', async ({ page }) => {
  await page.goto('/');
  await openMenu(page, '31099');
  await expect(card(page, '31099').locator('.card-menu-btn')).toHaveAttribute('aria-expanded', 'true');
  await expect(card(page, '31099')).toHaveClass(/menu-open/);
  await openMenu(page, '30640');
  await expect(card(page, '31099').locator('.card-menu-popover')).toBeHidden();
  await expect(card(page, '31099').locator('.card-menu-btn')).toHaveAttribute('aria-expanded', 'false');
  await card(page, '30640').locator('.card-menu-btn').click();
  await expect(card(page, '30640').locator('.card-menu-popover')).toBeHidden();
  await openMenu(page, '30640');
  await page.locator('#count').click();
  await expect(card(page, '30640').locator('.card-menu-popover')).toBeHidden();
  await openMenu(page, '30640');
  await page.keyboard.press('Escape');
  await expect(card(page, '30640').locator('.card-menu-popover')).toBeHidden();
  // a click on the card itself closes the menu too
  await openMenu(page, '30640');
  await card(page, '30640').locator('.card-title').click();
  await expect(card(page, '30640').locator('.card-menu-popover')).toBeHidden();
});

test('catalog links point at the set (ported from the shell tests)', async ({ page }) => {
  await page.goto('/');
  const links = card(page, '31099').locator('a.card-menu-item:not([download])');
  await expect(links).toHaveText(['LEGO.com', 'Instructions', 'BrickLink', 'Brickset', 'Rebrickable']);
  await expect(links.nth(2)).toHaveAttribute('href', 'https://www.bricklink.com/v2/catalog/catalogitem.page?S=31099-1');
  await expect(links.nth(0)).toHaveAttribute('target', '_blank');
});

test('an open menu is painted above the next row (ported from test_menu_stacking.sh)', async ({ page }) => {
  resetData({ extra: 12 });
  await page.goto('/');
  await openMenu(page, '7696');
  const item = card(page, '7696').locator('.card-delete');
  const box = await item.boundingBox();
  const hit = await page.evaluate(({ x, y }) => document.elementFromPoint(x, y)?.className, { x: box.x + box.width / 2, y: box.y + box.height / 2 });
  expect(hit).toContain('card-delete');
});

test('rename saves to set.txt, and cancel or Escape keep the name', async ({ page }) => {
  await page.goto('/');
  await openMenu(page, '30640');
  await card(page, '30640').locator('.card-rename').click();
  const input = card(page, '30640').locator('.rename-input');
  await expect(input).toBeFocused();
  await input.fill('  Pug <the> "Great"  ');
  await input.press('Enter');
  await expect(card(page, '30640').locator('.card-title')).toHaveText('Pug <the> "Great"');
  await expect(page.locator('#status')).toHaveText('Renamed set 30640');
  expect(readData('sets/lego/30640/set.txt')).toContain('name: Pug <the> "Great"\n');
  expect(readData('sets/lego/30640/name.txt')).toBe('Cute Pug\n');
  await page.locator('#search').fill('great');
  await expect(page.locator('#cards > .card:visible')).toHaveCount(1);
  await page.locator('#search').fill('');

  await openMenu(page, '31099');
  await card(page, '31099').locator('.card-rename').click();
  await card(page, '31099').locator('.rename-input').fill('Other');
  await card(page, '31099').locator('.rename-cancel').click();
  await expect(card(page, '31099').locator('.card-title')).toHaveText('Propellerflugzeug');

  await openMenu(page, '31099');
  await card(page, '31099').locator('.card-rename').click();
  await card(page, '31099').locator('.rename-input').press('Escape');
  await expect(card(page, '31099').locator('.card-title')).toHaveText('Propellerflugzeug');

  // unchanged or empty names do not call the server
  await openMenu(page, '31099');
  await card(page, '31099').locator('.card-rename').click();
  await card(page, '31099').locator('.rename-input').fill('   ');
  await card(page, '31099').locator('.rename-save').click();
  await expect(card(page, '31099').locator('.card-title')).toHaveText('Propellerflugzeug');
  // a second rename while one is open is ignored
  await openMenu(page, '31099');
  await card(page, '31099').locator('.card-rename').click();
  await openMenu(page, '31099');
  await card(page, '31099').locator('.card-rename').click();
  await expect(card(page, '31099').locator('.rename-form')).toHaveCount(1);
  await card(page, '31099').locator('.rename-input').press('Enter');
  await expect(card(page, '31099').locator('.card-title')).toHaveText('Propellerflugzeug');
});

test('rename failures keep the form open with the error', async ({ page }) => {
  await page.goto('/');
  await page.route('**/api.php?action=rename', (route) => route.fulfill({ status: 400, json: { ok: false, error: 'Could not write set.txt' } }), { times: 1 });
  await openMenu(page, '30640');
  await card(page, '30640').locator('.card-rename').click();
  await card(page, '30640').locator('.rename-input').fill('New');
  await card(page, '30640').locator('.rename-save').click();
  await expect(page.locator('#status')).toHaveText('Could not write set.txt');
  await expect(page.locator('#status')).toHaveClass(/err/);
  await expect(card(page, '30640').locator('.rename-input')).toBeEnabled();
  await page.route('**/api.php?action=rename', (route) => route.fulfill({ status: 500, json: { ok: false } }), { times: 1 });
  await card(page, '30640').locator('.rename-save').click();
  await expect(page.locator('#status')).toHaveText('Rename failed.');
  await page.route('**/api.php?action=rename', (route) => route.abort(), { times: 1 });
  await card(page, '30640').locator('.rename-save').click();
  await expect(page.locator('#status')).toContainText('Network error:');
  await card(page, '30640').locator('.rename-save').click();
  await expect(card(page, '30640').locator('.card-title')).toHaveText('New');
});

test('mark as sold and back, with the date', async ({ page }) => {
  await page.goto('/');
  await openMenu(page, '30640');
  await expect(card(page, '30640').locator('.card-sold')).toHaveText('Mark as sold');
  await card(page, '30640').locator('.card-sold').click();
  await expect(page.locator('#status')).toHaveText('Marked set 30640 as sold');
  await expect(card(page, '30640')).toBeHidden();
  await expect(page.locator('#count')).toHaveText('2 sets');
  await expect(page.locator('#sold-count')).toHaveText('(2)');
  const today = new Date().toISOString().slice(0, 10);
  expect(readData('sets/lego/30640/set.txt')).toMatch(/^sold: \d{4}-\d\d-\d\d$/m);

  await page.locator('#show-sold').check();
  await expect(card(page, '30640').locator('.sold-badge')).toHaveText('Sold');
  await expect(card(page, '30640').locator('.card-sold-on')).toContainText('Sold 20');
  await openMenu(page, '30640');
  await expect(card(page, '30640').locator('.card-sold')).toHaveText('Mark as not sold');
  await card(page, '30640').locator('.card-sold').click();
  await expect(page.locator('#status')).toHaveText('Set 30640 is no longer marked as sold');
  await expect(card(page, '30640').locator('.sold-badge')).toHaveCount(0);
  await expect(card(page, '30640').locator('.card-sold-on')).toHaveCount(0);
  expect(readData('sets/lego/30640/set.txt')).not.toContain('sold:');
  expect(today).toMatch(/^\d{4}/);

  // sold without a date: badge but no date line
  await page.route('**/api.php?action=sold', (route) => route.fulfill({ json: { ok: true, sold: true, sold_on: null } }), { times: 1 });
  await openMenu(page, '30640');
  await card(page, '30640').locator('.card-sold').click();
  await expect(card(page, '30640').locator('.sold-badge')).toHaveCount(1);
  await expect(card(page, '30640').locator('.card-sold-on')).toHaveCount(0);
});

test('sold failures are reported', async ({ page }) => {
  await page.goto('/');
  await page.route('**/api.php?action=sold', (route) => route.fulfill({ status: 400, json: { ok: false, error: 'Set not found' } }), { times: 1 });
  await openMenu(page, '30640');
  await card(page, '30640').locator('.card-sold').click();
  await expect(page.locator('#status')).toHaveText('Set not found');
  await page.route('**/api.php?action=sold', (route) => route.fulfill({ status: 500, json: { ok: false } }), { times: 1 });
  await openMenu(page, '30640');
  await card(page, '30640').locator('.card-sold').click();
  await expect(page.locator('#status')).toHaveText('Could not update sold status. See log.');
  await page.route('**/api.php?action=sold', (route) => route.abort(), { times: 1 });
  await openMenu(page, '30640');
  await card(page, '30640').locator('.card-sold').click();
  await expect(page.locator('#status')).toContainText('Network error:');
  await expect(card(page, '30640')).not.toHaveClass(/is-sold/);
});

test('delete asks first and removes the folder', async ({ page }) => {
  await page.goto('/');
  page.once('dialog', (d) => d.dismiss());
  await openMenu(page, '30640');
  await card(page, '30640').locator('.card-delete').click();
  await expect(card(page, '30640')).toBeVisible();
  expect(exists('sets/lego/30640')).toBe(true);

  let message = '';
  page.once('dialog', (d) => { message = d.message(); d.accept(); });
  await openMenu(page, '30640');
  await card(page, '30640').locator('.card-delete').click();
  await expect(card(page, '30640')).toHaveCount(0);
  expect(message).toBe('Delete set 30640? This removes the downloaded files.');
  await expect(page.locator('#status')).toHaveText('Deleted set 30640');
  await expect(page.locator('#count')).toHaveText('2 sets');
  expect(exists('sets/lego/30640')).toBe(false);
  expect(log()).toContain('[api] deleted set lego/30640');
});

test('delete failures keep the card', async ({ page }) => {
  await page.goto('/');
  page.on('dialog', (d) => d.accept());
  await page.route('**/api.php?action=delete', (route) => route.fulfill({ status: 400, json: { ok: false, error: 'Could not delete all files of the set' } }), { times: 1 });
  await openMenu(page, '30640');
  await card(page, '30640').locator('.card-delete').click();
  await expect(page.locator('#status')).toHaveText('Could not delete all files of the set');
  await expect(card(page, '30640')).not.toHaveClass(/deleting/);
  await page.route('**/api.php?action=delete', (route) => route.fulfill({ status: 500, json: { ok: false } }), { times: 1 });
  await openMenu(page, '30640');
  await card(page, '30640').locator('.card-delete').click();
  await expect(page.locator('#status')).toHaveText('Delete failed. See log.');
  await page.route('**/api.php?action=delete', (route) => route.abort(), { times: 1 });
  await openMenu(page, '30640');
  await card(page, '30640').locator('.card-delete').click();
  await expect(page.locator('#status')).toContainText('Network error:');
  await expect(card(page, '30640').locator('.card-delete')).toBeEnabled();
  expect(exists('sets/lego/30640')).toBe(true);
});
