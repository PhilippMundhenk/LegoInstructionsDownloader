// COBI's manuals as a source (#62): a COBI set is downloaded from the simulated manuals catalog
// (tools/source-sim/CobiSim.php) through the real API and shows up with both manual versions.
import { test, expect, API_HEADERS, readData, exists } from './fixtures.js';

test('a COBI set with two manual versions, and one whose manual is gone', async ({ page }) => {
  const res = await page.request.post('/api.php?action=download', { headers: API_HEADERS, form: { set_id: 'cobi/9001' } });
  const data = await res.json();
  expect(data.ok, JSON.stringify(data)).toBe(true);
  expect(data.sources).toEqual({ 'cobi/9001': 'cobi.eu' });
  expect(exists('sets/cobi/9001/publication.pdf')).toBe(true);
  expect(exists('sets/cobi/9001/2-publication.pdf')).toBe(true);
  expect(readData('sets/cobi/9001/set.txt')).toContain('name: Sample Tank\n');
  await page.goto('/');
  const card = page.locator('.card[data-id="cobi/9001"]');
  await expect(card).toContainText('Sample Tank');
  await expect(card.locator('a.instruction')).toHaveCount(2);

  const gone = await page.request.post('/api.php?action=download', { headers: API_HEADERS, form: { set_id: 'cobi/9003' } });
  expect((await gone.json()).ok).toBe(false);
  expect(exists('sets/cobi/9003')).toBe(false);
});
