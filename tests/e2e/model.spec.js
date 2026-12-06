// 3D models (#42): the OMR list, the model and the parts library come from the source simulator
// (tiny synthetic LDraw files); the real page draws them with the bundled three.js. Working paths
// (OMR model with building steps, an uploaded model, the parts library) and failing ones (no WebGL,
// a model that cannot be loaded, OMR errors, a file that is not LDraw, simple mode).
import { test, expect, API_HEADERS, axe, exists } from './fixtures.js';

// headless Chromium draws WebGL only with the software renderer
test.use({ launchOptions: { args: ['--use-angle=swiftshader', '--enable-unsafe-swiftshader', '--ignore-gpu-blocklist'] } });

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

async function addSet(page, number) {
  const res = await page.request.post('/api.php?action=download', { headers: API_HEADERS, form: { set_id: number } });
  expect((await res.json()).ok).toBe(true);
}

/** Starts a download on ldraw.php and waits for the page to show its outcome. */
async function startOnLibraryPage(page, name) {
  await page.goto('/ldraw.php');
  await reloadedBy(page, () => page.getByRole('button', { name }).click());
}

const canvas = (page) => page.locator('#model canvas');
const pixels = (page) => canvas(page).evaluate((c) => c.toDataURL());

async function drawn(page) {
  await expect(canvas(page)).toBeVisible();
  await expect(page.locator('#model-message')).toBeHidden();
}

test('a model from the LDraw OMR, built step by step', async ({ page }) => {
  await addSet(page, '10001');
  await page.goto('/set.php?id=lego/10001');
  await expect(page.locator('#set-model')).toContainText('No 3D model yet.');
  await expect(page.locator('[data-model="omr_fetch"]')).toHaveCount(0);

  await startOnLibraryPage(page, 'Fetch the list of models');
  await expect(page.locator('#ldraw-omr-state')).toContainText('4 sets with a model');
  await axe(page, 'parts library page, light');

  await page.goto('/set.php?id=lego/10001');
  await reloadedBy(page, () => page.getByRole('button', { name: 'Get the 3D model from LDraw (Sample Propeller Plane)' }).click());
  await expect(page.getByRole('link', { name: 'View in 3D' })).toHaveAttribute('href', 'model.php?id=lego%2F10001');
  expect(exists('sets/lego/10001/model.mpd')).toBe(true);

  await page.goto('/model.php?id=lego%2F10001');
  await drawn(page);
  await expect(page.locator('#model-step')).toHaveText('Step 2 of 2');
  await expect(page.locator('#model-next')).toBeDisabled();
  await expect(page.locator('#model-missing')).toBeHidden();
  await expect(page.locator('.model-credit').first()).toContainText('Model: Sample Author');
  const whole = await pixels(page);
  await page.locator('#model-prev').click();
  await expect(page.locator('#model-step')).toHaveText('Step 1 of 2');
  await expect(page.locator('#model-prev')).toBeDisabled();
  await expect.poll(() => pixels(page)).not.toBe(whole);
  await page.locator('#model-next').click();
  await expect(page.locator('#model-step')).toHaveText('Step 2 of 2');
  await page.locator('#model-prev').click();
  await page.locator('#model-all').click();
  await expect(page.locator('#model-step')).toHaveText('Step 2 of 2');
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
});

test('an uploaded model uses the parts library once it is there', async ({ page }) => {
  await addSet(page, '10002');
  await page.goto('/set.php?id=lego/10002');
  // not an LDraw file
  await page.locator('#model-upload input[type=file]').setInputFiles({ name: 'car.ldr', mimeType: 'text/plain', buffer: Buffer.from('hello') });
  await page.getByRole('button', { name: 'Use as 3D model' }).click();
  await expect(page.locator('#set-model-status')).toHaveText('That did not work: This is not an LDraw model (.ldr or .mpd)');
  await page.locator('#model-upload input[type=file]').setInputFiles({ name: 'car.ldr', mimeType: 'text/plain', buffer: Buffer.from(MODEL) });
  await reloadedBy(page, () => page.getByRole('button', { name: 'Use as 3D model' }).click());

  // no parts library and no colour table yet: drawn with the default colour, the parts left out
  await page.goto('/model.php?id=lego%2F10002');
  await drawn(page);
  await expect(page.locator('#model-missing')).toHaveText(/^2 parts are not in the parts library/);
  await expect(page.locator('#model-steps')).toBeHidden();
  await expect(page.locator('.model-credit').first()).toContainText('uploaded (car.ldr)');

  await startOnLibraryPage(page, 'Download the parts library (about 140 MB)');
  await expect(page.locator('#ldraw-library-state')).toContainText('6 files');
  await expect(page.getByRole('button', { name: 'Update the parts library' })).toBeEnabled();
  await page.goto('/model.php?id=lego%2F10002');
  await drawn(page);
  await expect(page.locator('#model-missing')).toBeHidden();
});

