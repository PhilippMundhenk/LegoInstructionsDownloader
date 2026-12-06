// Downloads through the real endpoints from the source simulator (tools/source-sim).
import { mkdirSync, writeFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { test, expect, readData, exists, log, DATA } from './fixtures.js';

test('downloads a set and shows it after the reload', async ({ page }) => {
  await page.goto('/');
  await page.locator('#set_id').fill('10001');
  const reloaded = page.waitForEvent('load');
  await page.locator('#download-btn').click();
  await reloaded;
  const card = page.locator('.card[data-id="lego/10001"]');
  await expect(card.locator('.card-title')).toHaveText('Sample Propeller Plane');
  await expect(card.locator('a.instruction')).toHaveCount(3);
  await expect(card.locator('.card-image img')).toHaveAttribute('src', '/downloads/sets/lego/10001/10001_Prod.jpg');
  expect(readData('sets/lego/10001/set.txt')).toContain('source: lego.com\n');
  expect(log()).toContain("[lego/10001] completed — 8 ok, 0 failed — 'Sample Propeller Plane'");
});

test('downloads several sets and a variant at once', async ({ page }) => {
  await page.goto('/');
  await page.locator('#set_id').fill('10002, 6080-1');
  const reloaded = page.waitForEvent('load');
  await page.locator('#set_id').press('Enter');
  await reloaded;
  await expect(page.locator('.card[data-id="lego/10002"] .card-title')).toHaveText('Tiny Car');
  await expect(page.locator('.card[data-id="lego/6080-1"] .card-id')).toHaveText('#6080-1');
  await expect(page.locator('.card[data-id="lego/6080-1"] a.card-menu-item').nth(3)).toHaveAttribute('href', 'https://brickset.com/sets/6080-1');
});

test('an unknown set is reported and leaves no card', async ({ page }) => {
  await page.goto('/');
  for (const [id, text] of [['99999', 'HTTP 404'], ['10005', 'HTTP 500'], ['10007', 'all downloads failed']]) {
    await page.locator('#set_id').fill(id);
    await page.locator('#download-btn').click();
    await expect(page.locator('#status')).toContainText(text);
    await expect(page.locator('#status')).toHaveClass(/err/);
    await expect(page.locator('#set_id')).toBeEnabled();
    expect(exists(`sets/lego/${id}`)).toBe(false);
  }
  await expect(page.locator('#cards > .card')).toHaveCount(4);
});

test('a set that no source has instructions for is kept with what is known', async ({ page }) => {
  await page.goto('/');
  await page.locator('#set_id').fill('10004');
  const reloaded = page.waitForEvent('load');
  await page.locator('#download-btn').click();
  await reloaded;
  const card = page.locator('.card[data-id="lego/10004"]');
  await expect(card.locator('.card-title')).toHaveText('Retired Set');
  await expect(card.locator('a.instruction')).toHaveCount(0);
  expect(readData('sets/lego/10004/set.txt')).toMatch(/^instructions_missing: \d{4}-\d{2}-\d{2}$/m);
  expect(log()).toContain('[lego/10004] no instructions found');
});

test('an old set that lego.com no longer lists comes from archive.org', async ({ page }) => {
  await page.goto('/');
  await page.locator('#set_id').fill('6081');
  const reloaded = page.waitForEvent('load');
  await page.locator('#download-btn').click();
  await reloaded;
  await expect(page.locator('.card[data-id="lego/6081"] a.instruction')).toHaveCount(1);
  expect(readData('sets/lego/6081/set.txt')).toContain('source: archive.org\n');
  expect(log()).toContain('[lego/6081] ERROR: lego.com: failed to fetch');
});

test('scanned booklets are used only when switched on in config.json', async ({ page }) => {
  await page.goto('/');
  await page.locator('#set_id').fill('6082');
  await page.locator('#download-btn').click();
  await expect(page.locator('#status')).toContainText('no source knows this set');
  expect(exists('sets/lego/6082')).toBe(false);
  writeFileSync(resolve(DATA, 'config.json'), JSON.stringify({ sources: { brickinstructions: true } }));
  const reloaded = page.waitForEvent('load');
  await page.locator('#download-btn').click();
  await reloaded;
  await expect(page.locator('.card[data-id="lego/6082"] a.instruction')).toHaveCount(1);
  expect(readData('sets/lego/6082/set.txt')).toContain('source: brickinstructions.com\n');
  expect(exists('sets/lego/6082/scans.pdf')).toBe(true);
});

test('a number with several variants is not guessed, a chosen variant keeps its folder', async ({ page }) => {
  mkdirSync(resolve(DATA, 'catalog/rebrickable'), { recursive: true });
  writeFileSync(resolve(DATA, 'catalog/rebrickable/sets.csv'),
    'set_num,name,year,theme_id,num_parts,img_url\n6080-1,Old Castle,1984,1,600,\n6080-2,Old Castle Reissue,1990,1,610,\n');
  const offered = await (await page.request.get('/api.php?action=variants&set_id=6080')).json();
  expect(offered.ambiguous).toBe(true);
  expect(offered.candidates.map((c) => [c.id, c.name, c.year])).toEqual([['lego/6080-1', 'Old Castle', 1984], ['lego/6080-2', 'Old Castle Reissue', 1990]]);
  await page.goto('/');
  await page.locator('#set_id').fill('6080');
  await page.locator('#download-btn').click();
  await expect(page.locator('#status')).toContainText('Several sets share this number');
  expect(exists('sets/lego/6080')).toBe(false);
  await page.locator('#set_id').fill('6080-2');
  const reloaded = page.waitForEvent('load');
  await page.locator('#download-btn').click();
  await reloaded;
  expect(readData('sets/lego/6080-2/set.txt')).toContain('year: 1990\n');
});

test('a partly failed download keeps what arrived', async ({ page }) => {
  await page.goto('/');
  await page.locator('#set_id').fill('10003');
  await page.locator('#download-btn').click();
  await expect(page.locator('#status')).toHaveText('Download failed. lego/10003: 1 of 5 files failed');
  await page.reload();
  await expect(page.locator('.card[data-id="lego/10003"] a.instruction')).toHaveCount(1);
});

test('invalid input is refused before anything is fetched', async ({ page }) => {
  await page.goto('/');
  for (const bad of ['abc', '../../etc', '1;id', '123456789']) {
    await page.locator('#set_id').fill(bad);
    await page.locator('#download-btn').click();
    await expect(page.locator('#status')).toHaveText(`Invalid set id: ${bad}`);
  }
  // only spaces: the form does not send
  await page.locator('#set_id').fill('   ');
  await page.locator('#download-btn').click();
  await expect(page.locator('#status')).toHaveText('Invalid set id: 123456789');
  expect(log()).not.toContain('looking up');
});

test('server and network errors while downloading', async ({ page }) => {
  await page.goto('/');
  await page.route('**/api.php?action=download', (route) => route.fulfill({ status: 500, json: { ok: false } }), { times: 1 });
  await page.locator('#set_id').fill('10002');
  await page.locator('#download-btn').click();
  await expect(page.locator('#status')).toHaveText('Download failed. See log.');
  await page.route('**/api.php?action=download', (route) => route.abort(), { times: 1 });
  await page.locator('#download-btn').click();
  await expect(page.locator('#status')).toContainText('Network error:');
  await expect(page.locator('#download-btn')).toBeEnabled();
});
