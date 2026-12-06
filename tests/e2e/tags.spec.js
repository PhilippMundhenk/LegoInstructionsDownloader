// Tags (#20): groups and values on the tags page, tags on cards, the filter, tagging one or several
// sets, and the required groups the add dialog asks for (also in simple mode).
import { mkdirSync, writeFileSync, appendFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { test, expect, readData, exists, axe, reloadedBy, API_HEADERS, DATA } from './fixtures.js';

const form = (data) => ({ form: data, headers: API_HEADERS });

function group(slug, text) {
  mkdirSync(resolve(DATA, 'tags'), { recursive: true });
  writeFileSync(resolve(DATA, `tags/${slug}.txt`), text);
}

function withTags() {
  group('location', 'name: Location\nmandatory: no\nvalue: Basement\nvalue: Kid 1\n');
  group('status', 'name: Status\nmandatory: no\nvalue: Built\nvalue: In box\n');
  appendFileSync(resolve(DATA, 'sets/lego/31099/set.txt'), 'tag: location=Basement\ntag: status=Built\n');
}

test('the tags page: groups, values, rename, delete', async ({ page }) => {
  await page.goto('/tags.php');
  await expect(page.locator('.nav-link[aria-current="page"]')).toHaveText('Tags');
  await expect(page.locator('main .empty')).toHaveText('No tag groups yet. Create the first one below.');
  await page.locator('#new-group').fill('Location');
  await page.locator('.tag-new-group input[name="mandatory"]').check();
  await reloadedBy(page, () => page.locator('.tag-new-group button').click());
  await expect(page.locator('.tag-group-name')).toHaveText(['Location']);
  await expect(page.locator('input[data-action="tag_group_mandatory"]')).toBeChecked();
  expect(readData('tags/location.txt')).toBe('name: Location\nmandatory: yes\n');
  for (const value of ['Basement', 'Kid 1']) {
    await page.locator('#value-location').fill(value);
    await reloadedBy(page, () => page.locator('form[data-action="tag_value_add"] button').click());
  }
  await expect(page.locator('.tag-values .tag-chip > span:first-child')).toHaveText(['Basement', 'Kid 1']);
  await axe(page, 'tags page');
  // refusals show in the status line
  await page.locator('#value-location').fill('basement');
  await page.locator('form[data-action="tag_value_add"] button').click();
  await expect(page.locator('#tags-status')).toHaveText('The tag basement exists already');
  // rename and delete a value, switch off required, delete the group
  page.once('dialog', (d) => d.accept('Cellar'));
  await reloadedBy(page, () => page.locator('button[data-action="tag_value_rename"][data-value="Basement"]').click());
  await expect(page.locator('.tag-values .tag-chip > span:first-child')).toHaveText(['Cellar', 'Kid 1']);
  page.once('dialog', (d) => d.dismiss());
  await page.locator('button[data-action="tag_value_rename"][data-value="Cellar"]').click();
  page.once('dialog', (d) => d.dismiss());
  await page.locator('button[data-action="tag_value_remove"][data-value="Kid 1"]').click();
  await expect(page.locator('.tag-values .tag-chip')).toHaveCount(2);
  page.once('dialog', (d) => d.accept());
  await reloadedBy(page, () => page.locator('button[data-action="tag_value_remove"][data-value="Kid 1"]').click());
  await reloadedBy(page, () => page.locator('input[data-action="tag_group_mandatory"]').uncheck());
  expect(readData('tags/location.txt')).toContain('mandatory: no');
  page.once('dialog', (d) => d.accept());
  await reloadedBy(page, () => page.locator('button[data-action="tag_group_remove"]').click());
  expect(exists('tags/location.txt')).toBe(false);
  // the network fails
  await page.locator('#new-group').fill('Status');
  await page.route('**/api.php?action=tag_group_add', (route) => route.abort(), { times: 1 });
  await page.locator('.tag-new-group button').click();
  await expect(page.locator('#tags-status')).toContainText('Network error:');
});

test('tags on cards, the filter, and tagging one set from its menu', async ({ page }) => {
  withTags();
  await page.goto('/');
  const card = page.locator('.card[data-id="lego/31099"]');
  await expect(card.locator('.card-tags .tag-chip')).toHaveText(['Location Basement', 'Status Built']);
  await expect(page.locator('#tag-filter option')).toHaveText(['All tags', 'Location: Basement', 'Status: Built']);
  await page.locator('#tag-filter').selectOption('status=Built');
  await expect(page.locator('#cards > .card:visible')).toHaveCount(1);
  await page.locator('#tag-filter').selectOption('');
  await expect(page.locator('#cards > .card:visible')).toHaveCount(3);

  await card.locator('.card-menu-btn').click();
  await card.locator('.card-tags-edit').click();
  await expect(page.locator('#tag-location')).toHaveValue('Basement');
  await expect(page.locator('#tag-for')).toHaveText('For 1 sets');
  await axe(page, 'tag dialog');
  await page.locator('#tag-location').selectOption('Kid 1');
  await page.locator('#tag-status').selectOption('');
  await page.route('**/api.php?action=tags_set', (route) => route.fulfill({ status: 400, json: { ok: false, error: 'lego/31099: Could not write set.txt' } }), { times: 1 });
  await page.locator('#tag-save').click();
  await expect(page.locator('#tag-error')).toHaveText('lego/31099: Could not write set.txt');
  await reloadedBy(page, () => page.locator('#tag-save').click());
  await expect(card.locator('.card-tags .tag-chip')).toHaveText(['Location Kid 1']);
  expect(readData('sets/lego/31099/set.txt')).toContain('tag: location=Kid 1\n');
  expect(readData('sets/lego/31099/set.txt')).not.toContain('status=');
  await card.locator('.card-menu-btn').click();
  await card.locator('.card-tags-edit').click();
  await page.locator('#tag-cancel').click();
  await expect(page.locator('#tag-dialog')).toBeHidden();
});

test('several sets are tagged together', async ({ page }) => {
  withTags();
  await page.goto('/');
  await page.locator('#select-start').click();
  await expect(page.locator('#select-bar')).toBeVisible();
  await expect(page.locator('#select-tag')).toBeDisabled();
  await page.locator('.card[data-id="lego/30640"] .card-title').click();
  await page.locator('.card[data-id="lego/7696"] .card-image').click();
  await expect(page).toHaveURL(/\/$/);
  await expect(page.locator('#select-count')).toHaveText('2 selected');
  await page.locator('.card[data-id="lego/7696"] .card-image').click();
  await expect(page.locator('#select-count')).toHaveText('1 selected');
  await page.locator('.card[data-id="lego/7696"] .card-image').click();
  await axe(page, 'selecting');
  await page.locator('#select-tag').click();
  await expect(page.locator('#tag-for')).toHaveText('For 2 sets');
  await expect(page.locator('#tag-location')).toHaveValue('__keep');
  await page.locator('#tag-status').selectOption('In box');
  await reloadedBy(page, () => page.locator('#tag-save').click());
  for (const id of ['30640', '7696']) expect(readData(`sets/lego/${id}/set.txt`)).toContain('tag: status=In box\n');
  expect(readData('sets/lego/31099/set.txt')).toContain('tag: status=Built\n');
  await page.locator('#select-start').click();
  await page.locator('.card[data-id="lego/30640"] .card-image').click();
  await page.locator('#select-cancel').click();
  await expect(page.locator('#select-bar')).toBeHidden();
  await expect(page.locator('.card.is-selected')).toHaveCount(0);
});

for (const mode of ['advanced', 'simple']) {
  test.describe(`required tags when adding, ${mode} mode`, () => {
    test.use({ mode });

    test('the add dialog asks with big buttons', async ({ page }) => {
      group('location', 'name: Location\nmandatory: yes\nvalue: Basement\nvalue: Kid 1\n');
      group('empty', 'name: Empty\nmandatory: yes\n');
      await page.goto('/');
      await page.locator('#add-open').click();
      await page.locator('#add-number').fill('10002');
      await page.locator('#add-submit').click();
      await expect(page.locator('#add-tags .choices-question')).toHaveText(['Choose the Location']);
      await expect(page.locator('#add-tags .tag-choice')).toHaveText(['Basement', 'Kid 1']);
      await expect(page.locator('#add-tags .tag-choice').first()).toBeFocused();
      await page.keyboard.press('Escape');
      await expect(page.locator('#add-dialog')).toBeVisible();
      await axe(page, `required tags ${mode}`);
      await page.route('**/api.php?action=tags_set', (route) => route.abort(), { times: 1 });
      await page.locator('#add-tags .tag-choice', { hasText: 'Kid 1' }).click();
      await expect(page.locator('#add-tags .add-error')).toHaveText('Studstash did not answer. Check the connection and try again.');
      await reloadedBy(page, () => page.locator('#add-tags .tag-choice', { hasText: 'Kid 1' }).click());
      expect(readData('sets/lego/10002/set.txt')).toContain('tag: location=Kid 1\n');
      await expect(page.locator('.card[data-id="lego/10002"] .tag-chip')).toHaveText(['Location Kid 1']);
    });
  });
}

test.describe('simple mode', () => {
  test.use({ mode: 'simple' });

  test('the tags page only shows; the server refuses changes; tags are only ever added', async ({ page }) => {
    withTags();
    await page.goto('/tags.php');
    await expect(page.locator('.tag-group-name')).toHaveText(['Location', 'Status']);
    await expect(page.locator('form[data-action], button[data-action], input[data-action]')).toHaveCount(0);
    for (const [action, data] of [['tag_group_add', { name: 'X' }], ['tag_value_add', { group: 'location', value: 'X' }], ['tag_group_remove', { group: 'location' }]]) {
      expect((await page.request.post(`/api.php?action=${action}`, form(data))).status(), action).toBe(403);
    }
    const r = await page.request.post('/api.php?action=tags_set', form({ set_ids: 'lego/31099,lego/30640', 'tags[location]': 'Kid 1' }));
    expect((await r.json()).tags).toEqual({ 'lego/31099': { location: 'Basement', status: 'Built' }, 'lego/30640': { location: 'Kid 1' } });
    await page.goto('/');
    await expect(page.locator('#select-start')).toHaveCount(0);
    await expect(page.locator('.card-tags-edit')).toHaveCount(0);
  });
});
