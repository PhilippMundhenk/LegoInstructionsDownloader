// Part suggestions from a loose minifigure's photo (#142): opt-in, regions cut in the browser, one
// request per region to the fake Brickognize (tools/source-sim/BrickognizeSim.php), one tap to add.
// The photo is a synthetic drawing (tests/e2e/assets/minifig.png).
import { copyFileSync, mkdirSync, writeFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { test, expect, DATA, API_HEADERS, readData, log, axe, reloadedBy } from './fixtures.js';
import { SIM_PORT } from '../../playwright.config.js';

const SIM = `http://127.0.0.1:${SIM_PORT}`;

async function setup(page, photo = {}, extra = {}) {
  writeFileSync(resolve(DATA, 'config.json'), JSON.stringify({
    catalog: { base_url: `${SIM}/media/downloads` },
    photo_parts: { enabled: true, base_url: SIM, timeout: 2, delay_ms: 0, ...photo },
    ...extra,
  }));
  // the catalog is loaded in advanced mode, also for the simple mode test
  const res = await page.request.post('/api.php?action=catalog_refresh', { headers: { ...API_HEADERS, Cookie: 'studstash_mode=advanced' } });
  // a second setup in the same test finds the catalog current
  expect(['updated', 'current']).toContain((await res.json()).result);
  mkdirSync(resolve(DATA, 'loose-minifigs/knight'), { recursive: true });
  writeFileSync(resolve(DATA, 'loose-minifigs/knight/minifig.txt'), 'name: Knight\nquantity: 1\nphoto: photo.png\n');
  copyFileSync(resolve(import.meta.dirname, 'assets/minifig.png'), resolve(DATA, 'loose-minifigs/knight/photo.png'));
}

async function open(page) {
  await page.goto('/minifigs.php');
  const card = page.locator('#fig-knight');
  await card.getByText('Suggest parts from photo').click();
  await expect(card.locator('.photo-box').first()).toBeAttached();
  return card;
}

const left = (box) => box.evaluate((node) => parseFloat(node.style.left));

test('suggests parts per region, moves the boxes and adds a part with one tap', async ({ page }) => {
  await setup(page);
  const card = await open(page);
  await expect(card.locator('.photo-parts-note')).toContainText('go to 127.0.0.1 (Brickognize)');
  await expect(card.locator('.photo-box:visible')).toHaveCount(4);
  await axe(page, 'the open panel');

  // keyboard: move and resize; pointer: drag and pull the corner; reset puts them back
  const head = card.locator('.photo-box[data-region="head"]');
  const start = await left(head);
  await head.focus();
  await page.keyboard.press('ArrowRight');
  await page.keyboard.press('Shift+ArrowDown');
  await page.keyboard.press('a');
  expect(await left(head)).toBeGreaterThan(start);
  const torso = card.locator('.photo-box[data-region="torso"]');
  const before = await torso.boundingBox();
  await page.mouse.move(before.x + 30, before.y + 30);
  await page.mouse.down();
  await page.mouse.move(before.x + 10, before.y + 40);
  await page.mouse.up();
  await page.mouse.move(before.x + 60, before.y + 60);
  expect((await torso.boundingBox()).x).toBeLessThan(before.x);
  const handle = torso.locator('.photo-box-handle');
  const h = await handle.boundingBox();
  await page.mouse.move(h.x + 5, h.y + 5);
  await page.mouse.down();
  await page.mouse.move(h.x - 15, h.y - 10);
  await page.mouse.up();
  await card.getByRole('button', { name: 'Reset the boxes' }).click();
  expect(await left(head)).toBeCloseTo(start, 3);

  await card.getByRole('checkbox', { name: 'Accessory', exact: true }).check();
  await card.getByRole('checkbox', { name: 'Hair or headgear', exact: true }).uncheck();
  await expect(card.locator('.photo-box:visible')).toHaveCount(4);
  await card.getByRole('button', { name: 'Send to Brickognize' }).click();
  await expect(card.locator('.photo-parts-panel > .form-status')).toHaveText('Done. Tap Add on each part that fits.');
  const regions = card.locator('.photo-region');
  await expect(regions).toHaveCount(4);
  await expect(regions.nth(0)).toContainText('Head');
  await expect(regions.nth(0)).toContainText('Minifig Head');
  await expect(regions.nth(0)).toContainText('81 % sure');
  await expect(regions.nth(2)).toContainText('Minifig Legs');
  // the printed torso needs a Rebrickable key: Brickognize's words, a search and Google Lens
  const torsoResult = card.locator('.photo-region[data-region="torso"]');
  await expect(torsoResult).toContainText('No matching part found.');
  await expect(torsoResult).toContainText('Brickognize saw: Torso Sample Knight Pattern');
  await expect(torsoResult.getByRole('link', { name: 'Open Google Lens' })).toHaveAttribute('href', 'https://lens.google.com/');
  expect(await torsoResult.getByRole('link', { name: 'Save this piece' }).getAttribute('href')).toMatch(/^data:image\/jpeg;base64,/);
  await torsoResult.getByRole('button', { name: 'Search the catalog' }).click();
  await expect(card.locator('form[data-action="fig_part_add"] input[name="part"]')).toHaveValue('Torso Sample Knight Pattern');
  // a brick is no minifigure accessory
  await expect(card.locator('.photo-region[data-region="accessory"]')).toContainText('Brickognize saw: Brick 2 x 4');
  expect(log()).toContain('photo_suggest knight head: a crop went to 127.0.0.1');

  const add = regions.nth(0).getByRole('button', { name: 'Add' });
  await add.click();
  await expect(regions.nth(0).getByRole('button', { name: 'Added' })).toBeDisabled();
  expect(readData('loose-minifigs/knight/parts.tsv')).toContain('3626c');
  await reloadedBy(page, () => card.getByRole('button', { name: 'Show the added parts' }).click());
  await expect(page.locator('#fig-knight')).toContainText('Minifig Head');
});

test('a Rebrickable key finds the printed torso', async ({ page }) => {
  await setup(page, {}, { rebrickable: { api_key: 'sim-key', base_url: SIM }, http: { delay_ms: 0 } });
  const card = await open(page);
  for (const label of ['Hair or headgear', 'Head', 'Legs']) await card.getByRole('checkbox', { name: label, exact: true }).uncheck();
  await card.getByRole('button', { name: 'Send to Brickognize' }).click();
  await expect(card.locator('.photo-region[data-region="torso"]')).toContainText('Minifig Torso');
  await expect(card.locator('.photo-region[data-region="torso"]')).not.toContainText('Search the catalog');
});

test('Brickognize failing, slow or out of reach, and adding failing', async ({ page }) => {
  await setup(page, { base_url: `${SIM}/broken` });
  let card = await open(page);
  for (const label of ['Hair or headgear', 'Torso with arms', 'Legs', 'Head']) await card.getByRole('checkbox', { name: label, exact: true }).uncheck();
  await card.getByRole('button', { name: 'Send to Brickognize' }).click();
  await expect(card.locator('.photo-parts-panel > .form-status')).toHaveText('Choose at least one piece to send.');
  await card.getByRole('checkbox', { name: 'Head', exact: true }).check();
  await card.getByRole('button', { name: 'Send to Brickognize' }).click();
  await expect(card.locator('.photo-region')).toContainText('Head: Brickognize answered HTTP 500');
  await expect(card.locator('.photo-parts-panel > .form-status')).toHaveClass(/err/);

  await setup(page, { base_url: `${SIM}/slow`, timeout: 1 });
  card = await open(page);
  for (const label of ['Hair or headgear', 'Torso with arms', 'Legs']) await card.getByRole('checkbox', { name: label, exact: true }).uncheck();
  await card.getByRole('button', { name: 'Send to Brickognize' }).click();
  await expect(card.locator('.photo-region')).toContainText('Brickognize did not answer within 1 s', { timeout: 10000 });

  await setup(page, { base_url: `${SIM}/poor` });
  card = await open(page);
  for (const label of ['Hair or headgear', 'Torso with arms', 'Legs']) await card.getByRole('checkbox', { name: label, exact: true }).uncheck();
  await page.route('**/parts-api.php?action=photo_suggest', (route) => route.abort(), { times: 1 });
  await card.getByRole('button', { name: 'Send to Brickognize' }).click();
  await expect(card.locator('.photo-region')).toContainText('Network error');
  // a low score: the suggestion with the fallback beside it
  await card.getByRole('button', { name: 'Send to Brickognize' }).click();
  await expect(card.locator('.photo-region')).toContainText('Not sure. Check it, or search for it yourself.');
  await page.route('**/parts-api.php?action=fig_part_add', (route) => route.fulfill({ json: { ok: false, error: 'Disk full' } }), { times: 1 });
  await card.locator('.photo-region').getByRole('button', { name: 'Add' }).click();
  await expect(card.locator('.photo-parts-panel > .form-status')).toHaveText('Minifig Head: Disk full');
  await page.route('**/parts-api.php?action=fig_part_add', (route) => route.abort(), { times: 1 });
  await card.locator('.photo-region').getByRole('button', { name: 'Add' }).click();
  await expect(card.locator('.photo-parts-panel > .form-status')).toContainText('Network error');
  await expect(card.locator('.photo-region').getByRole('button', { name: 'Add' })).toBeEnabled();
});

test('switched off by default: no button, and the server refuses', async ({ page }) => {
  await setup(page, { enabled: false });
  await page.goto('/minifigs.php');
  await expect(page.locator('#fig-knight')).toBeVisible();
  await expect(page.getByText('Suggest parts from photo')).toHaveCount(0);
  const res = await page.request.post('/parts-api.php?action=photo_suggest', { headers: API_HEADERS, multipart: { fig: 'knight', region: 'head' } });
  expect([res.status(), (await res.json()).kind]).toEqual([403, 'photo_parts_off']);
});

test.describe('simple mode', () => {
  test.use({ mode: 'simple' });
  test('has no photo suggestions and the server refuses them', async ({ page }) => {
    await setup(page);
    await page.goto('/minifigs.php');
    await expect(page.getByText('Suggest parts from photo')).toHaveCount(0);
    const res = await page.request.post('/parts-api.php?action=photo_suggest', { headers: API_HEADERS, multipart: { fig: 'knight', region: 'head' } });
    expect([res.status(), (await res.json()).kind]).toEqual([403, 'simple_mode']);
  });
});
