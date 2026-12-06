// Import of an existing collection (#28): every format, the preview with duplicates, the queue doing
// the downloads, the refusals, simple mode and accessibility.
import { test, expect, readData, exists, API_HEADERS, axe } from './fixtures.js';

const REBRICKABLE = 'Set Number,Quantity,Includes Spares,Inventory Ver\n10001-1,2,False,1\n10002-1,1,False,1\n30640-1,1,False,1\nfig-000001,1,False,1\n';
const BRICKSET = 'Number,NumberVariant,SetName,Year,Owned,Wanted,QtyOwned\n10002,1,Tiny Car,2020,1,0,1\n10001,1,Sample Plane,2019,0,1,0\n10003,1,Not Mine,2019,0,0,0\n';
const BRICKLINK = '<?xml version="1.0"?>\n<INVENTORY>\n<ITEM><ITEMTYPE>S</ITEMTYPE><ITEMID>10002-1</ITEMID><MINQTY>2</MINQTY></ITEM>\n<ITEM><ITEMTYPE>P</ITEMTYPE><ITEMID>3001</ITEMID></ITEM>\n</INVENTORY>\n';

const upload = (page, name, text) => page.locator('#import-file').setInputFiles({ name, mimeType: 'text/plain', buffer: Buffer.from(text) });
const result = (page) => page.locator('#import-result');
const row = (page, number) => page.locator('#import-rows tr', { hasText: number });

test('a Rebrickable file is previewed, the new sets are queued and downloaded with their copies', async ({ page }) => {
  await page.goto('/');
  await page.locator('#menu-open').click();
  await page.locator('#drawer .drawer-link', { hasText: 'Import' }).click();
  await expect(page).toHaveTitle('Import a collection · Studstash');
  await upload(page, 'sets.csv', REBRICKABLE);
  await page.getByRole('button', { name: 'Check the list' }).click();
  await expect(result(page)).toHaveText('3 sets found: 2 new, 1 already in the collection, 0 to choose. Not recognised: fig-000001.');
  await expect(row(page, '10001-1')).toContainText('×2');
  await expect(row(page, '10001-1').locator('input')).toBeChecked();
  await expect(row(page, '30640-1')).toContainText('already in the collection');
  await expect(row(page, '30640-1').locator('input')).toBeDisabled();
  await expect(page.locator('#import-apply')).toHaveText('Import 2 sets');
  // a person can leave one out
  await row(page, '10002-1').locator('input').uncheck();
  await expect(page.locator('#import-apply')).toHaveText('Import 1 sets');
  await row(page, '10002-1').locator('input').check();
  await page.locator('#import-apply').click();
  await expect(result(page)).toHaveText('2 sets are downloading in the background.');
  await expect(page.locator('#import-queue-link')).toBeVisible();
  await expect.poll(() => exists('sets/lego/10002/6000011.pdf') && exists('sets/lego/10001/set.txt'), { timeout: 30000 }).toBe(true);
  await expect.poll(() => readData('sets/lego/10001/set.txt').includes('quantity: 2\n'), { timeout: 30000 }).toBe(true);
  expect(readData('sets/lego/10002/set.txt')).not.toContain('quantity');
  // checking the same list again finds everything in the collection
  await page.reload();
  await upload(page, 'sets.csv', REBRICKABLE);
  await page.getByRole('button', { name: 'Check the list' }).click();
  await expect(result(page)).toContainText('3 sets found: 0 new, 3 already in the collection');
  await expect(page.locator('#import-apply')).toBeHidden();
});

test('Brickset keeps what is owned and shows what is only wanted', async ({ page }) => {
  await page.goto('/import.php');
  await upload(page, 'brickset.csv', BRICKSET);
  await page.getByRole('button', { name: 'Check the list' }).click();
  await expect(result(page)).toHaveText('2 sets found: 1 new, 0 already in the collection, 0 to choose. 1 entries were skipped (not owned or not sets).');
  await expect(row(page, '10001-1')).toContainText('on a wish list');
  await expect(row(page, '10001-1').locator('input')).toBeDisabled();
  await expect(row(page, '10002-1')).toContainText('Tiny Car');
});

