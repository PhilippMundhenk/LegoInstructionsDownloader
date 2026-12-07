// The endpoints without the page: cross-site requests, methods, traversal, files (ported from run_e2e.sh).
import { test, expect, exists, readData, API_HEADERS } from './fixtures.js';

const form = (data) => ({ form: data, headers: API_HEADERS });

test('changes need POST and the X-Studstash header from the same origin', async ({ page }) => {
  const api = page.request;
  expect((await api.get('/api.php?action=delete')).status()).toBe(405);
  expect((await api.post('/api.php?action=delete', { form: { set_id: '30640' } })).status()).toBe(403);
  const evil = await api.post('/api.php?action=delete', { form: { set_id: '30640' }, headers: { ...API_HEADERS, Origin: 'https://evil.example' } });
  expect(evil.status()).toBe(403);
  expect(exists('sets/lego/30640')).toBe(true);
  expect((await api.get('/api.php?action=unknown')).status()).toBe(404);
  expect(await (await api.get('/api.php?action=health')).json()).toEqual({ ok: true, version: 'dev', data: 'ok' });
});

test('a cross-site form post cannot delete a set', async ({ page }) => {
  await page.goto('/');
  await page.setContent(`<form method="post" action="http://127.0.0.1:8864/api.php?action=delete">
    <input name="set_id" value="30640"></form>`);
  await Promise.all([page.waitForLoadState(), page.evaluate(() => document.forms[0].submit())]);
  await expect(page.locator('body')).toContainText('Cross-site request refused');
  expect(exists('sets/lego/30640')).toBe(true);
});

test('ids that leave the data folder are refused', async ({ page }) => {
  for (const action of ['delete', 'rename', 'sold']) {
    for (const id of ['../etc', 'lego/../../etc', '/etc/passwd', '30640/..', '..']) {
      const res = await page.request.post(`/api.php?action=${action}`, form({ set_id: id, name: 'x', sold: '1' }));
      expect(res.status(), `${action} ${id}`).toBe(400);
    }
  }
  expect((await page.request.post('/api.php?action=delete', form({ set_id: '' }))).status()).toBe(400);
  expect((await page.request.post('/api.php?action=sold', form({ set_id: '30640', sold: 'maybe' }))).status()).toBe(400);
});

test('set files, styles and the icon are served', async ({ page }) => {
  for (const [path, type] of [
    ['/css/main.css', 'text/css'],
    ['/js/app.js', 'javascript'],
    ['/icons/icon.svg', 'image/svg+xml'],
    ['/manifest.webmanifest', 'application/manifest+json'],
    ['/sw.js', 'javascript'],
    ['/js/pwa.js', 'javascript'],
    ['/offline.html', 'text/html'],
    ['/downloads/sets/lego/30640/30640_Prod.png', 'image/png'],
    ['/downloads/sets/lego/30640/1200001.pdf', 'application/pdf'],
  ]) {
    const res = await page.request.get(path);
    expect(res.status(), path).toBe(200);
    expect(res.headers()['content-type'], path).toContain(type);
  }
  await page.goto('/');
  for (const hidden of ['/downloads/config.json', '/downloads/locks/migrate.lock']) {
    expect((await page.request.get(hidden)).status(), hidden).toBe(403);
  }
  const html = await page.request.get('/');
  expect(html.headers()['content-security-policy']).toContain("default-src 'self'");
});

test('the sources are listed and one can be chosen for a download', async ({ page }) => {
  const sources = await (await page.request.get('/api.php?action=sources')).json();
  expect(sources).toEqual({ ok: true, sources: { 'lego.com': true, 'archive.org': true, 'brickinstructions.com': false, 'cobi.eu': true } });
  const off = await page.request.post('/api.php?action=download', form({ set_id: '6082', source: 'brickinstructions.com' }));
  expect(off.status()).toBe(400);
  expect((await off.json()).error).toBe('Unknown or disabled source: brickinstructions.com');
  const wrong = await page.request.post('/api.php?action=download', form({ set_id: '6081', source: 'lego.com' }));
  expect(wrong.status()).toBe(500);
  expect(exists('sets/lego/6081')).toBe(false);
  const ok = await page.request.post('/api.php?action=download', form({ set_id: '6081', source: 'archive.org' }));
  expect((await ok.json()).sources).toEqual({ 'lego/6081': 'archive.org' });
});

