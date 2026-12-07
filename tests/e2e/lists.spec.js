// Infinite scrolling and pictures that load ahead (#124, #156): the Sets page is paged by the
// server, the lists that are in the page whole show a page at a time, "Show more" is the no-script link.
import { writeFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { test, expect, resetData, DATA } from './fixtures.js';

test('the Sets page loads the next cards while the end of the list nears', async ({ page }) => {
  resetData({ extra: 60 });
  await page.goto('/');
  await expect(page.locator('#count')).toHaveText('63 sets');
  // the first page only; the first screenful's pictures are fetched at once, the next ones lazily
  await expect.poll(() => page.locator('#cards > .card').count()).toBeGreaterThanOrEqual(24);
  await expect(page.locator('.card[data-id="lego/30640"] .card-image-link img')).toHaveAttribute('fetchpriority', 'high');
  // the no-script link is not visible with script
  await expect(page.locator('#cards-more .show-more')).toBeHidden();
  await page.locator('#cards > .card').last().scrollIntoViewIfNeeded();
  await expect.poll(() => page.locator('#cards > .card').count()).toBe(63);
  await expect(page.locator('#cards-more')).toBeHidden();
  // a filter asks the server and starts the paging again
  await page.locator('#search').fill('filler 15');
  await expect(page.locator('#count')).toHaveText('1 set');
  await expect(page.locator('#cards > .card')).toHaveCount(1);
  await page.locator('#search').fill('');
  await expect(page.locator('#count')).toHaveText('63 sets');
  // deleting a card keeps the count and the next page in step
  await page.locator('#cards > .card').nth(1).locator('.card-menu-btn').click();
  page.once('dialog', (dialog) => dialog.accept());
  await page.locator('#cards > .card').nth(1).locator('.card-delete').click();
  await expect(page.locator('#count')).toHaveText('62 sets');
});

test('without script the Sets page ends in a Show more link', async ({ page }) => {
  resetData({ extra: 60 });
  const first = await (await page.request.get('/')).text();
  expect(first.match(/<li class="card/g)).toHaveLength(24);
  expect(first).toContain('href="?show=48"');
  const more = await (await page.request.get('/?show=48')).text();
  expect(more.match(/<li class="card/g)).toHaveLength(48);
  expect(more).toContain('href="?show=72"');
  const last = await (await page.request.get('/?show=72')).text();
  expect(last.match(/<li class="card/g)).toHaveLength(63);
  expect(last).toMatch(/id="cards-more" hidden/);
  const fragment = await (await page.request.get('/?fragment=1&offset=48&q=filler')).json();
  expect(fragment.next).toBeNull();
  expect(fragment.count).toBe(60);
});

test('a list that is in the page whole shows a page at a time', async ({ page }) => {
  let rows = 'id\tadded\tname\tnote\n';
  for (let i = 0; i < 70; i += 1) rows += `lego/${70000 + i}\t2026-12-01\tWanted ${i}\t\n`;
  writeFileSync(resolve(DATA, 'wishlist.tsv'), rows);
  await page.goto('/wishlist.php');
  await expect(page.locator('#wish-list > li')).toHaveCount(70);
  await expect(page.locator('#wish-list > li.is-later')).toHaveCount(22);
  await page.locator('.list-end').scrollIntoViewIfNeeded();
  await expect(page.locator('#wish-list > li.is-later')).toHaveCount(0);
});

test('pictures in view load at once, the others lazily', async ({ page }) => {
  await page.goto('/wishlist.php');
  const result = await page.evaluate(() => {
    const box = document.createElement('div');
    box.innerHTML = '<img id="near" alt="" width="10" height="10"><div id="gap"></div><img id="far" alt="" width="10" height="10"><img id="marked" loading="eager" alt="">';
    box.querySelector('#gap').style.height = '6000px';
    box.style.cssText = 'position:absolute;top:0;left:0;display:block';
    document.body.prepend(box);
    window.StudstashLists.pictures(box);
    const get = (id) => [box.querySelector('#' + id).getAttribute('fetchpriority'), box.querySelector('#' + id).getAttribute('loading')];
    return { near: get('near'), far: get('far'), marked: get('marked') };
  });
  expect(result.near).toEqual(['high', null]);
  expect(result.far).toEqual([null, 'lazy']);
  expect(result.marked).toEqual([null, 'eager']);
});
