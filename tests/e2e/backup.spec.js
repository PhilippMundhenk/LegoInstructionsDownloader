// Backup and restore (#34): the export as a zip (with and without PDFs and pictures, never the admin
// PIN), the restore in advanced mode (check first, nothing overwritten without asking) and the
// refusals (simple mode, hostile archives, cross-site requests).
import { writeFileSync, mkdirSync } from 'node:fs';
import { resolve } from 'node:path';
import { test, expect, readData, exists, log, DATA, API_HEADERS, axe } from './fixtures.js';
import { buildZip, readZip } from './zip.js';

const upload = (zip, name = 'backup.zip') => ({ name, mimeType: 'application/zip', buffer: zip });

/** Posts an archive to the restore endpoint like the page does. */
function restoreApi(page, zip, fields = {}, headers = API_HEADERS) {
  return page.request.post('/backup-api.php?action=restore', { headers, multipart: { archive: upload(zip), apply: '0', overwrite: '0', ...fields } });
}

async function exported(page, query = '') {
  const res = await page.request.get(`/backup-download.php${query}`);
  expect(res.status()).toBe(200);
  const body = await res.body();
  return { res, files: readZip(body), body };
}

test('the export is a zip of the text files, without PDFs, pictures or the admin PIN', async ({ page }) => {
  writeFileSync(resolve(DATA, 'config.json'), JSON.stringify({ http: { timeout: 9 }, admin: { pin: '' }, catalog: { refresh_days: 2 } }));
  mkdirSync(resolve(DATA, 'tags'), { recursive: true });
  writeFileSync(resolve(DATA, 'tags/kids.txt'), 'kid1\nkid2\n');
  mkdirSync(resolve(DATA, 'catalog/rebrickable'), { recursive: true });
  writeFileSync(resolve(DATA, 'catalog/rebrickable/sets.csv'), 'big');
  const { res, files } = await exported(page);
  expect(res.headers()['content-type']).toBe('application/zip');
  expect(res.headers()['content-disposition']).toMatch(/^attachment; filename="studstash-backup-\d{4}-\d{2}-\d{2}\.zip"$/);
  const names = Object.keys(files);
  for (const name of ['sets/lego/30699/set.txt', 'sets/lego/30640/name.txt', 'sets/lego/31099/data.json', 'sets/lego/7696/7696', 'tags/kids.txt', 'config.json', 'backup.txt']) expect(names).toContain(name);
  expect(names.filter((n) => /\.(pdf|png|jpe?g)$/.test(n))).toEqual([]);
  expect(names.filter((n) => n.startsWith('catalog/') || n.startsWith('locks/') || n.startsWith('cache/'))).toEqual([]);
  expect(files['sets/lego/30699/set.txt'].toString()).toBe(readData('sets/lego/30699/set.txt'));
  expect(JSON.parse(files['config.json']).http.timeout).toBe(9);
  expect(files['backup.txt'].toString()).toContain('media: no');
  expect(log()).toContain('[backup] export: ');
});

test('the admin PIN never leaves in a backup', async ({ page }) => {
  writeFileSync(resolve(DATA, 'config.json'), JSON.stringify({ admin: { pin: '4711' }, http: { timeout: 3 } }));
  for (const query of ['', '?media=1']) {
    const { res, files } = await exported(page, query);
    expect((await res.body()).includes('4711')).toBe(false);
    expect(JSON.parse(files['config.json'])).toEqual({ admin: { pin: '' }, http: { timeout: 3 } });
  }
});

test('with PDFs and pictures when asked for', async ({ page }) => {
  const { res, files } = await exported(page, '?media=1');
  expect(res.headers()['content-disposition']).toContain('-with-media.zip');
  const names = Object.keys(files);
  for (const name of ['sets/lego/31099/1100001.pdf', 'sets/lego/31099/31099_Prod.jpg', 'sets/lego/30640/1200001.pdf', 'sets/lego/30699/30699_Prod.png']) expect(names).toContain(name);
  expect(files['sets/lego/30640/1200001.pdf'].toString()).toBe('%PDF-1.4');
  expect(files['backup.txt'].toString()).toContain('media: yes');
});

test('the page offers both downloads and says what is in them', async ({ page }) => {
  await page.goto('/');
  await page.getByRole('link', { name: 'Backup', exact: true }).click();
  await expect(page).toHaveURL(/backup\.php$/);
  await expect(page.locator('.backup-size')).toContainText(/The backup is about \d+(\.\d)? (B|KB) in \d+ files; with PDFs and pictures about/);
  const download = page.waitForEvent('download');
  await page.locator('#export-meta').click();
  expect((await download).suggestedFilename()).toMatch(/^studstash-backup-\d{4}-\d{2}-\d{2}\.zip$/);
  const withMedia = page.waitForEvent('download');
  await page.locator('#export-media').click();
  expect((await withMedia).suggestedFilename()).toContain('with-media');
  await expect(page.locator('.nav-link')).toHaveCount(3);
});

