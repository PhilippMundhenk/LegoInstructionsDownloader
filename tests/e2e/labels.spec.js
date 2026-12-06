// Labels for bins and set boxes (#35): switched on in config.json, printed through the simulator's
// fake Labeler (tools/source-sim/LabelerSim.php) or as a PDF sheet. Working paths (preview at the
// tape's height, copies, PDF) and failing ones (printer not ready, a jam, the network, switched off,
// simple mode).
import { writeFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { test, expect, DATA, API_HEADERS, axe } from './fixtures.js';
import { SIM_PORT } from '../../playwright.config.js';

const SIM = `http://127.0.0.1:${SIM_PORT}`;

/** config.json with the catalog from the simulator and the label settings. */
async function setUp(page, labeler) {
  writeFileSync(resolve(DATA, 'config.json'), JSON.stringify({ catalog: { base_url: `${SIM}/media/downloads` }, labeler }));
  const res = await page.request.post('/api.php?action=catalog_refresh', { headers: API_HEADERS });
  expect((await res.json()).ok).toBe(true);
  const bin = await page.request.post('/parts-api.php?action=bin_create', { headers: API_HEADERS, form: { name: 'Red bricks', location: 'Shelf 2' } });
  expect((await bin.json()).ok).toBe(true);
  await page.request.post('/parts-api.php?action=bin_rule_add', { headers: API_HEADERS, form: { bin: 'red-bricks', part: '3001', color: '4' } });
}

const dialog = (page) => page.locator('#label-dialog');
const status = (page) => page.locator('#label-status');

async function openBinLabel(page) {
  await page.goto('/bins.php');
  await page.locator('.bin-card[data-bin="red-bricks"]').getByRole('button', { name: 'Label' }).click();
  await expect(dialog(page)).toBeVisible();
}

test('a bin label printed through the Labeler, all bins as a PDF sheet', async ({ page }) => {
  await setUp(page, { enabled: true, url: `${SIM}/labeler` });
  await openBinLabel(page);
  await expect(page.locator('#label-preview')).toBeVisible();
  await expect(status(page)).toHaveText('');
  // drawn at the tape's height: 76 px
  expect(await page.locator('#label-preview').evaluate((img) => img.naturalHeight)).toBe(76);
  await expect(page.locator('#label-pdf')).toHaveAttribute('href', 'label-api.php?action=sheet&bins=red-bricks');
  await axe(page, 'label dialog, light');
  await page.locator('#label-copies').fill('2');
  await page.getByRole('button', { name: 'Print' }).click();
  await expect(status(page)).toHaveText('Printed: 2.');
  const last = await (await page.request.get(`${SIM}/labeler/last`)).json();
  expect([last.height_px, last.copies]).toEqual([76, 2]);
  await page.getByRole('button', { name: 'Close' }).click();
  await expect(dialog(page)).toBeHidden();
  // a second label uses the printer status it already has
  await page.locator('.bin-card[data-bin="red-bricks"]').getByRole('button', { name: 'Label' }).click();
  await expect(page.getByRole('button', { name: 'Print' })).toBeVisible();

  const sheet = await page.request.get('/label-api.php?action=sheet&bins=all');
  expect(sheet.headers()['content-type']).toBe('application/pdf');
  expect((await sheet.body()).subarray(0, 8).toString()).toBe('%PDF-1.4');
  await page.goto('/bins.php');
  await expect(page.getByRole('link', { name: 'Labels for all bins (PDF)' })).toHaveAttribute('href', 'label-api.php?action=sheet&bins=all');
  await page.emulateMedia({ colorScheme: 'dark' });
  await page.locator('.bin-card[data-bin="red-bricks"]').getByRole('button', { name: 'Label' }).click();
  await expect(page.locator('#label-preview')).toBeVisible();
  await axe(page, 'label dialog, dark');
});

test('a set box label without a printer: only the PDF sheet', async ({ page }) => {
  await setUp(page, { enabled: true, url: '' });
  await page.goto('/set.php?id=lego/30699');
  await page.getByRole('button', { name: 'Label' }).click();
  await expect(status(page)).toHaveText('No label printer is set up. Print the PDF sheet instead.');
  await expect(page.locator('#label-preview')).toBeVisible();
  await expect(page.getByRole('button', { name: 'Print' })).toBeHidden();
  await expect(page.locator('#label-pdf')).toHaveAttribute('href', 'label-api.php?action=sheet&sets=lego%2F30699');
});

test('failures: printer not ready, a jam, the network, an unknown label', async ({ page }) => {
  await setUp(page, { enabled: true, url: `${SIM}/labeler-busy` });
  await openBinLabel(page);
  await expect(status(page)).toHaveText('The label printer is not ready: Cover open');
  await expect(page.getByRole('button', { name: 'Print' })).toBeHidden();

  await setUp(page, { enabled: true, url: `${SIM}/labeler-jam` });
  await page.route(/part-image\.php/, (route) => route.fulfill({ status: 404, body: '' }));
  await openBinLabel(page);
  await expect(page.locator('#label-preview')).toBeVisible();
  await page.getByRole('button', { name: 'Print' }).click();
  await expect(status(page)).toHaveText('That did not work: Cutter jammed');
  await page.route(/action=print/, (route) => route.abort());
  await page.getByRole('button', { name: 'Print' }).click();
  await expect(status(page)).toHaveText(/^Network error: /);
  await expect(page.getByRole('button', { name: 'Print' })).toBeEnabled();

  await page.route(/action=label&/, (route) => route.fulfill({ status: 404, json: { ok: false, error: 'No such bin or set' } }));
  await page.getByRole('button', { name: 'Close' }).click();
  await page.locator('.bin-card[data-bin="red-bricks"]').getByRole('button', { name: 'Label' }).click();
  await expect(status(page)).toHaveText('That did not work: No such bin or set');
  await page.route(/action=label&/, (route) => route.abort());
  // the dialog is modal: close it before the next button
  await page.getByRole('button', { name: 'Close' }).click();
  await page.locator('.bin-card[data-bin="red-bricks"]').getByRole('button', { name: 'Label' }).click();
  await expect(status(page)).toHaveText(/^Network error: /);
});

test('switched off: no label anywhere', async ({ page }) => {
  await setUp(page, { enabled: false, url: `${SIM}/labeler` });
  await page.goto('/bins.php');
  await expect(page.locator('.bin-card')).toHaveCount(1);
  await expect(page.locator('[data-label-kind], #label-dialog')).toHaveCount(0);
  await page.goto('/set.php?id=lego/30699');
  await expect(page.locator('[data-label-kind], #label-dialog')).toHaveCount(0);
  expect((await page.request.get('/label-api.php?action=label&bin=red-bricks')).status()).toBe(404);
});

test.describe('simple mode', () => {
  test.use({ mode: 'simple' });

  test('no label buttons, printing refused', async ({ page }) => {
    // simple mode cannot refresh the catalog or make bins: only the setting
    writeFileSync(resolve(DATA, 'config.json'), JSON.stringify({ labeler: { enabled: true, url: `${SIM}/labeler` } }));
    await page.goto('/bins.php');
    await expect(page.locator('[data-label-kind]')).toHaveCount(0);
    const res = await page.request.post('/label-api.php?action=print', { headers: API_HEADERS, form: { png: 'x' } });
    expect([res.status(), (await res.json()).kind]).toEqual([403, 'simple_mode']);
  });
});
