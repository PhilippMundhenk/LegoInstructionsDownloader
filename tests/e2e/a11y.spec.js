// Accessibility (#13): axe-core (WCAG 2.1 A and AA, contrast included) on every screen and state,
// in light and dark, on a wide screen and a phone.
import { test, expect, axe } from './fixtures.js';

for (const theme of ['light', 'dark']) {
  for (const [device, viewport] of [['desktop', { width: 1280, height: 900 }], ['phone', { width: 390, height: 844 }]]) {
    test(`collection, menus and messages: ${theme}, ${device}`, async ({ page }) => {
      await page.setViewportSize(viewport);
      await page.emulateMedia({ colorScheme: theme });
      await page.goto('/');
      await page.locator('#show-sold').check();
      await axe(page, `collection ${theme} ${device}`);
      await page.locator('#app-menu summary').click();
      await axe(page, `app menu ${theme} ${device}`);
      await page.keyboard.press('Escape');
      await page.locator('.card[data-id="lego/30640"] .card-menu-btn').click();
      await axe(page, `card menu ${theme} ${device}`);
      await page.keyboard.press('Escape');
      await page.locator('#set_id').fill('abc');
      await page.locator('#download-btn').click();
      await expect(page.locator('#status')).toHaveClass(/err/);
      await axe(page, `error toast ${theme} ${device}`);
    });
  }

  test(`the theme picked in the menu passes too: ${theme}`, async ({ page }) => {
    // the opposite system setting, so the explicit choice is what is checked
    await page.emulateMedia({ colorScheme: theme === 'dark' ? 'light' : 'dark' });
    await page.goto('/');
    await page.locator('#app-menu summary').click();
    await page.locator(`input[name="theme"][value="${theme}"]`).check();
    await axe(page, `picked ${theme}`);
  });
}

test('empty collection', async ({ page }) => {
  await page.goto('/');
  await page.locator('#search').fill('nothing like this');
  await expect(page.locator('#empty-filtered')).toBeVisible();
  await axe(page, 'filtered to nothing');
});
