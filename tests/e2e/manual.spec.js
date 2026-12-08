// Adding sets by hand (#61): other brands, own booklets as PDFs or photos, a cover; the brand
// badge and the brand filter.
import { test, expect, readData, exists, axe, reloadedBy } from './fixtures.js';

const JPEG = Buffer.from('/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA=', 'base64');
const PDF = Buffer.from('%PDF-1.4\n% synthetic booklet\n%%EOF\n');
const file = (name, buffer, mimeType) => ({ name, mimeType, buffer });

async function openManual(page) {
  await page.locator('#add-open').click();
  await page.locator('.brand-chip[data-brand="custom"]').click();
  await expect(page.locator('#manual-form')).toBeVisible();
  await expect(page.locator('#add-form')).toBeHidden();
  await expect(page.locator('#manual-name')).toBeFocused();
}

test('a Nanoblock set with a PDF and booklet photos, then the brand filter', async ({ page }) => {
  await page.goto('/');
  await expect(page.locator('#brand-filter')).toHaveCount(0);
  await openManual(page);
  await axe(page, 'adding by hand');
  await page.locator('#manual-brand').selectOption('nanoblock');
  await page.locator('#manual-name').fill('Sample Bird');
  await page.locator('#manual-number').fill('NBH-9');
  await page.locator('#manual-files').setInputFiles([file('book.pdf', PDF, 'application/pdf'), file('page-1.jpg', JPEG, 'image/jpeg'), file('page-2.jpg', JPEG, 'image/jpeg')]);
  await page.locator('#manual-cover').setInputFiles(file('box.jpg', JPEG, 'image/jpeg'));
  await reloadedBy(page, () => page.locator('#manual-submit').click());
  const card = page.locator('.card[data-id="nanoblock/NBH-9"]');
  await expect(card).toHaveClass(/is-new/);
  await expect(card.locator('.brand-badge')).toHaveText('Nanoblock');
  await expect(card.locator('.card-title')).toHaveText('Sample Bird');
  expect(readData('sets/nanoblock/NBH-9/set.txt')).toContain('source: manual\n');
  expect(exists('sets/nanoblock/NBH-9/booklet.pdf')).toBe(true);

  // two brands now: the filter, together with the search
  await expect(page.locator('#brand-filter option')).toHaveText(['All brands', 'LEGO', 'Nanoblock']);
  await page.locator('#brand-filter').selectOption('nanoblock');
  await expect(page.locator('#cards > .card:visible')).toHaveCount(1);
  await expect(page.locator('#count')).toHaveText('1 set');
  await page.locator('#search').fill('pug');
  await expect(page.locator('#cards > .card:visible')).toHaveCount(0);
  await page.locator('#brand-filter').selectOption('');
  await expect(page.locator('#cards > .card:visible')).toHaveCount(1);
  await expect(page.locator('#cards > .card:visible .card-title')).toHaveText('Cute Pug');
});

test('a new brand, a number made from the name, and back to LEGO', async ({ page }) => {
  await page.goto('/');
  await openManual(page);
  await page.locator('.brand-chip[data-brand="lego"]').click();
  await expect(page.locator('#add-form')).toBeVisible();
  await expect(page.locator('#add-number')).toBeFocused();
  await page.locator('.brand-chip[data-brand="custom"]').click();
  await page.locator('#manual-brand').selectOption('__new');
  await expect(page.locator('#manual-brand-name')).toBeFocused();
  await page.locator('#manual-name').fill('Garden Shed');
  await page.locator('#manual-submit').click();
  await expect(page.locator('#manual-error')).toHaveText('Give the new brand a name.');
  await page.locator('#manual-brand-name').fill('Acme Bricks');
  await reloadedBy(page, () => page.locator('#manual-submit').click());
  expect(readData('brands/acme-bricks.txt')).toContain('Acme Bricks');
  const card = page.locator('.card[data-brand="acme-bricks"]');
  await expect(card.locator('.brand-badge')).toHaveText('Acme Bricks');
  await expect(card.locator('.instructions-empty')).toBeVisible();
  // the new brand is offered next time
  await page.locator('#add-open').click();
  await page.locator('.brand-chip[data-brand="custom"]').click();
  await expect(page.locator('#manual-brand option[value="acme-bricks"]')).toHaveText('Acme Bricks');
});

test('refusals and failures keep the form with a plain message', async ({ page }) => {
  await page.goto('/');
  await openManual(page);
  await page.locator('#manual-submit').click();
  await expect(page.locator('#manual-error')).toHaveText('Give the set a name.');
  await page.locator('#manual-name').fill('Photo Set');
  await page.locator('#manual-files').setInputFiles(file('notes.txt', Buffer.from('hello'), 'text/plain'));
  await page.locator('#manual-submit').click();
  await expect(page.locator('#manual-error')).toContainText('The set could not be added: ');
  await expect(page.locator('#manual-name')).toBeEnabled();
  await page.locator('#manual-files').setInputFiles([]);
  // a number that exists already
  await page.locator('#manual-brand').selectOption('lego');
  await page.locator('#manual-number').fill('31099');
  await page.locator('#manual-submit').click();
  await expect(page.locator('#manual-error')).toHaveText('A set with this number is already in your collection.');
  // the server or the network fails; a new brand that is refused
  await page.locator('#manual-number').fill('');
  await page.route('**/api.php?action=add', (route) => route.abort(), { times: 1 });
  await page.locator('#manual-submit').click();
  await expect(page.locator('#manual-error')).toHaveText('Studstash did not answer. Check the connection and try again.');
  await page.locator('#manual-brand').selectOption('__new');
  await page.locator('#manual-brand-name').fill('Bad');
  await page.route('**/api.php?action=brand', (route) => route.fulfill({ status: 400, json: { ok: false, error: 'Brand exists' } }), { times: 1 });
  await page.locator('#manual-submit').click();
  await expect(page.locator('#manual-error')).toHaveText('The set could not be added: Brand exists');
  // while it saves the dialog is locked
  let release;
  const gate = new Promise((r) => { release = r; });
  await page.route('**/api.php?action=brand', async (route) => { await gate; await route.continue(); }, { times: 1 });
  await page.locator('#manual-brand-name').fill('Slow Bricks');
  await page.locator('#manual-submit').click();
  await expect(page.locator('#add-dialog')).toHaveAttribute('aria-busy', 'true');
  await expect(page.locator('#manual-name')).toBeDisabled();
  await expect(page.locator('#manual-progress-text')).toHaveText('Saving Photo Set…');
  await page.keyboard.press('Escape');
  await expect(page.locator('#add-dialog')).toBeVisible();
  await reloadedBy(page, async () => release());
  await expect(page.locator('.card[data-brand="slow-bricks"]')).toHaveCount(1);
});

test.describe('simple mode', () => {
  test.use({ mode: 'simple' });

  test('adding by hand works for a child, without making brands', async ({ page }) => {
    await page.goto('/');
    await openManual(page);
    await expect(page.locator('select#manual-brand')).toHaveCount(0);
    await page.locator('#manual-name').fill('Paper Boat');
    await page.locator('#manual-files').setInputFiles(file('book.pdf', PDF, 'application/pdf'));
    await reloadedBy(page, () => page.locator('#manual-submit').click());
    await expect(page.locator('.card[data-brand="custom"] .card-title')).toHaveText('Paper Boat');
  });
});
