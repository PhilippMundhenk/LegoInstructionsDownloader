// Minifigures (#31): from the sets owned and loose ones, with pictures, searchable, lost ones marked.
import { mkdirSync, writeFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { test, expect, readData, exists, DATA, API_HEADERS, axe, reloadedBy } from './fixtures.js';

const PNG = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', 'base64');
import { SIM_PORT } from '../../playwright.config.js';

async function withFigures(page) {
  writeFileSync(resolve(DATA, 'config.json'), JSON.stringify({ catalog: { base_url: `http://127.0.0.1:${SIM_PORT}/media/downloads` } }));
  const post = (action, form) => page.request.post(`/parts-api.php?action=${action}`, { headers: API_HEADERS, form });
  expect((await (await page.request.post('/api.php?action=catalog_refresh', { headers: API_HEADERS })).json()).result).toBe('updated');
  return post;
}

test('minifigures from sets and loose ones, searched, filtered and marked lost', async ({ page }) => {
  const post = await withFigures(page);
  // none of the sets has figures: a pilot from the catalog and an own figure, both loose
  const pilot = await (await post('fig_add', { catalog: 'fig-000002', quantity: '2', source: 'Gift', date: '2026-08-14' })).json();
  expect(pilot.slug).toBe('sample-pilot-blue');
  await post('fig_add', { name: 'Astronaut', source: 'LEGOLAND' });

  await page.goto('/minifigs.php');
  await expect(page.locator('.count')).toHaveText('3 minifigures, 0 lost');
  const pilotRow = page.locator('.fig-row', { hasText: 'Sample Pilot, Blue' });
  await expect(pilotRow.locator('img')).toHaveJSProperty('complete', true);
  expect(await pilotRow.locator('img').evaluate((img) => img.naturalWidth)).toBeGreaterThan(1);
  await expect(page.locator('.fig-row', { hasText: 'Astronaut' }).locator('.part-img--none')).toHaveCount(1);

  await page.locator('#minifigs-search').fill('astro');
  await expect(page.locator('.fig-row:visible')).toHaveCount(1);
  await page.locator('#minifigs-search').fill('nobody');
  await expect(page.locator('#minifigs-none')).toBeVisible();
  await page.locator('#minifigs-search').fill('');
  await page.locator('#minifigs-source').selectOption('loose');
  await expect(page.locator('.fig-row:visible')).toHaveCount(2);

  await pilotRow.getByRole('button', { name: 'Lost' }).click();
  await expect(page.locator('.count')).toHaveText('3 minifigures, 1 lost');
  await pilotRow.getByRole('spinbutton').fill('2');
  await pilotRow.getByRole('spinbutton').press('Tab');
  await expect(page.locator('.count')).toHaveText('3 minifigures, 2 lost');
  expect(readData('loose-minifigs/sample-pilot-blue/minifig.txt')).toContain('lost: 2\n');
  // the filter stays after the list is fetched again
  await expect(page.locator('.fig-row:visible')).toHaveCount(2);
  await page.locator('#minifigs-source').selectOption('lost');
  await expect(page.locator('.fig-row:visible')).toHaveCount(1);
  await pilotRow.getByRole('button', { name: 'Lost' }).click();
  await expect(page.locator('#minifigs-none')).toBeVisible();
  expect(readData('loose-minifigs/sample-pilot-blue/minifig.txt')).not.toContain('lost:');
});

test('add a loose minifigure on the Minifigures tab, find it by its own name, edit every field (#131, #143)', async ({ page }) => {
  await withFigures(page);
  await page.goto('/minifigs.php');
  await expect(page.locator('.minifigs-how')).toContainText('found automatically');
  const add = page.locator('form[data-action="fig_add"]');
  // the number field is empty and has no example that looks like a value (#143)
  await expect(add.locator('input[name="catalog"]')).toHaveValue('');
  await expect(add.locator('input[name="catalog"]')).not.toHaveAttribute('placeholder', /.+/);
  await expect(page.locator('.field-help').first()).toContainText('fig-012345');
  await add.getByLabel('Name').fill('Astronaut with my name');
  await add.getByLabel('Source').fill('Minifigure station');
  await add.getByLabel('Note').fill('birthday');
  await add.locator('input[name="photo"]').setInputFiles({ name: 'front.png', mimeType: 'image/png', buffer: PNG });
  await reloadedBy(page, () => add.getByRole('button', { name: 'Add minifigure' }).click());
  expect(readData('loose-minifigs/astronaut-with-my-name/minifig.txt')).toContain('catalog: \n');
  await expect(page.locator('.fig-row')).toHaveCount(1);
  for (const q of ['astronaut', 'name my', 'STATION', 'birthday', 'Minifigure Station astronaut']) {
    await page.locator('#minifigs-search').fill(q);
    await expect(page.locator('.fig-row:visible'), q).toHaveCount(1);
  }
  await page.locator('#minifigs-source').selectOption('loose');
  await expect(page.locator('.fig-row:visible')).toHaveCount(1);
  await page.locator('#minifigs-search').fill('');
  const card = page.locator('.loose-fig', { hasText: 'Astronaut' });
  await expect(card.locator('.loose-badge')).toHaveText('custom');
  expect(await card.locator('img.loose-photo').evaluate((img) => img.naturalWidth)).toBe(1);

  // parts through the picker
  await card.locator('form[data-action="fig_part_add"] input[name="part"]').fill('3626c');
  await card.locator('form[data-action="fig_part_add"] select[name="color"]').selectOption({ label: 'Yellow' });
  await reloadedBy(page, () => card.locator('form[data-action="fig_part_add"]').getByRole('button', { name: 'Add' }).click());
  await expect(page.locator('.loose-fig', { hasText: 'Astronaut' }).locator('.correction')).toContainText('Minifig Head');

  // every field can be changed afterwards
  const edit = page.locator('.loose-fig', { hasText: 'Astronaut' }).locator('form[data-action="fig_update"]');
  await page.locator('.loose-fig', { hasText: 'Astronaut' }).locator('summary').click();
  await edit.locator('input[name="catalog"]').fill('fig-000002');
  await edit.locator('input[name="name"]').fill('Cosmonaut');
  await edit.locator('input[name="quantity"]').fill('2');
  await edit.locator('input[name="source"]').fill('Gift');
  await edit.locator('input[name="date"]').fill('2026-08-14');
  await edit.locator('input[name="note"]').fill('signed');
  await edit.locator('input[name="remove_photo"]').check();
  await reloadedBy(page, () => edit.getByRole('button', { name: 'Save' }).click());
  const text = readData('loose-minifigs/astronaut-with-my-name/minifig.txt');
  for (const line of ['name: Cosmonaut\n', 'catalog: fig-000002\n', 'quantity: 2\n', 'source: Gift\n', 'date: 2026-08-14\n', 'note: signed\n']) expect(text).toContain(line);
  expect(text).not.toContain('photo:');
  expect(exists('loose-minifigs/astronaut-with-my-name/photo.png')).toBe(false);
  expect(readData('loose-minifigs/astronaut-with-my-name/parts.tsv')).toContain('3626c\t14\t1');
  await expect(page.locator('.fig-row', { hasText: 'Cosmonaut' }).locator('.qty')).toHaveText('2');
  await page.locator('#minifigs-search').fill('cosmonaut');
  await expect(page.locator('.fig-row:visible')).toHaveCount(1);

  // an unknown catalog number is refused, with a hint
  const again = page.locator('.loose-fig', { hasText: 'Cosmonaut' });
  await again.locator('summary').click();
  await again.locator('input[name="catalog"]').fill('fig-999999');
  await again.getByRole('button', { name: 'Save' }).click();
  await expect(again.locator('form[data-action="fig_update"] .form-status')).toHaveText(/^Could not save: The catalog has no minifigure fig-999999\. Leave the number empty/);
  await page.goto('/parts.php');
  await expect(page.locator('.part-row', { hasText: '3626c' }).locator('.part-sets')).toContainText('Cosmonaut ×1');

  // removing a part and deleting the figure
  await page.goto('/minifigs.php');
  await page.locator('.loose-fig', { hasText: 'Cosmonaut' }).locator('.correction').getByRole('button', { name: 'Remove' }).click();
  await expect(page.locator('.loose-fig .correction')).toHaveCount(0);
  page.once('dialog', (dialog) => dialog.accept());
  await page.locator('.loose-fig', { hasText: 'Cosmonaut' }).getByRole('button', { name: 'Delete' }).click();
  await expect(page.locator('.loose-fig')).toHaveCount(0);
});

test('a hand-written figure that carries the old example number is listed and found by its own name (#143)', async ({ page }) => {
  await withFigures(page);
  mkdirSync(resolve(DATA, 'loose-minifigs/my-pirate'), { recursive: true });
  writeFileSync(resolve(DATA, 'loose-minifigs/my-pirate/minifig.txt'), 'name: My Pirate\ncatalog: fig-000001\nquantity: 1\n');
  await page.goto('/minifigs.php');
  await expect(page.locator('.fig-row', { hasText: 'My Pirate' })).toHaveCount(1);
  await page.locator('#minifigs-search').fill('pirate');
  await expect(page.locator('.fig-row:visible')).toHaveCount(1);
});

test('a figure of a set is lost through the set\'s missing parts', async ({ page }) => {
  await withFigures(page);
  // 31099 has no figures; a hand-written parts list gives it one
  writeFileSync(resolve(DATA, 'sets/lego/31099/parts.tsv'), 'part\tcolor\tquantity\tspare\tkind\nfig-000001\t-\t1\t0\tminifig\n');
  await page.goto('/minifigs.php');
  const knight = page.locator('.fig-row', { hasText: 'Sample Knight' });
  await expect(knight.getByRole('link', { name: /^31099/ })).toHaveAttribute('href', 'set.php?id=lego%2F31099');
  await knight.getByRole('button', { name: 'Lost' }).click();
  await expect(knight.locator('.missing-count')).toHaveText('1 lost');
  expect(readData('sets/lego/31099/missing.tsv')).toMatch(/^fig-000001\t-\t1\t0\tminifig\t/m);
  await page.goto('/missing.php');
  await expect(page.locator('.missing-set .part-name')).toHaveText('Sample Knight');
});

test('errors while marking are shown, the server refuses too many', async ({ page }) => {
  const post = await withFigures(page);
  await post('fig_add', { name: 'Astronaut' });
  await page.goto('/minifigs.php');
  await page.route(/action=fig_lost/, (route) => route.fulfill({ status: 400, json: { ok: false, error: 'At most 1 can be lost' } }));
  await page.getByRole('button', { name: 'Lost' }).click();
  await expect(page.locator('#minifigs-status')).toHaveText('Could not save: At most 1 can be lost');
  await page.unroute(/action=fig_lost/);
  await page.route(/action=fig_lost/, (route) => route.abort());
  await page.getByRole('button', { name: 'Lost' }).click();
  await expect(page.locator('#minifigs-status')).toHaveText(/^Network error/);
  const res = await post('fig_lost', { fig: 'astronaut', quantity: '2' });
  expect([res.status(), (await res.json()).error]).toEqual([400, 'At most 1 can be lost']);
  expect((await post('fig_lost', { fig: '../sets', quantity: '1' })).status()).toBe(400);
  expect((await page.request.get('/part-image.php?fig=../x')).status()).toBe(400);
});

test('no minifigures yet', async ({ page }) => {
  await page.goto('/minifigs.php');
  await expect(page.locator('.empty')).toHaveText(/^No minifigures yet/);
});

for (const theme of ['light', 'dark']) {
  test(`minifigures are accessible: ${theme}`, async ({ page }) => {
    const post = await withFigures(page);
    await post('fig_add', { catalog: 'fig-000002', quantity: '2' });
    await post('fig_lost', { fig: 'sample-pilot-blue', quantity: '1' });
    await page.emulateMedia({ colorScheme: theme });
    await page.goto('/minifigs.php');
    await axe(page, `minifigures ${theme}`);
  });
}

test.describe('simple mode', () => {
  test.use({ mode: 'simple' });

  test('shows the figures and what is lost, but nothing to change', async ({ page }) => {
    // the fixture data is written directly: simple mode cannot add or mark anything
    mkdirSync(resolve(DATA, 'loose-minifigs/astronaut'), { recursive: true });
    writeFileSync(resolve(DATA, 'loose-minifigs/astronaut/minifig.txt'), 'name: Astronaut\nquantity: 1\nlost: 1\n');
    await page.goto('/minifigs.php');
    await expect(page.locator('.missing-count')).toHaveText('1 lost');
    await expect(page.getByRole('button', { name: 'Lost' })).toHaveCount(0);
    const res = await page.request.post('/parts-api.php?action=fig_lost', { headers: API_HEADERS, form: { fig: 'astronaut', quantity: '0' } });
    expect([res.status(), (await res.json()).kind]).toEqual([403, 'simple_mode']);
    expect(readData('loose-minifigs/astronaut/minifig.txt')).toContain('lost: 1\n');
  });
});
