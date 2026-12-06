// The instructions viewer (#25, #84): real PDFs from the source simulator, drawn by the bundled pdf.js
// in the real page. The page fills the screen and every control is an overlay. Working paths (turning,
// taps, swipe, keys, fit, two pages, remembering the page, wake lock, full screen) and failing ones (a
// file that is not a PDF, no pdf.js, unknown sets and instructions, blocked storage).
import { mkdirSync, writeFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { test, expect, DATA, API_HEADERS, axe } from './fixtures.js';

const PNG = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', 'base64');
const SET = 'lego/10001';
const VIEWER = `/viewer.php?id=${encodeURIComponent(SET)}`;
const FAILED = 'These instructions could not be opened. Download the PDF instead.';

/** Downloads a set from the simulator: three PDFs of four pages each. */
async function addSet(page, number = '10001') {
  const res = await page.request.post('/api.php?action=download', { headers: API_HEADERS, form: { set_id: number } });
  expect((await res.json()).ok).toBe(true);
}

const status = (page) => page.locator('#viewer-status');
const canvas = (page) => page.locator('#viewer-canvas');
const ui = (page) => page.locator('#viewer-ui');
/** The pixels of the drawn page: they change when another page is drawn. */
const pixels = (page) => canvas(page).evaluate((c) => c.toDataURL());
const stored = (page) => page.evaluate(() => localStorage.getItem('studstash.viewer.lego/10001/6000001.pdf'));
const openMenu = async (page) => {
  // moving the mouse brings the overlays back, so the button can be hit
  await page.mouse.move(10, 300);
  await page.locator('#viewer-menu-btn').click();
  await expect(page.locator('#viewer-menu-panel')).toBeVisible();
};

/** Waits until the page is drawn and returns its pixels. */
async function drawn(page) {
  await expect(canvas(page)).toBeVisible();
  await expect(page.locator('#viewer-message')).toBeHidden();
  return pixels(page);
}

/** The overlays fade out after a few seconds without anything happening. */
const faded = (page) => expect(ui(page)).toHaveClass(/is-hidden/, { timeout: 12000 });

test('the page fills the screen; the arrows, keys and the page box turn it', async ({ page }) => {
  await addSet(page);
  await page.goto('/');
  await page.locator(`.card[data-id="${SET}"] a.instruction`).first().click();
  await expect(page).toHaveURL(/viewer\.php\?id=lego%2F10001&doc=1$/);
  await expect(status(page)).toHaveText('Page 1 of 4');
  const first = await drawn(page);
  // no bar, no footer: the whole page (here limited by the height) uses the whole screen
  await expect(page.locator('.topbar, .footer')).toHaveCount(0);
  const shown = await canvas(page).boundingBox();
  expect(shown.height).toBeGreaterThanOrEqual(895);
  expect(shown.y).toBeLessThanOrEqual(2);
  // the real page of the PDF: the pale background of the simulator's pages
  expect(await canvas(page).evaluate((c) => [...c.getContext('2d').getImageData(10, 10, 1, 1).data])).toEqual([242, 237, 232, 255]);
  await expect(page.locator('#viewer-prev')).toBeDisabled();
  const arrow = await page.locator('#viewer-next').boundingBox();
  expect(arrow.width).toBeGreaterThanOrEqual(48);
  expect(arrow.height).toBeGreaterThanOrEqual(96);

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

test('the overlays fade out and come back; taps on the thirds of the page turn it', async ({ page }) => {
  await addSet(page);
  await page.goto(VIEWER);
  await drawn(page);
  await expect(ui(page)).not.toHaveClass(/is-hidden/);
  await faded(page);
  // the mouse brings them back, and they fade again
  await page.mouse.move(300, 300);
  await expect(ui(page)).not.toHaveClass(/is-hidden/);
  await faded(page);
  // a key brings them back too, and a keyboard focus keeps them
  await page.keyboard.press('Tab');
  await page.keyboard.press('Tab');
  await expect(page.locator('.viewer-back')).toBeFocused();
  await expect(ui(page)).not.toHaveClass(/is-hidden/);
  await page.waitForTimeout(5000);
  await expect(ui(page)).not.toHaveClass(/is-hidden/);
  await page.locator('#viewer-stage').focus();
  await page.mouse.click(1000, 450);
  await expect(status(page)).toHaveText('Page 2 of 4');
  await page.mouse.click(200, 450);
  await expect(status(page)).toHaveText('Page 1 of 4');
  // the middle third shows and hides the overlays
  await page.mouse.click(640, 450);
  await expect(ui(page)).toHaveClass(/is-hidden/);
  // (a mouse move shows them before the click arrives, so with a mouse the click hides them;
  // the phone test below taps through show and hide)
  await page.mouse.move(300, 300);
  await expect(ui(page)).not.toHaveClass(/is-hidden/);
  // the thirds turn the page whether the overlays are there or not
  await page.mouse.click(1200, 450);
  await expect(status(page)).toHaveText('Page 2 of 4');
});

test('every control is reachable with the keyboard', async ({ page }) => {
  await addSet(page);
  await page.goto(VIEWER);
  await drawn(page);
  await page.locator('#viewer-next').click();
  await expect(status(page)).toHaveText('Page 2 of 4');
  await page.locator('body').click({ position: { x: 640, y: 450 } });
  await page.keyboard.press('Tab');
  const seen = new Set();
  for (let i = 0; i < 12; i += 1) {
    seen.add(await page.evaluate(() => document.activeElement.id || document.activeElement.className));
    await page.keyboard.press('Tab');
  }
  // the back link and the go button have no id: their class names are listed instead
  for (const control of ['viewer-stage', 'viewer-back', 'viewer-menu-btn', 'viewer-prev', 'viewer-next', 'viewer-page', 'viewer-go']) {
    expect([...seen].join(' ')).toContain(control);
  }
});

test('the menu: booklets, download, escape and a click elsewhere close it', async ({ page }) => {
  await addSet(page);
  await page.goto(`${VIEWER}&doc=2`);
  await expect(status(page)).toHaveText('Page 1 of 4');
  await expect(page.locator('#viewer-menu-btn')).toHaveAttribute('aria-expanded', 'false');
  await openMenu(page);
  await expect(page.locator('#viewer-menu-btn')).toHaveAttribute('aria-expanded', 'true');
  await expect(page.locator('.viewer-title')).toHaveText('#10001 Sample Propeller Plane');
  await expect(page.locator('.viewer-docs a')).toHaveText(['Booklet 1', 'Booklet 2', 'Booklet 3']);
  await expect(page.locator('.viewer-docs a[aria-current="page"]')).toHaveText('Booklet 2');
  await expect(page.getByRole('link', { name: 'Download PDF' })).toHaveAttribute('href', '/downloads/sets/lego/10001/6000002.pdf');
  await expect(page.getByRole('link', { name: 'Download PDF' })).toHaveAttribute('download', '');
  // the menu keeps the overlays on screen
  await page.waitForTimeout(4600);
  await expect(ui(page)).not.toHaveClass(/is-hidden/);
  await page.keyboard.press('Escape');
  await expect(page.locator('#viewer-menu-panel')).toBeHidden();
  await expect(page.locator('#viewer-menu-btn')).toBeFocused();
  await openMenu(page);
  await page.mouse.click(640, 450);
  await expect(page.locator('#viewer-menu-panel')).toBeHidden();
  await openMenu(page);
  await page.getByRole('link', { name: 'Booklet 3' }).click();
  await expect(page).toHaveURL(/doc=3$/);
  await openMenu(page);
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
  await openMenu(page);
  await page.getByRole('button', { name: 'Fit page width' }).click();
  await expect(page.getByRole('button', { name: 'Fit page width' })).toHaveAttribute('aria-pressed', 'true');
});

test('fits the whole page by default, the width of the screen on request (menu or double click)', async ({ page }) => {
  await addSet(page);
  await page.goto(VIEWER);
  await drawn(page);
  const box = async () => canvas(page).boundingBox();
  const whole = await box();
  expect(whole.height).toBeLessThanOrEqual(900);
  expect(whole.width).toBeLessThan(1280 * 0.6);
  await openMenu(page);
  await page.getByRole('button', { name: 'Fit page width' }).click();
  await expect(page.getByRole('button', { name: 'Fit page width' })).toHaveAttribute('aria-pressed', 'true');
  await expect.poll(async () => (await box()).width).toBeGreaterThan(1200);
  expect((await box()).height).toBeGreaterThan(900);
  // the page is taller than the screen now: the stage scrolls
  expect(await page.locator('#viewer-stage').evaluate((s) => s.scrollHeight > s.clientHeight)).toBe(true);
  // the choice stays for the next visit; a double click in the middle switches back
  await page.goto(VIEWER);
  await drawn(page);
  await expect.poll(async () => (await box()).width).toBeGreaterThan(1200);
  await page.mouse.dblclick(640, 450);
  await expect.poll(async () => (await box()).width).toBeCloseTo(whole.width, -1);
  await expect(page.locator('#viewer-fit')).toHaveAttribute('aria-pressed', 'false');
  // a double click on the left third is two taps to turn back, not a switch
  await page.keyboard.press('End');
  await expect(status(page)).toHaveText('Page 4 of 4');
  await page.mouse.dblclick(200, 450);
  await expect(status(page)).toHaveText('Page 2 of 4');
  expect((await box()).width).toBeCloseTo(whole.width, -1);
});

test('zooms in and out from the menu', async ({ page }) => {
  await addSet(page);
  await page.goto(VIEWER);
  await drawn(page);
  const width = async () => (await canvas(page).boundingBox()).width;
  const fit = await width();
  await openMenu(page);
  await expect(page.locator('#viewer-zoom-out')).toBeDisabled();
  await page.locator('#viewer-zoom-in').click();
  await expect.poll(width).toBeCloseTo(fit * 1.5, -1);
  await page.locator('#viewer-zoom-in').click();
  await page.locator('#viewer-zoom-in').click();
  await expect(page.locator('#viewer-zoom-in')).toBeDisabled();
  await expect.poll(width).toBeGreaterThan(fit * 2.5);
  await page.locator('#viewer-zoom-out').click();
  await expect.poll(width).toBeCloseTo(fit * 2, -1);
  // fitting the width starts from the whole page again
  await page.getByRole('button', { name: 'Fit page width' }).click();
  await expect(page.locator('#viewer-zoom-out')).toBeDisabled();
  // turning quickly cancels the page still being drawn
  await page.keyboard.press('Escape');
  await page.keyboard.press('ArrowRight');
  await page.keyboard.press('ArrowRight');
  await page.keyboard.press('ArrowRight');
  await expect(status(page)).toHaveText('Page 4 of 4');
  await drawn(page);
});

test('two pages side by side on a wide landscape screen', async ({ page }) => {
  await addSet(page);
  await page.goto(VIEWER);
  await drawn(page);
  await openMenu(page);
  await expect(page.getByRole('button', { name: 'Two pages side by side' })).toBeEnabled();
  await page.getByRole('button', { name: 'Two pages side by side' }).click();
  await expect(status(page)).toHaveText('Pages 1–2 of 4');
  await expect(page.locator('#viewer-canvas-2')).toBeVisible();
  await expect.poll(async () => {
    const [a, b] = [await canvas(page).boundingBox(), await page.locator('#viewer-canvas-2').boundingBox()];
    return b.x >= a.x + a.width && Math.abs(a.y - b.y) < 2;
  }).toBe(true);
  await page.locator('#viewer-next').click();
  await expect(status(page)).toHaveText('Pages 3–4 of 4');
  await expect(page.locator('#viewer-next')).toBeDisabled();
  await page.keyboard.press('ArrowLeft');
  await expect(status(page)).toHaveText('Pages 1–2 of 4');
  await page.keyboard.press('ArrowRight');
  await expect(status(page)).toHaveText('Pages 3–4 of 4');
  expect(await stored(page)).toBe('3');
  // a screen too narrow for two pages shows one again, and the choice is only on hold
  await page.setViewportSize({ width: 800, height: 900 });
  await expect(page.locator('#viewer-canvas-2')).toBeHidden();
  await expect(status(page)).toHaveText('Page 3 of 4');
  await openMenu(page);
  await expect(page.getByRole('button', { name: 'Two pages side by side' })).toBeDisabled();
  await page.setViewportSize({ width: 1280, height: 800 });
  await expect(page.locator('#viewer-canvas-2')).toBeVisible();
  // a last page on its own
  await page.keyboard.press('Escape');
  await page.locator('#viewer-page').fill('4');
  await page.locator('#viewer-page').press('Enter');
  await expect(status(page)).toHaveText('Page 4 of 4');
  await expect(page.locator('#viewer-canvas-2')).toBeHidden();
});

test('keeps the screen on while building, and lets go when leaving', async ({ page }) => {
  await addSet(page);
  await page.addInitScript(() => {
    window.__wake = { requests: [], released: 0 };
    Object.defineProperty(navigator, 'wakeLock', {
      configurable: true,
      value: {
        async request(type) {
          window.__wake.requests.push(type);
          if (window.__wake.refuse) throw new Error('refused');
          return { release: async () => { window.__wake.released += 1; } };
        },
      },
    });
  });
  await page.goto(VIEWER);
  await drawn(page);
  expect(await page.evaluate(() => window.__wake.requests)).toEqual(['screen']);
  // the system takes the lock away when the tab is hidden: it is asked for again when it is back
  await page.evaluate(() => document.dispatchEvent(new Event('visibilitychange')));
  await expect.poll(() => page.evaluate(() => window.__wake.requests.length)).toBe(2);
  await page.evaluate(() => window.dispatchEvent(new Event('pagehide')));
  expect(await page.evaluate(() => window.__wake.released)).toBe(1);
  // a refusal changes nothing for the reader
  await page.evaluate(() => { window.__wake.refuse = true; });
  await page.evaluate(() => document.dispatchEvent(new Event('visibilitychange')));
  await expect.poll(() => page.evaluate(() => window.__wake.requests.length)).toBe(3);
  await page.locator('#viewer-next').click();
  await expect(status(page)).toHaveText('Page 2 of 4');
});

test('full screen is offered where the browser has it', async ({ page }) => {
  await addSet(page);
  await page.addInitScript(() => {
    let element = null;
    Object.defineProperty(document, 'fullscreenEnabled', { value: true });
    Object.defineProperty(document, 'fullscreenElement', { get: () => element });
    Element.prototype.requestFullscreen = async function () {
      element = this;
      document.dispatchEvent(new Event('fullscreenchange'));
    };
    document.exitFullscreen = async () => {
      element = null;
      document.dispatchEvent(new Event('fullscreenchange'));
    };
  });
  await page.goto(VIEWER);
  await drawn(page);
  await openMenu(page);
  const button = page.getByRole('button', { name: 'Full screen' });
  await expect(button).toHaveAttribute('aria-pressed', 'false');
  await button.click();
  await expect(button).toHaveAttribute('aria-pressed', 'true');
  await button.click();
  await expect(button).toHaveAttribute('aria-pressed', 'false');
});

test('no full screen button where the browser has none', async ({ page }) => {
  await addSet(page);
  await page.addInitScript(() => Object.defineProperty(document, 'fullscreenEnabled', { value: false }));
  await page.goto(VIEWER);
  await drawn(page);
  await openMenu(page);
  await expect(page.getByRole('button', { name: 'Full screen' })).toBeHidden();
});

test('a refused full screen request is harmless', async ({ page }) => {
  await addSet(page);
  await page.addInitScript(() => {
    Object.defineProperty(document, 'fullscreenEnabled', { value: true });
    Element.prototype.requestFullscreen = () => Promise.reject(new Error('not allowed'));
  });
  await page.goto(VIEWER);
  await drawn(page);
  await openMenu(page);
  await page.getByRole('button', { name: 'Full screen' }).click();
  await expect(page.getByRole('button', { name: 'Full screen' })).toHaveAttribute('aria-pressed', 'false');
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

  test('the page uses the whole width; swipe and taps turn it; the middle brings the overlays back', async ({ page }) => {
    await addSet(page);
    await page.goto(VIEWER);
    await drawn(page);
    // the page is as wide as the phone: nothing beside it
    const shown = await canvas(page).boundingBox();
    expect(shown.width).toBeGreaterThanOrEqual(385);
    expect(shown.x).toBeLessThanOrEqual(3);
    await faded(page);
    // a tap in the middle, then in the middle again
    await page.touchscreen.tap(195, 400);
    await expect(ui(page)).not.toHaveClass(/is-hidden/);
    await page.touchscreen.tap(195, 400);
    await expect(ui(page)).toHaveClass(/is-hidden/);
    // the thirds
    await page.touchscreen.tap(360, 400);
    await expect(status(page)).toHaveText('Page 2 of 4');
    await page.touchscreen.tap(30, 400);
    await expect(status(page)).toHaveText('Page 1 of 4');

    const left = 320;
    const right = 70;
    const y = 400;
    await swipe(page, [left, y], [right, y]);
    await expect(status(page)).toHaveText('Page 2 of 4');
    await swipe(page, [right, y], [left, y]);
    await expect(status(page)).toHaveText('Page 1 of 4');
    await swipe(page, [left, y], [left - 20, y]);
    await swipe(page, [left, y], [right, y + 300]);
    await swipe(page, [left, y], [right, y]);
    await expect(status(page)).toHaveText('Page 2 of 4');
    // two fingers (a pinch) are not a swipe
    const cdp = await page.context().newCDPSession(page);
    await cdp.send('Input.dispatchTouchEvent', { type: 'touchStart', touchPoints: [{ x: left, y }, { x: right, y }] });
    await cdp.send('Input.dispatchTouchEvent', { type: 'touchEnd', touchPoints: [] });
    await expect(status(page)).toHaveText('Page 2 of 4');
    // zoomed in, the stage scrolls instead
    await openMenu(page);
    await page.locator('#viewer-zoom-in').click();
    await expect(page.locator('#viewer-zoom-out')).toBeEnabled();
    await page.keyboard.press('Escape');
    await swipe(page, [left, y], [right, y]);
    await expect(status(page)).toHaveText('Page 2 of 4');
  });

  test('the page is drawn again after a turn of the phone', async ({ page }) => {
    await addSet(page);
    await page.goto(VIEWER);
    await drawn(page);
    const before = (await canvas(page).boundingBox()).width;
    await page.setViewportSize({ width: 844, height: 390 });
    await expect.poll(async () => (await canvas(page).boundingBox()).width).not.toBe(before);
    expect((await canvas(page).boundingBox()).height).toBeLessThanOrEqual(390);
  });
});

test.describe('on a tablet', () => {
  test.use({ viewport: { width: 820, height: 1180 }, hasTouch: true, isMobile: true });

  test('the page fills the screen, in portrait and in landscape', async ({ page }) => {
    await addSet(page);
    await page.goto(VIEWER);
    await drawn(page);
    const portrait = await canvas(page).boundingBox();
    expect(portrait.width).toBeGreaterThanOrEqual(815);
    await page.setViewportSize({ width: 1180, height: 820 });
    await expect.poll(async () => (await canvas(page).boundingBox()).height).toBeGreaterThan(810);
    // landscape and wide enough: two pages, like the booklet
    await openMenu(page);
    await page.getByRole('button', { name: 'Two pages side by side' }).click();
    await expect(status(page)).toHaveText('Pages 1–2 of 4');
    await expect(page.locator('#viewer-canvas-2')).toBeVisible();
    const [a, b] = [await canvas(page).boundingBox(), await page.locator('#viewer-canvas-2').boundingBox()];
    expect(a.height).toBeGreaterThanOrEqual(750);
    expect(a.width + b.width).toBeGreaterThan(1180 * 0.95);
  });
});

test('page scans without a PDF are shown as pictures', async ({ page }) => {
  const dir = resolve(DATA, 'sets/lego/10090');
  mkdirSync(dir, { recursive: true });
  writeFileSync(resolve(dir, 'set.txt'), 'id: lego/10090\nname: Scanned Windmill\n');
  for (const n of ['001', '002', '003']) writeFileSync(resolve(dir, `scan-${n}.jpg`), PNG);
  await page.goto('/viewer.php?id=lego%2F10090');
  await expect(status(page)).toHaveText('Page 1 of 3');
  await drawn(page);
  await page.locator('#viewer-menu-btn').click();
  await expect(page.locator('#viewer-menu-panel a[download]')).toHaveCount(0);
  await page.keyboard.press('Escape');
  await page.locator('#viewer-next').click();
  await expect(status(page)).toHaveText('Page 2 of 3');
  await drawn(page);
  // unreadable scans
  writeFileSync(resolve(dir, 'scan-003.jpg'), 'not a picture');
  await page.goto('/viewer.php?id=lego%2F10090&page=3');
  await expect(page.locator('#viewer-message')).toHaveText(FAILED);
});

test('a file that is not a PDF, a missing pdf.js and unknown sets say so', async ({ page }) => {
  // the old folders of the fixtures hold files that only start like a PDF
  await page.goto('/viewer.php?id=lego%2F31099');
  await expect(page.locator('#viewer-message')).toHaveText(FAILED);
  await expect(page.locator('#viewer-next')).toBeDisabled();
  await expect(page.locator('#viewer-page')).toBeDisabled();
  await expect(canvas(page)).toBeHidden();
  // the overlays stay when nothing else is there, with the way out and the download
  await page.waitForTimeout(5000);
  await expect(ui(page)).not.toHaveClass(/is-hidden/);
  await openMenu(page);
  await expect(page.getByRole('link', { name: 'Download PDF' })).toBeVisible();

  await addSet(page);
  await page.route('**/vendor/pdfjs/pdf.min.mjs', (route) => route.abort());
  await page.goto(VIEWER);
  await expect(page.locator('#viewer-message')).toHaveText(FAILED);
  await page.unroute('**/vendor/pdfjs/pdf.min.mjs');

  // the file is gone after the page was made
  await page.route('**/downloads/sets/lego/10001/6000001.pdf', (route) => route.fulfill({ status: 404, body: 'gone' }));
  await page.goto(VIEWER);
  await expect(page.locator('#viewer-message')).toHaveText(FAILED);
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
  for (const [device, viewport] of [['desktop', { width: 1280, height: 900 }], ['phone', { width: 390, height: 844 }], ['tablet', { width: 820, height: 1180 }]]) {
    test(`viewer is accessible: ${theme}, ${device}`, async ({ page }) => {
      await addSet(page);
      await page.setViewportSize(viewport);
      await page.emulateMedia({ colorScheme: theme });
      await page.goto(`${VIEWER}&doc=1&page=2`);
      await drawn(page);
      await axe(page, `viewer ${theme} ${device}`);
      await openMenu(page);
      await axe(page, `viewer menu ${theme} ${device}`);
      await page.goto('/viewer.php?id=lego%2F31099');
      await expect(page.locator('#viewer-message')).toContainText('could not be opened');
      await axe(page, `viewer failed ${theme} ${device}`);
    });
  }
}