test('a set is added by hand with a PDF, photos and a cover; refusals leave nothing behind', async ({ page }) => {
  await page.goto('/');
  const send = (fields, files) => page.evaluate(async ({ fields, files }) => {
    const body = new FormData();
    for (const [key, value] of Object.entries(fields)) body.append(key, value);
    for (const f of files) body.append(f.field, new Blob([new Uint8Array(f.bytes)]), f.name);
    const res = await fetch('/api.php?action=add', { method: 'POST', headers: { 'X-Studstash': '1' }, body });
    return { status: res.status, data: await res.json() };
  }, { fields, files });
  const jpeg = [...Buffer.from('/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA=', 'base64')];
  const pdf = [...Buffer.from('%PDF-1.4\n')];
  const ok = await send({ brand: 'nanoblock', number: 'NBH-9', name: 'Sample Bird' }, [
    { field: 'instructions[]', name: 'manual.pdf', bytes: pdf },
    { field: 'instructions[]', name: 'p1.jpg', bytes: jpeg },
    { field: 'instructions[]', name: 'p2.jpg', bytes: jpeg },
    { field: 'cover', name: 'front.jpg', bytes: jpeg },
  ]);
  expect(ok).toEqual({ status: 200, data: { ok: true, id: 'nanoblock/NBH-9' } });
  expect(exists('sets/nanoblock/NBH-9/booklet.pdf')).toBe(true);
  expect(exists('sets/nanoblock/NBH-9/cover.jpg')).toBe(true);
  const bad = await send({ name: 'Nope' }, [{ field: 'instructions[]', name: 'x.pdf', bytes: [...Buffer.from('not a pdf')] }]);
  expect(bad.status).toBe(400);
  expect(bad.data.error).toBe('x.pdf is neither a PDF nor a JPEG photo');
  expect(exists('sets/custom/nope')).toBe(false);
  expect((await send({ brand: 'nanoblock', number: 'NBH-9', name: 'Again' }, [])).status).toBe(409);
  const forged = await page.request.post('/api.php?action=add', { multipart: { name: 'Evil' } });
  expect(forged.status()).toBe(403);
  await page.goto('/');
  await expect(page.locator('.card[data-id="nanoblock/NBH-9"] .card-title')).toHaveText('Sample Bird');
});

test('the backfill checks every existing set in the background and never touches user edits', async ({ page }) => {
  await page.context().addCookies([{ name: 'show_sold', value: '1', url: 'http://127.0.0.1:8864/' }]);
  await page.goto('/');
  const sets = await page.locator('#cards > .card').count();
  const before = readData('sets/lego/30699/set.txt');
  expect(await (await page.request.post('/api.php?action=backfill', form({}))).json()).toEqual({ ok: true, started: true });
  await expect.poll(async () => {
    const s = await (await page.request.get('/api.php?action=backfill')).json();
    return !s.running && s.counts.done + s.counts.missing + s.counts.error === sets;
  }, { timeout: 30000 }).toBe(true);
  const after = readData('sets/lego/30699/set.txt');
  expect(after.startsWith(before)).toBe(true);
  expect(after).toContain('name: Hedgehog Habitat\n');
  expect(after).toContain('sold: 2026-09-28\n');
  expect(readData('backfill.tsv')).toContain('lego/30699\terror\t');
  expect((await page.request.post('/api.php?action=backfill', { form: {} })).status()).toBe(403);
});
