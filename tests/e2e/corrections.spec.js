// Manual part corrections (#47): spares and adjustments of a set, loose parts lots with imports,
// loose minifigures with a photo; everything ends up in the parts library.
import { writeFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { test, expect, readData, exists, DATA, API_HEADERS, axe } from './fixtures.js';
import { SIM_PORT } from '../../playwright.config.js';

const PNG = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', 'base64');

async function withCatalog(page) {
  writeFileSync(resolve(DATA, 'config.json'), JSON.stringify({ catalog: { base_url: `http://127.0.0.1:${SIM_PORT}/media/downloads` } }));
  const res = await page.request.post('/api.php?action=catalog_refresh', { headers: API_HEADERS });
  expect((await res.json()).result).toBe('updated');
}

// The page posts to parts-api.php and then swaps the server-rendered [data-refresh] region in. Until
// that swap happened, the old elements are still on the page: a checkbox shows the state the click
// just gave it, and anything typed into a form meanwhile is lost with the swap (#106). So mark the
// region before the action and wait until it was replaced and the save response was OK.
async function savedBy(page, action) {
  await page.locator('[data-refresh]').evaluate((el) => { el.dataset.stale = '1'; });
  const saved = page.waitForResponse((res) => res.url().includes('parts-api.php') && res.request().method() === 'POST');
  await action();
  expect((await saved).ok()).toBe(true);
  await expect(page.locator('[data-refresh][data-stale]')).toHaveCount(0);
}

const summary = (page) => page.locator('#parts-summary');

test('spares and adjustments of a set', async ({ page }) => {
  await withCatalog(page);
  // 10002 comes with a spare 3024 in black
  expect((await (await page.request.post('/api.php?action=download', { headers: API_HEADERS, form: { set_id: '10002' } })).json()).ok).toBe(true);
  await page.goto('/parts.php');
  await expect(summary(page)).toHaveText('8 different parts, 24 pieces');

  await page.goto('/set.php?id=lego%2F10002');
  const spares = page.getByLabel('Count the spare parts from the box');
  await expect(spares).toBeChecked();
  await savedBy(page, () => spares.uncheck());
  await expect(page.getByLabel('Count the spare parts from the box')).not.toBeChecked();
  expect(readData('sets/lego/10002/set.txt')).toContain('spares: no\n');

  const form = page.locator('form[data-action="adjust_add"]');
  await form.locator('input[name="part"]').fill('plate');
  await expect(form.locator('.part-picker-results li')).toHaveCount(3);
  await form.locator('input[name="part"]').fill('3024');
  await form.locator('select[name="color"]').selectOption({ label: 'Black' });
  await form.locator('input[name="quantity"]').fill('-1');
  await form.locator('input[name="note"]').fill('lost under the sofa');
  await savedBy(page, () => form.getByRole('button', { name: 'Add' }).click());
  await expect(page.locator('.correction')).toHaveCount(1);
  await expect(page.locator('.correction')).toContainText('-1');
  await expect(page.locator('.correction')).toContainText('lost under the sofa');
  expect(readData('sets/lego/10002/parts-adjust.tsv')).toContain('3024\t0\t-1\t0\tpart\tlost under the sofa\t');

  await page.goto('/parts.php');
  await expect(summary(page)).toHaveText('8 different parts, 22 pieces');
  await expect(page.locator('.part-row', { hasText: '3024' }).filter({ hasText: 'Black' }).locator('.corrected')).toHaveText('corrected');

  await page.goto('/set.php?id=lego%2F10002');
  await savedBy(page, () => page.locator('.correction').getByRole('button', { name: 'Remove' }).click());
  await expect(page.locator('.correction')).toHaveCount(0);
  await savedBy(page, () => page.getByLabel('Count the spare parts from the box').check());
  await expect(page.getByLabel('Count the spare parts from the box')).toBeChecked();
});

test('loose parts lots, imports and deleting', async ({ page }) => {
  await withCatalog(page);
  await page.goto('/');
  await page.getByRole('link', { name: 'Loose parts' }).click();
  await expect(page.getByText('No lots yet.')).toBeVisible();

  const create = page.locator('form[data-action="lot_create"]');
  await create.getByLabel('Name').fill('Pick a Brick');
  await create.getByLabel('Source').fill('Store');
  await create.getByLabel('Date').fill('2026-11-20');
  await create.getByRole('button', { name: 'Create lot' }).click();
  const lot = page.locator('.loose-lot', { hasText: 'Pick a Brick' });
  await expect(lot).toContainText('Store · 2026-11-20 · 0 pieces');
  await lot.locator('input[name="part"]').fill('3001');
  await lot.locator('select[name="color"]').selectOption({ label: 'Red' });
  await lot.locator('input[name="quantity"]').fill('5');
  await lot.getByRole('button', { name: 'Add' }).click();
  await expect(page.locator('.loose-lot', { hasText: 'Pick a Brick' }).locator('.correction')).toContainText('Brick 2 x 4');
  expect(exists('loose-parts/2026-11-pick-a-brick.tsv')).toBe(true);

  const imp = page.locator('form[data-action="lot_import"]');
  await imp.locator('input[name="file"]').setInputFiles({ name: 'order.xml', mimeType: 'text/xml', buffer: Buffer.from('<INVENTORY><ITEM><ITEMTYPE>P</ITEMTYPE><ITEMID>3023</ITEMID><COLOR>86</COLOR><MINQTY>7</MINQTY></ITEM></INVENTORY>') });
  await imp.getByRole('button', { name: 'Import' }).click();
  await expect(page.locator('.loose-lot', { hasText: 'order' })).toContainText('7 pieces');

  await page.goto('/parts.php');
  await expect(page.locator('.part-row', { hasText: '3001' }).filter({ hasText: 'Red' }).locator('.part-sets')).toContainText('Pick a Brick ×5');
  await page.locator('#parts-set').selectOption({ label: 'Loose: order' });
  await expect(page.locator('.part-row:visible')).toHaveCount(1);

  await page.goto('/loose.php');
  await imp.locator('input[name="file"]').setInputFiles({ name: 'broken.csv', mimeType: 'text/csv', buffer: Buffer.from('nothing here\n') });
  await imp.getByRole('button', { name: 'Import' }).click();
  await expect(imp.locator('.form-status')).toHaveText(/^Could not save: broken\.csv: Not a Rebrickable CSV/);
  await expect(imp.locator('.form-status')).toHaveClass(/err/);

  page.once('dialog', (dialog) => dialog.dismiss());
  await page.locator('.loose-lot', { hasText: 'order' }).getByRole('button', { name: 'Delete' }).click();
  await expect(page.locator('.loose-lot')).toHaveCount(2);
  page.once('dialog', (dialog) => dialog.accept());
  await page.locator('.loose-lot', { hasText: 'order' }).getByRole('button', { name: 'Delete' }).click();
  await expect(page.locator('.loose-lot')).toHaveCount(1);
  await page.locator('.loose-lot .correction').getByRole('button', { name: 'Remove' }).click();
  await expect(page.locator('.loose-lot')).toContainText('0 pieces');
});

test('loose minifigures: custom with a photo and parts, and from the catalog', async ({ page }) => {
  await withCatalog(page);
  await page.goto('/loose.php');
  const add = page.locator('form[data-action="fig_add"]');
  await add.getByLabel('Name').fill('Astronaut with my name');
  await add.getByLabel('Source').fill('LEGOLAND Minifigure Factory');
  await add.locator('input[name="photo"]').setInputFiles({ name: 'front.png', mimeType: 'image/png', buffer: PNG });
  await add.getByRole('button', { name: 'Add minifigure' }).click();
  const fig = page.locator('.loose-fig', { hasText: 'Astronaut' });
  await expect(fig.locator('.loose-badge')).toHaveText('custom');
  expect(await fig.locator('img.loose-photo').evaluate((img) => img.naturalWidth)).toBe(1);
  await fig.locator('input[name="part"]').fill('3626c');
  await fig.locator('select[name="color"]').selectOption({ label: 'Yellow' });
  await fig.getByRole('button', { name: 'Add' }).click();
  await expect(page.locator('.loose-fig', { hasText: 'Astronaut' }).locator('.correction')).toContainText('Minifig Head');

  await add.locator('input[name="catalog"]').fill('fig-000002');
  await add.getByRole('button', { name: 'Add minifigure' }).click();
  await expect(page.locator('.loose-fig', { hasText: 'Sample Pilot' })).toContainText("Counts with the catalog's parts");
  await add.locator('input[name="catalog"]').fill('fig-999999');
  await add.getByRole('button', { name: 'Add minifigure' }).click();
  await expect(add.locator('.form-status')).toHaveText('Could not save: The catalog has no minifigure fig-999999');

  await page.goto('/parts.php');
  await expect(page.locator('.part-row', { hasText: '3626c' }).locator('.part-sets')).toContainText('Astronaut with my name ×1, Sample Pilot, Blue ×1');

  await page.goto('/loose.php');
  await page.locator('.loose-fig', { hasText: 'Astronaut' }).locator('.correction').getByRole('button', { name: 'Remove' }).click();
  await expect(page.locator('.loose-fig', { hasText: 'Astronaut' }).locator('.correction')).toHaveCount(0);
  page.once('dialog', (dialog) => dialog.accept());
  await page.locator('.loose-fig', { hasText: 'Astronaut' }).getByRole('button', { name: 'Delete' }).click();
  await expect(page.locator('.loose-fig')).toHaveCount(1);
});

test('the part picker: element ID, words, minifigure categories, colours of the part', async ({ page }) => {
  await withCatalog(page);
  await page.request.post('/parts-api.php?action=lot_create', { headers: API_HEADERS, form: { name: 'Lot', date: '2026-11-01' } });
  await page.goto('/loose.php');
  const lot = page.locator('.loose-lot');
  const input = lot.locator('input[name="part"]');
  const colors = lot.locator('select[name="color"] option');
  await expect(lot.locator('.part-picker-help')).toContainText('element ID');

  // an element ID fills in the part and its colour
  await input.fill('300121');
  const item = lot.locator('.part-picker-item');
  await expect(item).toHaveCount(1);
  await expect(item).toContainText('Element ID 300121');
  await item.click();
  await expect(input).toHaveValue('3001');
  await expect(lot.locator('select[name="color"]')).toHaveValue('4');
  await expect(lot.locator('.part-picker-chosen')).toHaveText('Chosen: 3001 Brick 2 x 4');
  // only the colours the part exists in (and "no colour")
  await expect(colors).toHaveText(['Black', 'Blue', 'Light Bluish Gray', 'Red', 'Yellow', 'No colour']);
  await savedBy(page, () => lot.getByRole('button', { name: 'Add' }).click());
  await expect(page.locator('.loose-lot .correction')).toContainText('Brick 2 x 4');
  await expect(page.locator('.loose-lot .correction .part-color')).toHaveText('Red');
  expect(readData('loose-parts/2026-11-lot.tsv')).toContain('3001\t4\t1\t0\tpart');

  // words in any order and a colour word
  await input.fill('legs minifig');
  await expect(lot.locator('.part-picker-item')).toHaveCount(1);
  await expect(lot.locator('.part-picker-item')).toContainText('970c00');
  await input.fill('3001 yellow');
  await expect(lot.locator('.part-picker-item')).toContainText('3001');
  await lot.locator('.part-picker-item').click();
  await expect(lot.locator('select[name="color"]')).toHaveValue('14');
  await input.fill('zzz');
  await expect(lot.locator('.part-picker-none')).toHaveText('No part found.');

  // the minifigure categories come first, with pictures
  await input.fill('');
  await input.focus();
  await expect(lot.locator('.part-picker-cat')).toHaveText(['Minifig Heads', 'Minifig Upper Body', 'Minifig Lower Body']);
  await expect(lot.locator('.part-picker-cat img').first()).toHaveAttribute('src', /part-image\.php\?part=3626c/);
  await lot.locator('.part-picker-cat', { hasText: 'Minifig Heads' }).click();
  await lot.locator('.part-picker-item', { hasText: '3626c' }).click();
  await expect(colors).toHaveText(['Yellow', 'No colour']);
  await axe(page, 'part picker');
});

test('every parts row is one grid, the actions at the right', async ({ page }) => {
  await withCatalog(page);
  await page.request.post('/parts-api.php?action=lot_create', { headers: API_HEADERS, form: { name: 'Lot', date: '2026-11-01' } });
  await page.request.post('/parts-api.php?action=lot_add', { headers: API_HEADERS, form: { lot: '2026-11-lot', part: '3001', color: '4', quantity: '2' } });
  await page.request.post('/parts-api.php?action=lot_add', { headers: API_HEADERS, form: { lot: '2026-11-lot', part: '2780', color: '0', quantity: '1', note: 'a very long note that wraps inside its own column and never pushes the button away' } });
  await page.request.post('/parts-api.php?action=lot_add', { headers: API_HEADERS, form: { lot: '2026-11-lot', part: 'nosuchpart', color: '-', quantity: '1' } });
  await page.goto('/loose.php');
  await expect(page.locator('.part-line')).toHaveCount(3);
  await expect(page.locator('.part-line-unknown')).toHaveText('unknown part');
  for (const size of [{ width: 1280, height: 800 }, { width: 390, height: 800 }]) {
    await page.setViewportSize(size);
    const rights = await page.locator('.part-line-actions button').evaluateAll((els) => els.map((el) => Math.round(el.getBoundingClientRect().right)));
    expect(new Set(rights).size).toBe(1);
  }
  await page.setViewportSize({ width: 1280, height: 800 });
  const lefts = await page.locator('.part-line .part-num').evaluateAll((els) => els.map((el) => Math.round(el.getBoundingClientRect().left)));
  expect(new Set(lefts).size).toBe(1);
});

test('a network error is shown', async ({ page }) => {
  await page.goto('/loose.php');
  await page.route(/parts-api\.php/, (route) => route.abort());
  const create = page.locator('form[data-action="lot_create"]');
  await create.getByLabel('Name').fill('x');
  await create.getByRole('button', { name: 'Create lot' }).click();
  await expect(create.locator('.form-status')).toHaveText(/^Network error/);
});

for (const theme of ['light', 'dark']) {
  test(`correction pages are accessible: ${theme}`, async ({ page }) => {
    await withCatalog(page);
    await page.request.post('/parts-api.php?action=lot_create', { headers: API_HEADERS, form: { name: 'Lot', date: '2026-11-01' } });
    await page.request.post('/parts-api.php?action=lot_add', { headers: API_HEADERS, form: { lot: '2026-11-lot', part: '3001', color: '4', quantity: '2' } });
    await page.request.post('/parts-api.php?action=fig_add', { headers: API_HEADERS, form: { catalog: 'fig-000001' } });
    await page.request.post('/parts-api.php?action=adjust_add', { headers: API_HEADERS, form: { set_id: 'lego/31099', part: '3001', color: '14', quantity: '1' } });
    await page.emulateMedia({ colorScheme: theme });
    await page.goto('/loose.php');
    await axe(page, `loose ${theme}`);
    await page.goto('/set.php?id=lego%2F31099');
    await axe(page, `set with corrections ${theme}`);
  });
}