test('check first, then restore the new files; different files stay unless replacing is confirmed', async ({ page }) => {
  await page.goto('/backup.php');
  const zip = buildZip({
    'tags/kids.txt': 'kid1\nkid2\n',
    'sets/lego/30699/set.txt': 'id: lego/30699\nname: Edited elsewhere\n',
    'sets/lego/30699/parts.tsv': 'part\tcolor\tquantity\n',
    'sets/lego/30640/name.txt': 'Cute Pug\n',
    'backup.txt': 'format: 1\n',
  });
  const before = readData('sets/lego/30699/set.txt');
  // nothing chosen yet
  await page.locator('#backup-check').click();
  await expect(page.locator('#backup-result')).toHaveText('Choose the backup zip first.');
  await page.locator('#backup-file').setInputFiles(upload(zip));
  await page.locator('#backup-check').click();
  await expect(page.locator('#backup-result')).toHaveText('2 new files, 1 already the same, 1 different from yours.');
  await expect(page.locator('#backup-changed li')).toHaveText(['sets/lego/30699/set.txt']);
  await expect(page.locator('#backup-restore-all')).toHaveText('Restore and replace 1 different files');
  // checking wrote nothing
  expect(exists('tags/kids.txt')).toBe(false);
  expect(readData('sets/lego/30699/set.txt')).toBe(before);

  await page.locator('#backup-restore-new').click();
  await expect(page.locator('#backup-result')).toHaveText('Restored 2 files; 1 different files were left as they were.');
  expect(readData('tags/kids.txt')).toBe('kid1\nkid2\n');
  expect(exists('sets/lego/30699/parts.tsv')).toBe(true);
  expect(readData('sets/lego/30699/set.txt')).toBe(before);
  await expect(page.locator('#backup-restore-new')).toBeHidden();
  expect(log()).toContain('[backup] restore: 2 written, 1 left as they were, 1 unchanged');

  // the same again: one difference left; replacing needs a confirmation
  await page.locator('#backup-check').click();
  await expect(page.locator('#backup-result')).toHaveText('0 new files, 3 already the same, 1 different from yours.');
  await expect(page.locator('#backup-restore-new')).toBeHidden();
  const dialogs = [];
  page.on('dialog', (dialog) => {
    dialogs.push(dialog.message());
    return dialogs.length === 1 ? dialog.dismiss() : dialog.accept();
  });
  await page.locator('#backup-restore-all').click();
  await expect.poll(() => dialogs.length).toBe(1);
  expect(dialogs[0]).toBe('Replace 1 files with the versions from the backup? Your current versions of them are lost.');
  expect(readData('sets/lego/30699/set.txt')).toBe(before);
  await page.locator('#backup-restore-all').click();
  await expect(page.locator('#backup-result')).toHaveText('Restored 1 files; 0 different files were left as they were.');
  expect(readData('sets/lego/30699/set.txt')).toBe('id: lego/30699\nname: Edited elsewhere\n');
  await page.locator('#backup-check').click();
  await expect(page.locator('#backup-result')).toHaveText('Everything in this backup is already here.');
});

test('a long list of differences is cut', async ({ page }) => {
  const entries = {};
  for (let i = 0; i < 25; i += 1) {
    mkdirSync(resolve(DATA, 'tags'), { recursive: true });
    writeFileSync(resolve(DATA, `tags/t${i}.txt`), 'mine\n');
    entries[`tags/t${i}.txt`] = 'theirs\n';
  }
  await page.goto('/backup.php');
  await page.locator('#backup-file').setInputFiles(upload(buildZip(entries)));
  await page.locator('#backup-check').click();
  await expect(page.locator('#backup-result')).toHaveText('0 new files, 0 already the same, 25 different from yours.');
  await expect(page.locator('#backup-changed li')).toHaveCount(21);
  await expect(page.locator('#backup-changed li').last()).toHaveText('… and 5 more');
  await expect(page.locator('#backup-restore-new')).toBeHidden();
});

test('a backup of this collection brings back a deleted set', async ({ page }) => {
  const { files, body } = await exported(page);
  expect(Object.keys(files)).toContain('sets/lego/30699/set.txt');
  const before = readData('sets/lego/30699/set.txt');
  const deleted = await page.request.post('/api.php?action=delete', { headers: API_HEADERS, form: { set_id: 'lego/30699' } });
  expect((await deleted.json()).ok).toBe(true);
  expect(exists('sets/lego/30699/set.txt')).toBe(false);
  await page.goto('/backup.php');
  await page.locator('#backup-file').setInputFiles(upload(body));
  await page.locator('#backup-check').click();
  await expect(page.locator('#backup-result')).toContainText('1 new files');
  await page.locator('#backup-restore-new').click();
  await expect(page.locator('#backup-result')).toContainText('Restored 1 files');
  expect(readData('sets/lego/30699/set.txt')).toBe(before);
  await page.goto('/');
  await page.locator('#show-sold').check();
  await expect(page.locator('.card[data-id="lego/30699"]')).toBeVisible();
});

