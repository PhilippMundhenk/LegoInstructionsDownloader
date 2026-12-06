// The instructions viewer (#25): real PDFs from the source simulator, drawn by the bundled pdf.js in
// the real page. Working paths (turning, swipe, keys, zoom, remembering the page) and failing ones
// (a file that is not a PDF, no pdf.js, unknown sets and instructions, blocked storage).
import { mkdirSync, writeFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { test, expect, DATA, API_HEADERS, axe } from './fixtures.js';

const PNG = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', 'base64');
const SET = 'lego/10001';
const VIEWER = `/viewer.php?id=${encodeURIComponent(SET)}`;

/** Downloads a set from the simulator: three PDFs of four pages each. */
async function addSet(page, number = '10001') {
  const res = await page.request.post('/api.php?action=download', { headers: API_HEADERS, form: { set_id: number } });
  expect((await res.json()).ok).toBe(true);
}

const status = (page) => page.locator('#viewer-status');
const canvas = (page) => page.locator('#viewer-canvas');
/** The pixels of the drawn page: they change when another page is drawn. */
const pixels = (page) => canvas(page).evaluate((c) => c.toDataURL());
const stored = (page) => page.evaluate(() => localStorage.getItem('studstash.viewer.lego/10001/6000001.pdf'));

/** Waits until the page is drawn and returns its pixels. */
async function drawn(page) {
  await expect(canvas(page)).toBeVisible();
  await expect(page.locator('#viewer-message')).toBeHidden();
  return pixels(page);
}

test('opens from the card, turns pages with the buttons, keys and the number box', async ({ page }) => {
  await addSet(page);
  await page.goto('/');
  const card = page.locator(`.card[data-id="${SET}"]`);
  await card.locator('a.instruction').first().click();
  await expect(page).toHaveURL(/viewer\.php\?id=lego%2F10001&doc=1$/);
  await expect(page.locator('.viewer-title')).toHaveText('#10001 Sample Propeller Plane');
  await expect(status(page)).toHaveText('Page 1 of 4');
  const first = await drawn(page);
  // the page really is the PDF's: the pale background of the simulator's pages
  expect(await canvas(page).evaluate((c) => [...c.getContext('2d').getImageData(10, 10, 1, 1).data])).toEqual([242, 237, 232, 255]);
  await expect(page.locator('#viewer-prev')).toBeDisabled();
  // big targets for small hands
  const box = await page.locator('#viewer-next').boundingBox();
  expect(box.width).toBeGreaterThanOrEqual(64);
  expect(box.height).toBeGreaterThanOrEqual(200);

  await page.locator('#viewer-next').click();
  await expect(status(page)).toHaveText('Page 2 of 4');
  await expect(page).toHaveURL(/doc=1&page=2$/);
  await expect.poll(() => pixels(page)).not.toBe(first);
  expect(await stored(page)).toBe('2');
  await page.keyboard.press('ArrowRight');
  await expect(status(page)).toHaveText('Page 3 of 4');
  await page.keyboard.press('PageDown');
  await expect(status(page)).toHaveText('Page 4 of 4');
  await expect(page.locator('#viewer-next')).toBeDisabled();
  await page.keyboard.press('ArrowRight');
  await expect(status(page)).toHaveText('Page 4 of 4');
  await page.keyboard.press('Home');
  await expect(status(page)).toHaveText('Page 1 of 4');
  await page.keyboard.press('End');
  await expect(status(page)).toHaveText('Page 4 of 4');
  await page.keyboard.press('ArrowLeft');
  await page.keyboard.press('PageUp');
  await expect(status(page)).toHaveText('Page 2 of 4');
  // other keys and shortcuts are left alone
  await page.keyboard.press('Control+ArrowRight');
  await page.keyboard.press('x');
  await expect(status(page)).toHaveText('Page 2 of 4');

  await page.locator('#viewer-page').fill('3');
  await page.getByRole('button', { name: 'Go', exact: true }).click();
  await expect(status(page)).toHaveText('Page 3 of 4');
  // a page that does not exist is brought back into the range; arrow keys in the box are the box's
  await page.locator('#viewer-page').fill('99');
  await page.locator('#viewer-page').press('Enter');
  await expect(status(page)).toHaveText('Page 4 of 4');
  await page.locator('#viewer-page').press('ArrowLeft');
  await expect(status(page)).toHaveText('Page 4 of 4');
  await page.locator('#viewer-page').fill('');
  await page.locator('#viewer-page').press('Enter');
  await expect(status(page)).toHaveText('Page 4 of 4');
});

test('keeps the PDF to download next to the viewer and in the card menu', async ({ page }) => {
  await addSet(page);
  await page.goto(`${VIEWER}&doc=2`);
  await expect(status(page)).toHaveText('Page 1 of 4');
  await expect(page.getByRole('link', { name: 'Download PDF' })).toHaveAttribute('href', '/downloads/sets/lego/10001/6000002.pdf');
  await expect(page.getByRole('link', { name: 'Download PDF' })).toHaveAttribute('download', '');
  // three booklets: tabs, the open one is marked
  await expect(page.locator('.viewer-docs a')).toHaveText(['Booklet 1', 'Booklet 2', 'Booklet 3']);
  await expect(page.locator('.viewer-docs a[aria-current="page"]')).toHaveText('Booklet 2');
  await page.getByRole('link', { name: 'Booklet 3' }).click();
  await expect(page).toHaveURL(/doc=3$/);
  await expect(page.getByRole('link', { name: 'Download PDF' })).toHaveAttribute('href', '/downloads/sets/lego/10001/6000003.pdf');
  // from the collection: the card menu, and the set page
  await page.goto('/');
  await page.locator(`.card[data-id="${SET}"] .card-menu-btn`).click();
  await expect(page.locator(`.card[data-id="${SET}"] a[download]`)).toHaveText(['Download PDF 1', 'Download PDF 2', 'Download PDF 3']);
  await page.goto(`/set.php?id=${SET}`);
  await page.getByRole('link', { name: 'Open instructions 2' }).click();
  await expect(page).toHaveURL(/viewer\.php\?id=lego%2F10001&doc=2$/);
  await page.getByRole('link', { name: '← My sets' }).click();
  await expect(page).toHaveURL('/');
});

test('remembers the last page per set and booklet, and offers to start over', async ({ page }) => {
  await addSet(page);
  await page.goto(VIEWER);
  await expect(status(page)).toHaveText('Page 1 of 4');
  await expect(page.locator('#viewer-resume')).toBeHidden();
  await page.locator('#viewer-next').click();
  await page.locator('#viewer-next').click();
  await expect(status(page)).toHaveText('Page 3 of 4');
  // a later visit, without a page in the address
  await page.goto(VIEWER);
  await expect(status(page)).toHaveText('Page 3 of 4');
  await expect(page.locator('#viewer-resume-text')).toHaveText('Continuing at page 3.');
  await drawn(page);
  await page.getByRole('button', { name: 'Start at page 1' }).click();
  await expect(status(page)).toHaveText('Page 1 of 4');
  await expect(page.locator('#viewer-resume')).toBeHidden();
  expect(await stored(page)).toBe('1');
  // the address names the page: it wins over what was remembered, and a reload keeps it
  await page.goto(`${VIEWER}&page=4`);
  await expect(status(page)).toHaveText('Page 4 of 4');
  await expect(page.locator('#viewer-resume')).toBeHidden();
  await page.reload();
  await expect(status(page)).toHaveText('Page 4 of 4');
  // the second booklet has its own page
  await page.goto(`${VIEWER}&doc=2`);
  await expect(status(page)).toHaveText('Page 1 of 4');
  // a remembered page beyond the end (the file changed) is brought back
  await page.evaluate(() => localStorage.setItem('studstash.viewer.lego/10001/6000002.pdf', '99'));
  await page.goto(`${VIEWER}&doc=2`);
  await expect(status(page)).toHaveText('Page 4 of 4');
  // the bookmark of a tag value (#20) will be its own key
  expect(await page.evaluate(() => Object.keys(localStorage).filter((k) => k.startsWith('studstash.viewer.')).sort())).toEqual([
    'studstash.viewer.lego/10001/6000001.pdf', 'studstash.viewer.lego/10001/6000002.pdf',
  ]);
});

test('works when the browser blocks storage', async ({ page }) => {
  await addSet(page);
  await page.addInitScript(() => {
    Object.defineProperty(window, 'localStorage', { get() { throw new Error('blocked'); } });
  });
  await page.goto(VIEWER);
  await expect(status(page)).toHaveText('Page 1 of 4');
  await page.locator('#viewer-next').click();
  await expect(status(page)).toHaveText('Page 2 of 4');
  await drawn(page);
});

test.describe('on a phone', () => {
  test.use({ viewport: { width: 390, height: 844 }, hasTouch: true, isMobile: true });

  /** A swipe from x0 to x1 (and y0 to y1), as touch events of the browser itself. */
  async function swipe(page, [x0, y0], [x1, y1]) {
    const cdp = await page.context().newCDPSession(page);
    await cdp.send('Input.dispatchTouchEvent', { type: 'touchStart', touchPoints: [{ x: x0, y: y0 }] });
    await cdp.send('Input.dispatchTouchEvent', { type: 'touchMove', touchPoints: [{ x: x1, y: y1 }] });
    await cdp.send('Input.dispatchTouchEvent', { type: 'touchEnd', touchPoints: [] });
  }

  test('swipe turns the page; a short or a vertical swipe does not; zoomed in, it only scrolls', async ({ page }) => {
    await addSet(page);
    await page.goto(VIEWER);
    await drawn(page);
    const stage = await page.locator('#viewer-stage').boundingBox();
    const y = stage.y + stage.height / 2;
    const [left, right] = [stage.x + stage.width * 0.8, stage.x + stage.width * 0.2];
    await swipe(page, [left, y], [right, y]);
    await expect(status(page)).toHaveText('Page 2 of 4');
    await swipe(page, [right, y], [left, y]);
    await expect(status(page)).toHaveText('Page 1 of 4');
    await swipe(page, [left, y], [left - 20, y]);
    await swipe(page, [left, y], [right, y + 200]);
    await swipe(page, [left, y], [right, y]);
    await expect(status(page)).toHaveText('Page 2 of 4');
    // two fingers (a pinch) are not a swipe
    const cdp = await page.context().newCDPSession(page);
    await cdp.send('Input.dispatchTouchEvent', { type: 'touchStart', touchPoints: [{ x: left, y }, { x: right, y }] });
    await cdp.send('Input.dispatchTouchEvent', { type: 'touchEnd', touchPoints: [] });
    await expect(status(page)).toHaveText('Page 2 of 4');
    // zoomed in, the stage scrolls
    await page.locator('#viewer-zoom-in').click();
    await expect(page.locator('#viewer-zoom-out')).toBeEnabled();
    await swipe(page, [left, y], [right, y]);
    await expect(status(page)).toHaveText('Page 2 of 4');
  });

  test('the page fits the phone, the buttons are big, the page is drawn again after a turn of the phone', async ({ page }) => {
    await addSet(page);
    await page.goto(VIEWER);
    await drawn(page);
    const stage = await page.locator('#viewer-stage').boundingBox();
    const shown = await canvas(page).boundingBox();
    expect(shown.width).toBeLessThanOrEqual(stage.width);
    expect(shown.height).toBeLessThanOrEqual(stage.height);
    expect((await page.locator('#viewer-prev').boundingBox()).width).toBeGreaterThanOrEqual(48);
    const before = shown.width;
    await page.setViewportSize({ width: 844, height: 390 });
    await expect.poll(async () => (await canvas(page).boundingBox()).width).not.toBe(before);
  });
});

test('zooms in and out and back to fit', async ({ page }) => {
  await addSet(page);
  await page.goto(VIEWER);
  await drawn(page);
  const width = async () => (await canvas(page).boundingBox()).width;
  const fit = await width();
  await expect(page.locator('#viewer-zoom-out')).toBeDisabled();
  await page.locator('#viewer-zoom-in').click();
  await expect.poll(width).toBeCloseTo(fit * 1.5, -1);
  await page.locator('#viewer-zoom-in').click();
  await page.locator('#viewer-zoom-in').click();
  await expect(page.locator('#viewer-zoom-in')).toBeDisabled();
  await expect.poll(width).toBeGreaterThan(fit * 2.5);
  await page.locator('#viewer-zoom-out').click();
  await expect.poll(width).toBeCloseTo(fit * 2, -1);
  await page.getByRole('button', { name: 'Fit' }).click();
  await expect.poll(width).toBeCloseTo(fit, -1);
  await expect(page.locator('#viewer-zoom-out')).toBeDisabled();
  // turning quickly cancels the page still being drawn
  await page.locator('#viewer-next').click();
  await page.locator('#viewer-next').click();
  await page.locator('#viewer-next').click();
  await expect(status(page)).toHaveText('Page 4 of 4');
  await drawn(page);
});

test('page scans without a PDF are shown as pictures', async ({ page }) => {
  const dir = resolve(DATA, 'sets/lego/10090');
  mkdirSync(dir, { recursive: true });
  writeFileSync(resolve(dir, 'set.txt'), 'id: lego/10090\nname: Scanned Windmill\n');
  for (const n of ['001', '002', '003']) writeFileSync(resolve(dir, `scan-${n}.jpg`), PNG);
  await page.goto('/viewer.php?id=lego%2F10090');
  await expect(status(page)).toHaveText('Page 1 of 3');
  await drawn(page);
  await expect(page.locator('.viewer-head a[download]')).toHaveCount(0);
  await page.locator('#viewer-next').click();
  await expect(status(page)).toHaveText('Page 2 of 3');
  await drawn(page);
  // unreadable scans
  writeFileSync(resolve(dir, 'scan-002.jpg'), 'not a picture');
  await page.goto('/viewer.php?id=lego%2F10090&page=2');
  await expect(page.locator('#viewer-message')).toHaveText('These instructions could not be opened. Download the PDF instead.');
});

test('a file that is not a PDF, a missing pdf.js and unknown sets say so', async ({ page }) => {
  // the old folders of the fixtures hold files that only start like a PDF
  await page.goto('/viewer.php?id=lego%2F31099');
  await expect(page.locator('#viewer-message')).toHaveText('These instructions could not be opened. Download the PDF instead.');
  await expect(page.locator('#viewer-next')).toBeDisabled();
  await expect(page.locator('#viewer-page')).toBeDisabled();
  await expect(canvas(page)).toBeHidden();
  await expect(page.getByRole('link', { name: 'Download PDF' })).toBeVisible();

  await addSet(page);
  await page.route('**/vendor/pdfjs/pdf.min.mjs', (route) => route.abort());
  await page.goto(VIEWER);
  await expect(page.locator('#viewer-message')).toHaveText('These instructions could not be opened. Download the PDF instead.');
  await page.unroute('**/vendor/pdfjs/pdf.min.mjs');

  // the file is gone after the page was made
  await page.route('**/downloads/sets/lego/10001/6000001.pdf', (route) => route.fulfill({ status: 404, body: 'gone' }));
  await page.goto(VIEWER);
  await expect(page.locator('#viewer-message')).toHaveText('These instructions could not be opened. Download the PDF instead.');
  await page.unroute('**/downloads/sets/lego/10001/6000001.pdf');

  for (const [url, text] of [
    ['/viewer.php?id=lego%2F99999', 'This set does not exist.'],
    ['/viewer.php?id=..%2F..%2Fetc', 'This set does not exist.'],
    ['/viewer.php', 'This set does not exist.'],
    [`${VIEWER}&doc=9`, 'These instructions do not exist.'],
    [`${VIEWER}&doc=abc`, 'These instructions do not exist.'],
    ['/viewer.php?id=lego%2F30699', 'These instructions do not exist.'],
  ]) {
    const res = await page.goto(url);
    expect(res.status(), url).toBe(404);
    await expect(page.locator('.empty'), url).toHaveText(text);
    await expect(page.locator('#viewer')).toHaveCount(0);
  }
});

test('the viewer page does not allow anything from other sites', async ({ page }) => {
  await addSet(page);
  const res = await page.goto(VIEWER);
  const csp = res.headers()['content-security-policy'];
  expect(csp).toContain("default-src 'self'");
  expect(csp).toContain("script-src 'self' 'wasm-unsafe-eval'");
  expect(csp).not.toMatch(/https?:|\*/);
  // everything the viewer loads comes from the app itself: no CDN
  const hosts = new Set();
  page.on('request', (req) => {
    if (req.url().startsWith('http')) hosts.add(new URL(req.url()).host);
  });
  await page.reload();
  await drawn(page);
  expect([...hosts]).toEqual([new URL(page.url()).host]);
});

for (const theme of ['light', 'dark']) {
  for (const [device, viewport] of [['desktop', { width: 1280, height: 900 }], ['phone', { width: 390, height: 844 }]]) {
    test(`viewer is accessible: ${theme}, ${device}`, async ({ page }) => {
      await addSet(page);
      await page.setViewportSize(viewport);
      await page.emulateMedia({ colorScheme: theme });
      await page.goto(`${VIEWER}&doc=1&page=2`);
      await drawn(page);
      await axe(page, `viewer ${theme} ${device}`);
      await page.goto('/viewer.php?id=lego%2F31099');
      await expect(page.locator('#viewer-message')).toContainText('could not be opened');
      await axe(page, `viewer failed ${theme} ${device}`);
    });
  }
}
