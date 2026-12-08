// The wishlist (#27): wanted sets apart from owned ones, adding in every mode, "got it" through the
// queue (advanced mode), the read-only share page and accessibility.
import { writeFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { test, expect, readData, exists, DATA, API_HEADERS, axe, reloadedBy, navigatedBy } from './fixtures.js';

const form = (data) => ({ form: data, headers: API_HEADERS });
const item = (page, id) => page.locator(`.wish-item[data-id="${id}"]`);

async function add(page, number, name = '', note = '') {
  await page.locator('#wish-number').fill(number);
  await page.locator('#wish-name').fill(name);
  await page.locator('#wish-note').fill(note);
  await reloadedBy(page, () => page.locator('#wish-add').click());
}

test('adds wanted sets, keeps them apart from the collection and says so when one is owned', async ({ page }) => {
  await page.goto('/');
  await page.locator('.nav').getByRole('link', { name: 'Wishlist' }).click();
  await expect(page).toHaveTitle('Wishlist · Studstash');
  await expect(page.locator('#wish-empty')).toBeVisible();
  await add(page, '10001', 'Plane', 'for Sam');
  await expect(item(page, 'lego/10001')).toContainText('Plane');
  await expect(item(page, 'lego/10001')).toContainText('for Sam');
  await add(page, '6080-1');
  await expect(page.locator('.wish-item')).toHaveCount(2);
  expect(readData('wishlists/default.tsv')).toMatch(/^id\tadded\tname\tnote\nlego\/10001\t\d{4}-\d{2}-\d{2}\tPlane\tfor Sam\nlego\/6080-1\t/);
  expect(exists('sets/lego/10001')).toBe(false);
  // the collection is not touched
  await page.goto('/');
  await expect(page.locator('.card[data-id="lego/10001"]')).toHaveCount(0);
  // owned already, a stranger and nonsense are refused with a plain message
  await page.goto('/wishlist.php');
  for (const [number, message] of [['30640', 'is in the collection already'], ['nanoblock/NBH-1', 'Only LEGO set numbers'], ['abc', 'Invalid set id']]) {
    await page.locator('#wish-number').fill(number);
    await page.locator('#wish-add').click();
    await expect(page.locator('#wish-message')).toContainText(message);
    await expect(page.locator('#wish-message')).toHaveClass(/err/);
  }
  await page.locator('#wish-number').fill('');
  await page.locator('#wish-add').click();
  await expect(page.locator('#wish-message')).toHaveText('Type the set number first.');
});

test('"got it" downloads the set through the queue and takes it off the list', async ({ page }) => {
  await page.request.post('/wishlist-api.php?action=add', form({ set_id: '10002', name: 'Tiny car' }));
  await page.request.post('/wishlist-api.php?action=add', form({ set_id: '10001' }));
  await page.goto('/wishlist.php');
  await reloadedBy(page, () => item(page, 'lego/10002').getByRole('button', { name: 'Got it' }).click());
  await expect.poll(() => exists('sets/lego/10002/6000011.pdf'), { timeout: 30000 }).toBe(true);
  await expect.poll(async () => (await (await page.request.get('/wishlist-api.php?action=list')).json()).items.map((i) => i.id), { timeout: 30000 }).toEqual(['lego/10001']);
  await page.goto('/');
  await expect(page.locator('.card[data-id="lego/10002"]')).toBeVisible();
});

test('a set no source has stays wanted and shows why', async ({ page }) => {
  await page.request.post('/wishlist-api.php?action=add', form({ set_id: '99999' }));
  await page.goto('/wishlist.php');
  await reloadedBy(page, () => item(page, 'lego/99999').getByRole('button', { name: 'Got it' }).click());
  await expect.poll(async () => (await (await page.request.get('/wishlist-api.php?action=list')).json()).items[0].state, { timeout: 30000 }).toBe('failed');
  await page.reload();
  await expect(item(page, 'lego/99999').locator('.wish-state')).toContainText('download failed: no source knows this set');
  await expect(item(page, 'lego/99999').getByRole('button', { name: 'Got it' })).toBeVisible();
});

test('remove asks first; the buttons survive a server that does not answer', async ({ page }) => {
  await page.request.post('/wishlist-api.php?action=add', form({ set_id: '10001' }));
  await page.goto('/wishlist.php');
  const dialogs = [];
  page.on('dialog', (d) => {
    dialogs.push(d.message());
    return dialogs.length === 1 ? d.dismiss() : d.accept();
  });
  await item(page, 'lego/10001').getByRole('button', { name: 'Remove' }).click();
  await expect.poll(() => dialogs.length).toBe(1);
  expect(dialogs[0]).toBe('Take lego/10001 off the wishlist?');
  await expect(item(page, 'lego/10001')).toBeVisible();
  await page.route(/wishlist-api\.php\?action=remove/, (route) => route.abort());
  await item(page, 'lego/10001').getByRole('button', { name: 'Remove' }).click();
  await expect(page.locator('#wish-message')).toContainText('Network error');
  await expect(item(page, 'lego/10001').getByRole('button', { name: 'Remove' })).toBeEnabled();
  await page.unroute(/wishlist-api\.php\?action=remove/);
  await reloadedBy(page, () => item(page, 'lego/10001').getByRole('button', { name: 'Remove' }).click());
  await expect(page.locator('#wish-empty')).toBeVisible();
});

test('the share page is read-only, printable and leaves out what arrived', async ({ page }) => {
  await page.request.post('/wishlist-api.php?action=add', form({ set_id: '10001', name: 'Plane <b>x</b>', note: 'birthday' }));
  await page.request.post('/wishlist-api.php?action=add', form({ set_id: '6080-1' }));
  await page.goto('/wishlist.php');
  await page.locator('#wish-share-link').click();
  await expect(page).toHaveURL(/wishlist-share\.php\?list=default$/);
  await expect(page.locator('h1')).toHaveText('Wishlist');
  await expect(page.locator('#wish-list li')).toHaveCount(2);
  await expect(page.locator('#wish-list li').first()).toContainText('Plane <b>x</b>');
  await expect(page.locator('#wish-list b')).toHaveCount(0);
  await expect(page.locator('button, form, input')).toHaveCount(0);
  await expect(page.locator('.topbar')).toHaveCount(0);
  await page.emulateMedia({ media: 'print' });
  await expect(page.locator('#wish-list')).toBeVisible();
  // the print button on the main page opens the print dialog of the browser
  await page.emulateMedia({ media: 'screen' });
  await page.goto('/wishlist.php');
  await page.evaluate(() => { window.printed = 0; window.print = () => { window.printed += 1; }; });
  await page.locator('#wish-print').click();
  expect(await page.evaluate(() => window.printed)).toBe(1);
});

test('several named lists: each has its own sets, share page and "got it"', async ({ page }) => {
  await page.request.post('/wishlist-api.php?action=add', form({ set_id: '10001', name: 'Plane' }));
  await page.goto('/wishlist.php');
  await expect(page.locator('.wish-list-tab[aria-current="page"]')).toContainText('Wishlist');
  await page.locator('#wish-list-name').fill('Sam <b>birthday</b>');
  await navigatedBy(page, () => page.locator('#wish-list-create').click());
  await expect(page).toHaveURL(/wishlist\.php\?list=sam-b-birthday-b$/);
  await expect(page.locator('.wish-list-tab[aria-current="page"]')).toContainText('Sam <b>birthday</b>');
  await expect(page.locator('#wish-empty')).toBeVisible();
  await add(page, '10002', 'Tiny car', 'for Sam');
  await add(page, '10001');
  await expect(page.locator('.wish-item')).toHaveCount(2);
  await expect(page.locator('.wish-list-tab').first()).toContainText('1');
  expect(readData('wishlists/lists.tsv')).toMatch(/^slug\tname\tcreated\ndefault\t\t\nsam-b-birthday-b\tSam <b>birthday<\/b>\t\d{4}-\d{2}-\d{2}\n$/);
  expect(readData('wishlists/sam-b-birthday-b.tsv')).toContain('lego/10002');
  expect(readData('wishlists/default.tsv')).not.toContain('lego/10002');
  // the share page and the print link belong to the list
  await page.locator('#wish-share-link').click();
  await expect(page).toHaveURL(/wishlist-share\.php\?list=sam-b-birthday-b$/);
  await expect(page.locator('h1')).toHaveText('Sam <b>birthday</b>');
  await expect(page.locator('#wish-list li')).toHaveCount(2);
  await page.goto('/wishlist-share.php');
  await expect(page.locator('h1')).toHaveText('Wishlist');
  await expect(page.locator('#wish-list li')).toHaveCount(1);
  // "got it" in one list takes the set off all of them once it has arrived
  await page.goto('/wishlist.php?list=sam-b-birthday-b');
  await reloadedBy(page, () => item(page, 'lego/10002').getByRole('button', { name: 'Got it' }).click());
  await expect.poll(() => exists('sets/lego/10002/6000011.pdf'), { timeout: 30000 }).toBe(true);
  await expect.poll(async () => (await (await page.request.get('/wishlist-api.php?action=list&list=sam-b-birthday-b')).json()).items.map((i) => i.id), { timeout: 30000 }).toEqual(['lego/10001']);
  // rename and delete (advanced mode); the first list cannot be deleted
  page.on('dialog', (d) => (d.type() === 'prompt' ? d.accept('Christmas') : d.accept()));
  await page.goto('/wishlist.php?list=sam-b-birthday-b');
  await reloadedBy(page, () => page.locator('#wish-list-rename').click());
  await expect(page.locator('.wish-list-tab[aria-current="page"]')).toContainText('Christmas');
  await navigatedBy(page, () => page.locator('#wish-list-delete').click());
  await expect(page).toHaveURL(/wishlist\.php$/);
  await expect(page.locator('.wish-list-tab')).toHaveCount(1);
  await expect(page.locator('#wish-list-delete')).toHaveCount(0);
  expect(exists('wishlists/sam-b-birthday-b.tsv')).toBe(false);
  expect(readData('wishlists/default.tsv')).toContain('lego/10001');
  // an empty or doubled name is refused in plain words
  await page.locator('#wish-list-create').click();
  await expect(page.locator('#wish-message')).toHaveText('Type a name for the list first.');
  await page.locator('#wish-list-name').fill('wishlist');
  await page.locator('#wish-list-create').click();
  await expect(page.locator('#wish-message')).toContainText('already');
  // an unknown list falls back to the first one
  await page.goto('/wishlist.php?list=nope');
  await expect(page.locator('.wish-list-tab[aria-current="page"]')).toContainText('Wishlist');
});

test('renaming and deleting a list say so when the server does not answer or refuses', async ({ page }) => {
  await page.request.post('/wishlist-api.php?action=create', form({ name: 'Birthday' }));
  page.on('dialog', (d) => (d.type() === 'prompt' ? d.accept('  ') : d.accept()));
  await page.goto('/wishlist.php?list=birthday');
  // a blank name is refused by the server in plain words
  await page.locator('#wish-list-rename').click();
  await expect(page.locator('#wish-message')).toContainText('The list needs a name');
  await page.route(/wishlist-api\.php\?action=delete_list/, (route) => route.abort());
  await page.locator('#wish-list-delete').click();
  await expect(page.locator('#wish-message')).toContainText('Network error');
  expect(readData('wishlists/lists.tsv')).toContain('birthday');
});

test('a wishlist.tsv of an earlier version shows up as the first list, unchanged', async ({ page }) => {
  const old = 'id\tadded\tname\tnote\nlego/10001\t2026-01-02\tPlane\tfor Sam\nlego/6080-1\t2026-01-03\t\t\n';
  writeFileSync(resolve(DATA, 'wishlist.tsv'), old);
  await page.goto('/wishlist.php');
  await expect(page.locator('.wish-item')).toHaveCount(2);
  await expect(item(page, 'lego/10001')).toContainText('for Sam');
  expect(exists('wishlist.tsv')).toBe(false);
  expect(readData('wishlists/default.tsv')).toBe(old);
});

test('the API refuses cross-site requests and ids that leave the data folder', async ({ page }) => {
  const api = page.request;
  expect((await api.post('/wishlist-api.php?action=add', { form: { set_id: '10001' } })).status()).toBe(403);
  expect((await api.post('/wishlist-api.php?action=add', { form: { set_id: '10001' }, headers: { ...API_HEADERS, Origin: 'https://evil.example' } })).status()).toBe(403);
  expect((await api.get('/wishlist-api.php?action=add')).status()).toBe(405);
  expect((await api.get('/wishlist-api.php?action=nope')).status()).toBe(404);
  for (const id of ['../etc', 'lego/../../etc', '/etc/passwd']) {
    expect((await api.post('/wishlist-api.php?action=add', form({ set_id: id }))).status(), id).toBe(400);
  }
  expect(exists('wishlists/default.tsv')).toBe(false);
});

test.describe('simple mode', () => {
  test.use({ mode: 'simple' });

  test('a child can add a wish, a grown-up decides the rest', async ({ page }) => {
    await page.goto('/wishlist.php');
    await add(page, '10001', 'Plane');
    await expect(item(page, 'lego/10001')).toBeVisible();
    await expect(page.locator('.wish-got, .wish-remove')).toHaveCount(0);
    await expect(page.locator('#wish-simple')).toHaveCount(0);
    for (const action of ['got', 'remove']) {
      const r = await page.request.post(`/wishlist-api.php?action=${action}`, form({ set_id: 'lego/10001' }));
      expect(r.status(), action).toBe(403);
      expect((await r.json()).kind).toBe('simple_mode');
    }
    expect(readData('wishlists/default.tsv')).toContain('lego/10001');
    // a new list is only a new line; renaming and deleting a list is a grown-up's job
    await page.locator('#wish-list-name').fill('Christmas');
    await navigatedBy(page, () => page.locator('#wish-list-create').click());
    await expect(page.locator('.wish-list-tab[aria-current="page"]')).toContainText('Christmas');
    await expect(page.locator('#wish-list-rename, #wish-list-delete')).toHaveCount(0);
    for (const action of ['rename', 'delete_list']) {
      const r = await page.request.post(`/wishlist-api.php?action=${action}`, form({ list: 'christmas', name: 'x' }));
      expect(r.status(), action).toBe(403);
    }
    expect(exists('wishlists/christmas.tsv') || readData('wishlists/lists.tsv').includes('christmas')).toBe(true);
    // the share page needs no mode
    await page.goto('/wishlist-share.php');
    await expect(page.locator('#wish-list li')).toHaveCount(1);
  });
});

for (const theme of ['light', 'dark']) {
  test(`wishlist pages are accessible: ${theme}`, async ({ page }) => {
    await page.request.post('/wishlist-api.php?action=add', form({ set_id: '10001', name: 'Plane', note: 'birthday' }));
    await page.emulateMedia({ colorScheme: theme });
    await page.goto('/wishlist.php');
    await axe(page, `wishlist ${theme}`);
    await page.goto('/wishlist-share.php');
    await axe(page, `wishlist share ${theme}`);
  });
}
