// The tag filter of the parts area (#100): the parts library, missing parts, minifigures and bins
// count only the sets that carry the chosen tag.
import { mkdirSync, writeFileSync, appendFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { test, expect, DATA, API_HEADERS, axe, navigatedBy } from './fixtures.js';
import { SIM_PORT } from '../../playwright.config.js';

async function withTaggedSets(page) {
  writeFileSync(resolve(DATA, 'config.json'), JSON.stringify({ catalog: { base_url: `http://127.0.0.1:${SIM_PORT}/media/downloads` } }));
  expect((await (await page.request.post('/api.php?action=catalog_refresh', { headers: API_HEADERS })).json()).result).toBe('updated');
  mkdirSync(resolve(DATA, 'tags'), { recursive: true });
  writeFileSync(resolve(DATA, 'tags/location.txt'), 'name: Location\nmandatory: no\nvalue: Kids room\nvalue: Basement\n');
  appendFileSync(resolve(DATA, 'sets/lego/7696/set.txt'), 'tag: location=Kids room\n');
  appendFileSync(resolve(DATA, 'sets/lego/31099/set.txt'), 'tag: location=Basement\n');
}

const tagFilter = (page) => page.locator('#tag-filter');
const rows = (page) => page.locator('.part-row:visible');

test('parts library: only the parts of the sets with a tag', async ({ page }) => {
  await withTaggedSets(page);
  await page.goto('/parts.php');
  await expect(tagFilter(page).locator('option')).toHaveText(['All tags', 'Location: Basement', 'Location: Kids room']);
  await expect(page.locator('#parts-summary')).toHaveText('6 different parts, 17 pieces');
  await navigatedBy(page, () => tagFilter(page).selectOption('location=Kids room'));
  await expect(page).toHaveURL(/tag=location%3DKids\+room/);
  await expect(tagFilter(page)).toHaveValue('location=Kids room');
  await expect(page.locator('#parts-summary')).toHaveText('2 different parts, 6 pieces');
  await expect(rows(page)).toHaveCount(2);
  // the other filters work inside the tag; the export holds the same parts
  await page.locator('#parts-search').fill('nothing like this');
  await expect(page.locator('#parts-none')).toBeVisible();
  const csv = await (await page.request.get(await page.locator('a', { hasText: 'Rebrickable CSV' }).getAttribute('href'))).text();
  expect(csv.trim().split('\n')).toHaveLength(3);
  await axe(page, 'parts library with a tag');
  // the search is one more filter of the same form (#157): empty it before going back to all tags
  await page.locator('#parts-search').fill('');
  await navigatedBy(page, () => tagFilter(page).selectOption(''));
  await expect(rows(page)).toHaveCount(6);
  // a tag nobody carries is ignored
  await page.goto('/parts.php?tag=location%3DNowhere');
  await expect(tagFilter(page)).toHaveValue('');
  await expect(rows(page)).toHaveCount(6);
});

test('missing parts, minifigures and bins with a tag', async ({ page }) => {
  await withTaggedSets(page);
  const post = (action, form) => page.request.post(`/parts-api.php?action=${action}`, { headers: API_HEADERS, form });
  await post('missing', { set_id: 'lego/31099', part: '3001', color: '14', spare: '0', kind: 'part', quantity: '1' });
  await post('fig_add', { name: 'Astronaut', source: 'Store' });

  await page.goto('/missing.php');
  await expect(page.locator('.missing-set')).toHaveCount(1);
  await navigatedBy(page, () => tagFilter(page).selectOption('location=Kids room'));
  await expect(page.locator('.empty')).toHaveText("No set misses parts. Mark missing parts on a set's page.");
  await navigatedBy(page, () => tagFilter(page).selectOption('location=Basement'));
  await expect(page.locator('.missing-set')).toHaveCount(1);
  const xml = await (await page.request.get(await page.locator('a', { hasText: 'BrickLink XML' }).getAttribute('href'))).text();
  expect(xml).toContain('<ITEMID>3001</ITEMID>');
  const none = await (await page.request.get('/parts-export.php?format=bricklink&list=missing&tag=location%3DKids%20room')).text();
  expect(none).not.toContain('<ITEMID>');

  // the loose figure carries no tag
  await page.goto('/minifigs.php');
  await expect(page.locator('.fig-row')).toHaveCount(1);
  await page.goto('/minifigs.php?tag=location%3DKids%20room');
  await expect(tagFilter(page)).toHaveValue('location=Kids room');
  await expect(page.locator('.fig-row')).toHaveCount(0);

  // bins: the finder holds the parts of the tag, the suggested scheme stays about everything
  await page.goto('/bins.php');
  await expect(page.locator('#bins-find-list .part-row')).toHaveCount(6);
  const suggestion = await page.locator('.bins-suggestion').innerText();
  await navigatedBy(page, () => tagFilter(page).selectOption('location=Kids room'));
  await expect(page.locator('#bins-find-list .part-row')).toHaveCount(2);
  expect(await page.locator('.bins-suggestion').innerText()).toBe(suggestion);
  await axe(page, 'bins with a tag');
});