test('BrickLink XML and a pasted list', async ({ page }) => {
  await page.goto('/import.php');
  await upload(page, 'wanted.xml', BRICKLINK);
  await page.getByRole('button', { name: 'Check the list' }).click();
  await expect(result(page)).toHaveText('1 sets found: 1 new, 0 already in the collection, 0 to choose. 1 entries were skipped (not owned or not sets).');
  await expect(row(page, '10002-1')).toContainText('×2');
  // the pasted text is used when no file is chosen
  await page.reload();
  await page.locator('#import-text').fill('10001\n30640\n10002, 3\nhello');
  await page.locator('#import-format').selectOption('list');
  await page.getByRole('button', { name: 'Check the list' }).click();
  await expect(result(page)).toHaveText('3 sets found: 2 new, 1 already in the collection, 0 to choose. Not recognised: hello.');
  await expect(row(page, '30640')).toContainText('already in the collection');
});

test('empty input, an unfit file and a server that does not answer are reported', async ({ page }) => {
  await page.goto('/import.php');
  await page.getByRole('button', { name: 'Check the list' }).click();
  await expect(result(page)).toHaveText('Choose a file or paste a list first.');
  await expect(result(page)).toHaveClass(/err/);
  await upload(page, 'x.xml', '<html></html>');
  await page.locator('#import-format').selectOption('bricklink');
  await page.getByRole('button', { name: 'Check the list' }).click();
  await expect(result(page)).toContainText('Could not read the list: No <ITEM> found');
  await page.locator('#import-format').selectOption('auto');
  await upload(page, 'ok.txt', '10001\n');
  await page.route(/import-api\.php\?action=preview/, (route) => route.abort());
  await page.getByRole('button', { name: 'Check the list' }).click();
  await expect(result(page)).toContainText('Could not read the list: Network error');
  await expect(page.getByRole('button', { name: 'Check the list' })).toBeEnabled();
  await page.unroute(/import-api\.php\?action=preview/);
  await page.getByRole('button', { name: 'Check the list' }).click();
  await expect(page.locator('#import-apply')).toBeVisible();
  await page.route(/import-api\.php\?action=apply/, (route) => route.fulfill({ status: 500, json: { ok: false, error: 'queue folder' } }));
  await page.locator('#import-apply').click();
  await expect(result(page)).toHaveText('Could not import: queue folder');
  await expect(page.locator('#import-apply')).toBeEnabled();
});

test('the endpoints refuse cross-site requests, bad ids and tiny hostile lists', async ({ page }) => {
  const api = page.request;
  expect((await api.post('/import-api.php?action=apply', { form: { 'items[]': 'lego/10001' } })).status()).toBe(403);
  const evil = await api.post('/import-api.php?action=preview', { form: { text: '10001' }, headers: { ...API_HEADERS, Origin: 'https://evil.example' } });
  expect(evil.status()).toBe(403);
  expect((await api.get('/import-api.php?action=preview')).status()).toBe(405);
  const hostile = await api.post('/import-api.php?action=preview', { form: { text: '<!DOCTYPE x [<!ENTITY a SYSTEM "file:///etc/passwd">]><INVENTORY><ITEM><ITEMID>&a;</ITEMID></ITEM></INVENTORY>' }, headers: API_HEADERS });
  expect(hostile.status()).toBe(400);
  const odd = await api.post('/import-api.php?action=apply', { multipart: { 'items[]': '../../etc:9' }, headers: API_HEADERS });
  expect((await odd.json()).skipped).toBe(1);
  expect(exists('queue')).toBe(false);
});

test.describe('simple mode', () => {
  test.use({ mode: 'simple' });

  test('offers no import and refuses the server calls', async ({ page }) => {
    await page.goto('/import.php');
    await expect(page.locator('#import-simple')).toBeVisible();
    await expect(page.locator('#import-form')).toHaveCount(0);
    await expect(page.locator('#drawer .drawer-link', { hasText: 'Import' })).toHaveCount(0);
    for (const action of ['preview', 'apply']) {
      const r = await page.request.post(`/import-api.php?action=${action}`, { form: { text: '10001', 'items[]': 'lego/10001' }, headers: API_HEADERS });
      expect(r.status(), action).toBe(403);
      expect((await r.json()).kind).toBe('simple_mode');
    }
    expect(exists('queue')).toBe(false);
  });
});

for (const theme of ['light', 'dark']) {
  test(`import page is accessible: ${theme}`, async ({ page }) => {
    await page.emulateMedia({ colorScheme: theme });
    await page.goto('/import.php');
    await axe(page, `import ${theme}`);
    await upload(page, 'sets.csv', REBRICKABLE);
    await page.getByRole('button', { name: 'Check the list' }).click();
    await expect(page.locator('#import-apply')).toBeVisible();
    await axe(page, `import preview ${theme}`);
  });
}