test('hostile or broken archives are refused and nothing is written', async ({ page }) => {
  await page.goto('/backup.php');
  const hostile = {
    'parent folder': { '../evil.txt': 'x' },
    'absolute path': { '/tmp/evil.txt': 'x' },
    'a script': { 'sets/lego/30699/shell.php': '<?php echo 1;' },
    'outside the layout': { 'public/index.php': 'x' },
  };
  for (const [why, entries] of Object.entries(hostile)) {
    await page.locator('#backup-file').setInputFiles(upload(buildZip({ 'tags/harmless.txt': 'x', ...entries })));
    await page.locator('#backup-check').click();
    await expect(page.locator('#backup-result'), why).toContainText('Could not restore: The backup contains a path that is not allowed');
    await expect(page.locator('#backup-restore-new')).toBeHidden();
    const res = await restoreApi(page, buildZip({ 'tags/harmless.txt': 'x', ...entries }), { apply: '1', overwrite: '1' });
    expect([res.status(), (await res.json()).kind], why).toEqual([400, 'invalid_archive']);
  }
  expect(exists('tags/harmless.txt')).toBe(false);
  expect(exists('../evil.txt')).toBe(false);
  expect(exists('sets/lego/30699/shell.php')).toBe(false);
  await page.locator('#backup-file').setInputFiles(upload(Buffer.from('this is not a zip file, just some text. '.repeat(10)), 'notes.zip'));
  await page.locator('#backup-check').click();
  await expect(page.locator('#backup-result')).toContainText('Could not restore: The backup is not a usable zip archive');
  // a damaged file in an otherwise fine archive
  const damaged = buildZip({ 'tags/ok.txt': 'fine', 'tags/bad.txt': 'abc' });
  const centralAt = damaged.lastIndexOf(Buffer.from([0x50, 0x4B, 0x01, 0x02]));
  damaged.writeUInt32LE(0, centralAt + 16);
  const broken = await restoreApi(page, damaged, { apply: '1' });
  expect([broken.status(), (await broken.json()).kind]).toEqual([500, 'restore_failed']);
  expect(readData('tags/ok.txt')).toBe('fine');
  expect(exists('tags/bad.txt')).toBe(false);
});

test('the restore endpoint wants a same-site POST of a file, and shows network errors', async ({ page }) => {
  const zip = buildZip({ 'tags/a.txt': 'x' });
  expect((await restoreApi(page, zip, {}, {})).status()).toBe(403);
  expect((await restoreApi(page, zip, {}, { ...API_HEADERS, Origin: 'https://evil.example' })).status()).toBe(403);
  expect((await page.request.get('/backup-api.php?action=restore')).status()).toBe(405);
  expect((await page.request.post('/backup-api.php?action=other', { headers: API_HEADERS })).status()).toBe(404);
  expect((await page.request.post('/backup-api.php?action=restore', { headers: API_HEADERS, form: { apply: '1' } })).status()).toBe(400);
  expect(exists('tags/a.txt')).toBe(false);
  await page.goto('/backup.php');
  await page.route(/backup-api\.php/, (route) => route.abort());
  await page.locator('#backup-file').setInputFiles(upload(zip));
  await page.locator('#backup-check').click();
  await expect(page.locator('#backup-result')).toContainText('Could not restore: Network error');
  await expect(page.locator('#backup-check')).toBeEnabled();
});

test.describe('in simple mode', () => {
  test.use({ mode: 'simple' });

  test('the export is there, the restore is not, and the server refuses it', async ({ page }) => {
    await page.goto('/backup.php');
    await expect(page.locator('#export-meta')).toBeVisible();
    await expect(page.locator('#restore-simple')).toHaveText('Restoring changes your data, so it needs advanced mode. Switch to advanced mode in the menu.');
    await expect(page.locator('#restore-form')).toHaveCount(0);
    await expect(page.locator('input[type="file"]')).toHaveCount(0);
    expect((await page.request.get('/backup-download.php')).status()).toBe(200);
    const res = await restoreApi(page, buildZip({ 'tags/a.txt': 'x' }), { apply: '1', overwrite: '1' });
    expect([res.status(), (await res.json()).kind]).toEqual([403, 'simple_mode']);
    expect(exists('tags/a.txt')).toBe(false);
  });
});

for (const theme of ['light', 'dark']) {
  for (const [device, viewport] of [['desktop', { width: 1280, height: 900 }], ['phone', { width: 390, height: 844 }]]) {
    test(`backup page is accessible: ${theme}, ${device}`, async ({ page }) => {
      await page.setViewportSize(viewport);
      await page.emulateMedia({ colorScheme: theme });
      await page.goto('/backup.php');
      await axe(page, `backup ${theme} ${device}`);
      mkdirSync(resolve(DATA, 'tags'), { recursive: true });
      writeFileSync(resolve(DATA, 'tags/a.txt'), 'mine');
      await page.locator('#backup-file').setInputFiles(upload(buildZip({ 'tags/a.txt': 'theirs', 'tags/b.txt': 'new' })));
      await page.locator('#backup-check').click();
      await expect(page.locator('#backup-restore-all')).toBeVisible();
      await axe(page, `backup checked ${theme} ${device}`);
    });
  }
}
