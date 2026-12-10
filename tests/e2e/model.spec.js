// 3D models (#42, #203): models of official sets are imported by hand (the LDraw OMR is only linked
// to, never fetched), from hand-written files in tests/fixtures/omr (synthetic, not from LDraw.org);
// the parts library comes from the source simulator; the real page draws the models with the bundled
// three.js. Working paths (the OMR link, import by choosing and by dropping, several models, credit,
// Open in Studbench, building steps, the parts library) and failing ones (refused licences, a file
// that is not LDraw, a duplicate, the network, no WebGL, a model that cannot be loaded, simple mode).
import { writeFileSync, readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { test, expect, API_HEADERS, DATA, axe, exists, readData } from './fixtures.js';

// headless Chromium draws WebGL only with the software renderer
test.use({ launchOptions: { args: ['--use-angle=swiftshader', '--enable-unsafe-swiftshader', '--ignore-gpu-blocklist'] } });

const FIXTURES = resolve(import.meta.dirname, '../fixtures/omr');
const fixture = (name) => resolve(FIXTURES, name);
const BENCH = 'http://192.168.1.20:8080';

/**
 * reloadedBy() of fixtures.js for these pages: the page's own reload (or move to the set page) is
 * cancelled and the page loaded again, so the coverage of the code before it is kept; requests to
 * model-api.php go through.
 */
async function reloadedBy(page, action) {
  const isPage = (url) => url.pathname.endsWith('.php') && !url.pathname.endsWith('api.php');
  let seen;
  const requested = new Promise((r) => { seen = r; });
  await page.route(isPage, (route) => {
    seen();
    return route.abort('aborted');
  }, { times: 1 });
  await action();
  await requested;
  await page.goto(page.url());
}

const MODEL = '0 Two bricks\n1 4 0 0 0 1 0 0 0 1 0 0 0 1 3001.dat\n1 1 0 -24 0 1 0 0 0 1 0 0 0 1 3003.dat\n';

function configure(settings) {
  writeFileSync(resolve(DATA, 'config.json'), JSON.stringify(settings));
}

async function addSet(page, number) {
  const res = await page.request.post('/api.php?action=download', { headers: API_HEADERS, form: { set_id: number } });
  expect((await res.json()).ok).toBe(true);
}

/** Starts the parts library download on ldraw.php and waits for the page to show its outcome. */
async function downloadLibrary(page) {
  await page.goto('/ldraw.php');
  await reloadedBy(page, () => page.getByRole('button', { name: 'Download the parts library (about 140 MB)' }).click());
}

/** Drops files on the 3D block of the set page, as a file manager would. */
async function drop(page, files) {
  const transfer = await page.evaluateHandle((list) => {
    const dt = new DataTransfer();
    for (const [name, text] of list) dt.items.add(new File([text], name, { type: 'text/plain' }));
    return dt;
  }, files);
  await page.locator('#set-model').dispatchEvent('dragover', { dataTransfer: transfer });
  await expect(page.locator('#set-model')).toHaveClass(/model-drop/);
  await page.locator('#set-model').dispatchEvent('drop', { dataTransfer: transfer });
  await expect(page.locator('#set-model')).not.toHaveClass(/model-drop/);
}

const canvas = (page) => page.locator('#model canvas');
const pixels = (page) => canvas(page).evaluate((c) => c.toDataURL());

async function drawn(page) {
  await expect(canvas(page)).toBeVisible();
  await expect(page.locator('#model-message')).toBeHidden();
}

test('an official model imported by hand, with its credit, built step by step', async ({ page }) => {
  configure({ omr: { enabled: true } });
  // Studstash itself never asks LDraw.org for anything
  const ldraw = [];
  await page.route(/library\.ldraw\.org/, (route) => {
    ldraw.push(route.request().url());
    return route.abort();
  });
  await addSet(page, '10001');
  await downloadLibrary(page);
  await page.goto('/set.php?id=lego/10001');
  await expect(page.locator('#set-model')).toContainText('No 3D model yet.');
  const omr = page.getByRole('link', { name: 'Find the 3D model on LDraw.org' });
  await expect(omr).toHaveAttribute('href', 'https://library.ldraw.org/omr/set/10001-1');
  await expect(omr).toHaveAttribute('target', '_blank');
  await expect(page.locator('.model-omr .hint')).toContainText('LDraw.org offers no download for programs');
  await expect(page.getByRole('link', { name: 'Open in Studbench' })).toHaveCount(0);
  await axe(page, 'set page with the 3D import, light');

  await page.locator('#model-upload input[type=file]').setInputFiles(fixture('10001-1 - Sample Plane.mpd'));
  await reloadedBy(page, () => page.locator('#model-upload').getByRole('button', { name: 'Add', exact: true }).click());
  const row = page.locator('.model-row');
  await expect(row).toHaveCount(1);
  await expect(row.locator('.model-row-name')).toHaveText('10001-1 - Sample Plane');
  await expect(row.locator('.model-credit')).toContainText('Model: Sample Author [sample], Second Builder [second]');
  await expect(row.getByRole('link', { name: 'CC BY 4.0' })).toHaveAttribute('href', 'https://creativecommons.org/licenses/by/4.0/');
  await expect(row.getByRole('link', { name: 'from the LDraw Official Model Repository' })).toHaveAttribute('href', 'https://library.ldraw.org/omr/set/10001-1');
  await expect(row.locator('.model-credit')).toContainText('file not modified');
  expect(exists('sets/lego/10001/model.mpd')).toBe(true);
  expect(readData('sets/lego/10001/model.txt')).toContain('license: CC BY 4.0');
  // stored byte for byte, headers untouched
  expect(readData('sets/lego/10001/model.mpd')).toBe(readFileSync(fixture('10001-1 - Sample Plane.mpd'), 'utf8'));
  await page.emulateMedia({ colorScheme: 'dark' });
  await axe(page, 'set page with a 3D model, dark');
  await page.emulateMedia({ colorScheme: 'light' });

  await row.getByRole('link', { name: 'View in 3D' }).click();
  await expect(page).toHaveURL(/model\.php\?id=lego%2F10001&n=1$/);
  await drawn(page);
  await expect(page.locator('.page-intro')).toHaveText('10001-1 - Sample Plane');
  await expect(page.locator('.model-credit').first()).toContainText('Model: Sample Author [sample], Second Builder [second]');
  await expect(page.locator('#model-missing')).toBeHidden();
  const step = page.locator('#model-step');
  await expect(step).toHaveText(/^Step (\d+) of \1$/);
  const total = Number((await step.textContent()).match(/of (\d+)/)[1]);
  expect(total).toBeGreaterThanOrEqual(2);
  await expect(page.locator('#model-next')).toBeDisabled();
  const whole = await pixels(page);
  await page.locator('#model-prev').click();
  await expect(step).toHaveText(`Step ${total - 1} of ${total}`);
  await expect.poll(() => pixels(page)).not.toBe(whole);
  await page.locator('#model-next').click();
  await expect(step).toHaveText(`Step ${total} of ${total}`);
  await page.locator('#model-prev').click();
  await page.locator('#model-all').click();
  await expect(step).toHaveText(`Step ${total} of ${total}`);
  // turning it with the mouse changes the picture, "Reset view" brings the start back
  const box = await canvas(page).boundingBox();
  await page.mouse.move(box.x + box.width / 2, box.y + box.height / 2);
  await page.mouse.down();
  await page.mouse.move(box.x + box.width / 2 + 150, box.y + box.height / 2, { steps: 5 });
  await page.mouse.up();
  await expect.poll(() => pixels(page)).not.toBe(whole);
  await page.locator('#model-reset').click();
  await page.setViewportSize({ width: 900, height: 800 });
  await axe(page, '3D view, light');
  await page.emulateMedia({ colorScheme: 'dark' });
  await page.reload();
  await drawn(page);
  await axe(page, '3D view, dark');
  expect(ldraw).toEqual([]);
});

test('several models per set: dropped files, alternates, own models and refused licences', async ({ page }) => {
  await addSet(page, '10001');
  await page.goto('/set.php?id=lego/10001');
  // omr.enabled is off by default: no link to LDraw.org, the import stays
  await expect(page.getByRole('link', { name: 'Find the 3D model on LDraw.org' })).toHaveCount(0);
  await expect(page.locator('#model-upload')).toBeVisible();

  // leaving the block without dropping takes the highlight away
  await page.locator('#set-model').dispatchEvent('dragover');
  await expect(page.locator('#set-model')).toHaveClass(/model-drop/);
  await page.locator('#set-model').dispatchEvent('dragleave');
  await expect(page.locator('#set-model')).not.toHaveClass(/model-drop/);

  // two files dropped: one with an accepted licence, one without any; the page says which failed
  const text = (name) => readFileSync(fixture(name), 'utf8');
  await drop(page, [['10001-1 - Sample Plane - Glider.mpd', text('10001-1 - Sample Plane - Glider.mpd')], ['no licence.mpd', text('no licence.mpd')]]);
  await expect(page.locator('#set-model-status')).toHaveText('no licence.mpd: That did not work: This LDraw model has no licence line, so Studstash cannot keep it 1 added.');
  await expect(page.locator('#set-model-status')).toHaveClass(/err/);
  // a licence that does not allow it, and a file that is not LDraw
  await page.locator('#model-upload input[type=file]').setInputFiles(fixture('not redistributable.mpd'));
  await page.locator('#model-upload').getByRole('button', { name: 'Add', exact: true }).click();
  await expect(page.locator('#set-model-status')).toHaveText(/^That did not work: The licence "Not redistributable : see NonCAreadme.txt" is not one Studstash accepts/);
  await page.locator('#model-upload input[type=file]').setInputFiles({ name: 'car.ldr', mimeType: 'text/plain', buffer: Buffer.from('hello') });
  await page.locator('#model-upload').getByRole('button', { name: 'Add', exact: true }).click();
  await expect(page.locator('#set-model-status')).toHaveText('That did not work: This is not an LDraw model (.ldr or .mpd)');

  // two good files chosen at once: the page reloads with three models
  await page.locator('#model-upload input[type=file]').setInputFiles([fixture('own tower.ldr'), fixture('6080-1 - Old Castle (CCAL).mpd')]);
  await reloadedBy(page, () => page.locator('#model-upload').getByRole('button', { name: 'Add', exact: true }).click());
  const rows = page.locator('.model-row');
  await expect(rows).toHaveCount(3);
  await expect(rows.nth(0)).toContainText('10001-1 - Sample Plane - Glider');
  await expect(rows.nth(0).getByRole('link', { name: 'CC0 1.0' })).toHaveAttribute('href', 'https://creativecommons.org/publicdomain/zero/1.0/');
  await expect(rows.nth(1)).toContainText('own tower');
  await expect(rows.nth(1).locator('.model-credit')).toContainText('Model: Kid Builder · your own model');
  await expect(rows.nth(2).getByRole('link', { name: 'CCAL 2.0' })).toHaveAttribute('href', 'https://creativecommons.org/licenses/by/2.0/');
  expect(['model.mpd', 'model-2.ldr', 'model-3.mpd'].map((f) => exists(`sets/lego/10001/${f}`))).toEqual([true, true, true]);

  // the same file again; then the network goes away
  await drop(page, [['own tower.ldr', text('own tower.ldr')]]);
  await expect(page.locator('#set-model-status')).toHaveText('That did not work: This set has this model already');
  await page.route(/model-api\.php\?action=upload/, (route) => route.abort());
  await page.locator('#model-upload input[type=file]').setInputFiles(fixture('6080-1 - Old Castle.mpd'));
  await page.locator('#model-upload').getByRole('button', { name: 'Add', exact: true }).click();
  await expect(page.locator('#set-model-status')).toHaveText(/^Network error: /);
  await page.unroute(/model-api\.php\?action=upload/);
  await drop(page, []);

  // the second model on its own page; removing it leaves the others
  await page.goto('/model.php?id=lego%2F10001&n=2');
  await expect(page.locator('.model-credit').first()).toContainText('your own model');
  page.once('dialog', (dialog) => dialog.accept());
  let moved;
  await page.route(/set\.php/, (route) => { moved = route.request().url(); return route.abort('aborted'); }, { times: 1 });
  await page.getByRole('button', { name: 'Remove this 3D model' }).click();
  await expect.poll(() => moved).toContain('set.php?id=lego%2F10001');
  expect(exists('sets/lego/10001/model-2.ldr')).toBe(false);
  await page.goto('/set.php?id=lego/10001');
  await expect(page.locator('.model-row')).toHaveCount(2);
});

test('Open in Studbench only with the Studbench connection, which can read the file', async ({ page }) => {
  await addSet(page, '10001');
  await page.request.post('/model-api.php?action=upload', { headers: API_HEADERS, multipart: { set_id: 'lego/10001', model: { name: 'plane.mpd', mimeType: 'text/plain', buffer: Buffer.from(MODEL) } } });
  await page.goto('/set.php?id=lego/10001');
  await expect(page.getByRole('link', { name: 'Open in Studbench' })).toHaveCount(0);
  const foreign = await page.request.get('/model-api.php?action=file&id=lego%2F10001&n=1', { headers: { Origin: BENCH } });
  expect(foreign.status()).toBe(403);

  configure({ integrations: { studbench_origins: [BENCH] } });
  await page.goto('/set.php?id=lego/10001');
  const link = page.getByRole('link', { name: 'Open in Studbench' });
  const file = new URL('/model-api.php?action=file&id=lego%2F10001&n=1', page.url()).href;
  await expect(link).toHaveAttribute('href', `${BENCH}/?open=${encodeURIComponent(file)}`);
  await expect(link).toHaveAttribute('target', '_blank');
  // a model the automatic fetch of an earlier version stored, whose file names no licence: kept,
  // marked "licence unknown" and not offered to Studbench
  writeFileSync(resolve(DATA, 'sets/lego/10001/model-2.mpd'), '0 FILE main.ldr\n0 Author: Sample Author\n0 !LDRAW_ORG Model\n1 4 0 0 0 1 0 0 0 1 0 0 0 1 3001.dat\n');
  writeFileSync(resolve(DATA, 'sets/lego/10001/model-2.txt'), 'source: LDraw OMR\nurl: https://library.ldraw.org/omr/sets/502\nlicense: CC BY 4.0\nname: 10001-1.mpd\n');
  await page.goto('/set.php?id=lego/10001');
  await expect(page.locator('.model-row')).toHaveCount(2);
  await expect(page.locator('.model-row').nth(1).locator('.model-credit')).toContainText('Model: Sample Author · licence unknown · file not modified · from the LDraw Official Model Repository');
  await expect(page.getByRole('link', { name: 'Open in Studbench' })).toHaveCount(1);
  const res = await page.request.get(file, { headers: { Origin: BENCH } });
  expect([res.status(), res.headers()['access-control-allow-origin'], await res.text()]).toEqual([200, BENCH, MODEL]);
  const pre = await page.request.fetch(file, { method: 'OPTIONS', headers: { Origin: BENCH, 'Access-Control-Request-Method': 'GET' } });
  expect(pre.status()).toBe(204);
  expect((await page.request.get(file, { headers: { Origin: 'http://evil.lan' } })).status()).toBe(403);
});

test('an own model uses the parts library once it is there', async ({ page }) => {
  await addSet(page, '10002');
  await page.goto('/set.php?id=lego/10002');
  await page.locator('#model-upload input[type=file]').setInputFiles({ name: 'car.ldr', mimeType: 'text/plain', buffer: Buffer.from(MODEL) });
  await reloadedBy(page, () => page.locator('#model-upload').getByRole('button', { name: 'Add', exact: true }).click());

  // no parts library and no colour table yet: drawn with the default colour, the parts left out
  await page.goto('/model.php?id=lego%2F10002');
  await drawn(page);
  await expect(page.locator('#model-missing')).toHaveText(/^2 parts are not in the parts library/);
  await expect(page.locator('#model-steps')).toBeHidden();
  await expect(page.locator('.model-credit').first()).toContainText('your own model');

  await downloadLibrary(page);
  await expect(page.locator('#ldraw-library-state')).toContainText('6 files');
  await expect(page.getByRole('button', { name: 'Update the parts library' })).toBeEnabled();
  await axe(page, 'parts library page, light');
  await page.goto('/model.php?id=lego%2F10002');
  await drawn(page);
  await expect(page.locator('#model-missing')).toBeHidden();
});

test('failures: the download, no WebGL, a model that cannot be loaded', async ({ page }) => {
  await addSet(page, '10002');
  // a download that cannot start; the status check that fails reloads the page
  await page.goto('/ldraw.php');
  await page.route(/action=library/, (route) => route.fulfill({ status: 409, json: { ok: false, error: 'Already running' } }));
  await page.getByRole('button', { name: /Download the parts library/ }).click();
  await expect(page.locator('#ldraw-status')).toHaveText('That did not work: Already running');
  await expect(page.getByRole('button', { name: /Download the parts library/ })).toBeEnabled();
  await page.unroute(/action=library/);
  await page.route(/action=library/, (route) => route.abort());
  await page.getByRole('button', { name: /Download the parts library/ }).click();
  await expect(page.locator('#ldraw-status')).toHaveText(/^Network error: /);
  await page.unroute(/action=library/);
  await page.route(/action=status/, (route) => route.abort());
  await reloadedBy(page, () => page.getByRole('button', { name: /Download the parts library/ }).click());

  const res = await page.request.post('/model-api.php?action=upload', { headers: API_HEADERS, multipart: { set_id: 'lego/10002', model: { name: 'car.ldr', mimeType: 'text/plain', buffer: Buffer.from(MODEL) } } });
  expect(res.status()).toBe(200);
  await page.route(/action=model&/, (route) => route.fulfill({ status: 500, body: 'broken' }));
  await page.goto('/model.php?id=lego%2F10002');
  await expect(page.locator('#model-message')).toHaveText('The 3D model could not be shown.');
  await expect(page.locator('#model-reset')).toBeDisabled();
  await page.unroute(/action=model&/);

  await page.addInitScript(() => {
    const original = HTMLCanvasElement.prototype.getContext;
    HTMLCanvasElement.prototype.getContext = function (kind, ...rest) {
      return /webgl/.test(kind) ? null : original.call(this, kind, ...rest);
    };
  });
  await page.goto('/model.php?id=lego%2F10002');
  await expect(page.locator('#model-message')).toHaveText('This browser cannot show 3D pictures (WebGL is off or missing).');

  // a set without a model (from the fixtures), a model number that does not exist, a set that does not exist
  const missing = await page.goto('/model.php?id=lego%2F30699');
  expect(missing.status()).toBe(404);
  await expect(page.locator('.empty')).toHaveText('This set has no 3D model.');
  expect((await page.goto('/model.php?id=lego%2F10002&n=5')).status()).toBe(404);
  expect((await page.goto('/model.php?id=lego%2F99999')).status()).toBe(404);
  await expect(page.locator('.empty')).toHaveText('This set does not exist.');
});

test('removing a model asks first and reports errors', async ({ page }) => {
  await addSet(page, '10002');
  await page.request.post('/model-api.php?action=upload', { headers: API_HEADERS, multipart: { set_id: 'lego/10002', model: { name: 'car.mpd', mimeType: 'text/plain', buffer: Buffer.from(MODEL) } } });
  await page.goto('/model.php?id=lego%2F10002');
  await drawn(page);
  page.once('dialog', (dialog) => dialog.dismiss());
  await page.getByRole('button', { name: 'Remove this 3D model' }).click();
  expect(exists('sets/lego/10002/model.mpd')).toBe(true);
  await page.route(/action=remove/, (route) => route.fulfill({ status: 500, json: { ok: false, error: 'Cannot write' } }));
  page.once('dialog', (dialog) => dialog.accept());
  await page.getByRole('button', { name: 'Remove this 3D model' }).click();
  await expect(page.locator('#model-status')).toHaveText('That did not work: Cannot write');
  await page.unroute(/action=remove/);
  await page.route(/action=remove/, (route) => route.abort());
  page.once('dialog', (dialog) => dialog.accept());
  await page.getByRole('button', { name: 'Remove this 3D model' }).click();
  await expect(page.locator('#model-status')).toHaveText(/^Network error: /);
  await page.unroute(/action=remove/);
  page.once('dialog', (dialog) => dialog.accept());
  await reloadedBy(page, () => page.getByRole('button', { name: 'Remove this 3D model' }).click());
  expect(exists('sets/lego/10002/model.mpd')).toBe(false);
});

test.describe('simple mode', () => {
  test.use({ mode: 'simple' });

  test('shows the models and their credit, changes nothing', async ({ page }) => {
    configure({ omr: { enabled: true } });
    await addSet(page, '10002');
    await page.goto('/set.php?id=lego/10002');
    await expect(page.locator('#set-model')).toHaveCount(0);
    const upload = await page.request.post('/model-api.php?action=upload', { headers: API_HEADERS, multipart: { set_id: 'lego/10002', model: { name: 'car.ldr', mimeType: 'text/plain', buffer: Buffer.from(MODEL) } } });
    expect([upload.status(), (await upload.json()).kind]).toEqual([403, 'simple_mode']);
    for (const action of ['library', 'remove']) {
      const res = await page.request.post(`/model-api.php?action=${action}`, { headers: API_HEADERS, form: { set_id: 'lego/10002', n: '1' } });
      expect(res.status(), action).toBe(403);
    }
    // the automated OMR access of #42 is gone (#203)
    for (const action of ['omr_list', 'omr_fetch']) {
      expect((await page.request.post(`/model-api.php?action=${action}`, { headers: API_HEADERS, form: { set_id: 'lego/10002' } })).status(), action).toBe(404);
    }
    // a model put there in advanced mode: shown with its credit, no import, no OMR link, no remove
    writeFileSync(resolve(DATA, 'sets/lego/10002/model.mpd'), MODEL.replace('0 Two bricks\n', '0 Two bricks\n0 Author: Sample Author\n0 !LDRAW_ORG Model\n0 !LICENSE Licensed under CC BY 4.0 : see CAreadme.txt\n'));
    await page.goto('/set.php?id=lego/10002');
    await expect(page.locator('.model-row .model-credit')).toContainText('Model: Sample Author · CC BY 4.0 · file not modified · from the LDraw Official Model Repository');
    await expect(page.locator('#model-upload')).toHaveCount(0);
    await expect(page.locator('#model-omr-link')).toHaveCount(0);
    await page.goto('/model.php?id=lego%2F10002&n=1');
    await expect(page.locator('#model-remove')).toHaveCount(0);
    await page.goto('/ldraw.php');
    await expect(page.locator('button[data-ldraw]')).toHaveCount(0);
    await expect(page.locator('main')).not.toContainText(/advanced mode/i);
    await page.emulateMedia({ colorScheme: 'dark' });
    await axe(page, 'parts library page, dark');
  });
});