test('failures: OMR errors, the network, no WebGL, a model that cannot be loaded', async ({ page }) => {
  await addSet(page, '10002');
  await startOnLibraryPage(page, 'Fetch the list of models');
  await page.goto('/set.php?id=lego/10002');
  // the simulated OMR page of 10002 names no model
  await page.getByRole('button', { name: /Get the 3D model from LDraw/ }).click();
  await expect(page.locator('#set-model-status')).toHaveText(/^That did not work: The OMR page of this set names no model/);
  await page.route(/model-api\.php\?action=omr_fetch/, (route) => route.abort());
  await page.getByRole('button', { name: /Get the 3D model from LDraw/ }).click();
  await expect(page.locator('#set-model-status')).toHaveText(/^Network error: /);

  // a download that cannot start; the status check that fails reloads the page
  await page.goto('/ldraw.php');
  await page.route(/action=library/, (route) => route.fulfill({ status: 409, json: { ok: false, error: 'Already running' } }));
  await page.getByRole('button', { name: /Download the parts library/ }).click();
  await expect(page.locator('#ldraw-status')).toHaveText('That did not work: Already running');
  await expect(page.getByRole('button', { name: /Download the parts library/ })).toBeEnabled();
  await page.route(/action=status/, (route) => route.abort());
  await reloadedBy(page, () => page.getByRole('button', { name: 'Fetch the list of models' }).click());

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

  // a set without a model (from the fixtures) and a set that does not exist
  const missing = await page.goto('/model.php?id=lego%2F30699');
  expect(missing.status()).toBe(404);
  await expect(page.locator('.empty')).toHaveText('This set has no 3D model.');
  expect((await page.goto('/model.php?id=lego%2F99999')).status()).toBe(404);
  await expect(page.locator('.empty')).toHaveText('This set does not exist.');
});

test('removing a model asks first and reports errors', async ({ page }) => {
  await addSet(page, '10002');
  await page.request.post('/model-api.php?action=upload', { headers: API_HEADERS, multipart: { set_id: 'lego/10002', model: { name: 'car.mpd', mimeType: 'text/plain', buffer: Buffer.from(MODEL) } } });
  await page.goto('/model.php?id=lego%2F10002');
  await drawn(page);
  page.once('dialog', (dialog) => dialog.dismiss());
  await page.getByRole('button', { name: 'Remove the 3D model' }).click();
  expect(exists('sets/lego/10002/model.mpd')).toBe(true);
  await page.route(/action=remove/, (route) => route.fulfill({ status: 500, json: { ok: false, error: 'Cannot write' } }));
  page.once('dialog', (dialog) => dialog.accept());
  await page.getByRole('button', { name: 'Remove the 3D model' }).click();
  await expect(page.locator('#model-status')).toHaveText('That did not work: Cannot write');
  await page.unroute(/action=remove/);
  await page.route(/action=remove/, (route) => route.abort());
  page.once('dialog', (dialog) => dialog.accept());
  await page.getByRole('button', { name: 'Remove the 3D model' }).click();
  await expect(page.locator('#model-status')).toHaveText(/^Network error: /);
  await page.unroute(/action=remove/);
  page.once('dialog', (dialog) => dialog.accept());
  await reloadedBy(page, () => page.getByRole('button', { name: 'Remove the 3D model' }).click());
  expect(exists('sets/lego/10002/model.mpd')).toBe(false);
});

test.describe('simple mode', () => {
  test.use({ mode: 'simple' });

  test('shows the model, changes nothing', async ({ page }) => {
    await addSet(page, '10002');
    await page.goto('/set.php?id=lego/10002');
    await expect(page.locator('#set-model')).toHaveCount(0);
    const upload = await page.request.post('/model-api.php?action=upload', { headers: API_HEADERS, multipart: { set_id: 'lego/10002', model: { name: 'car.ldr', mimeType: 'text/plain', buffer: Buffer.from(MODEL) } } });
    expect([upload.status(), (await upload.json()).kind]).toEqual([403, 'simple_mode']);
    for (const action of ['library', 'omr_list', 'omr_fetch', 'remove']) {
      const res = await page.request.post(`/model-api.php?action=${action}`, { headers: API_HEADERS, form: { set_id: 'lego/10002' } });
      expect(res.status(), action).toBe(403);
    }
    await page.goto('/ldraw.php');
    await expect(page.locator('button[data-ldraw]')).toHaveCount(0);
    await expect(page.getByText('Switch to advanced mode in the menu to download.')).toBeVisible();
    await page.emulateMedia({ colorScheme: 'dark' });
    await axe(page, 'parts library page, dark');
  });
});
