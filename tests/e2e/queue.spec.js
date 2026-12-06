// The persistent download queue (#32) and the progress of a download (#57): jobs added through the
// API are downloaded by the real worker (bin/queue.php) from the source simulator; the status page
// lists them with their progress and lets an administrator try again or remove a job.
import { test, expect, readData, exists, log, API_HEADERS } from './fixtures.js';

const form = (data) => ({ form: data, headers: API_HEADERS });
const queue = async (page) => (await page.request.get('/api.php?action=queue')).json();
const job = (page, state) => page.locator(`.queue-job[data-state="${state}"]`);

test('several numbers are queued, downloaded one after the other and listed with their progress', async ({ page }) => {
  const added = await (await page.request.post('/api.php?action=download', form({ set_id: '10002, 10001', queue: '1' }))).json();
  expect(added.queued).toBe(true);
  expect(Object.keys(added.jobs)).toEqual(['lego/10002', 'lego/10001']);
  await expect.poll(async () => (await queue(page)).counts.done, { timeout: 30000 }).toBe(2);
  expect(exists('sets/lego/10002/6000011.pdf')).toBe(true);
  expect(readData('sets/lego/10001/set.txt')).toContain('name: Sample Propeller Plane\n');
  const jobs = (await queue(page)).jobs;
  expect(jobs.map((j) => [j.set, j.result, j.attempts]).sort()).toEqual([['lego/10001', 'ok', 1], ['lego/10002', 'ok', 1]]);
  expect(jobs.every((j) => j.total > 0 && j.done === j.total)).toBe(true);
  expect(log()).toContain('[lego/10001] queued (add)');
  // nothing is left of the progress while no download runs
  const progress = await (await page.request.get('/api.php?action=progress&set_id=lego/10001')).json();
  expect(progress).toMatchObject({ ok: true, active: false });
  expect((await page.request.get('/api.php?action=progress&set_id=..%2Fx')).status()).toBe(400);
});

test('a set no source knows fails at once; the status page can retry and remove it', async ({ page }) => {
  await page.request.post('/api.php?action=download', form({ set_id: '99999', queue: '1' }));
  await expect.poll(async () => (await queue(page)).counts.failed, { timeout: 30000 }).toBe(1);
  // measured first, so the page does not reload itself while the test runs (#123)
  await page.request.get('/api.php?action=status');
  await page.goto('/status.php');
  const failed = job(page, 'failed');
  await expect(failed).toContainText('Set 99999: No source knows this set number. Check the number on the box.');
  await expect(failed).not.toContainText('lego/99999');
  await expect(page.locator('#queue-summary')).toHaveText('0 waiting, 0 running, 1 failed');
  await failed.getByRole('button', { name: 'Try again' }).click();
  await expect.poll(async () => (await queue(page)).jobs[0]?.state === 'failed' && (await queue(page)).jobs[0].attempts === 1, { timeout: 30000 }).toBe(true);
  await expect(job(page, 'failed')).toHaveCount(1);
  await page.locator('#queue-retry-all').click();
  await expect(job(page, 'failed')).toHaveCount(1, { timeout: 30000 });
  await job(page, 'failed').getByRole('button', { name: 'Remove' }).click();
  await expect(page.locator('#queue-summary')).toHaveText('Nothing in the queue.');
  expect((await queue(page)).jobs).toEqual([]);
});

test('the status page follows a running job and shows the retry time of a waiting one', async ({ page }) => {
  const jobs = [
    { id: '20261206100000-aaaaaa', set: 'lego/10001', number: '10001', name: 'Sample Propeller Plane', exists: true, ignored: false, reason: 'running', lego_url: 'https://www.lego.com/en-us/product/10001', rebrickable_url: 'https://rebrickable.com/sets/10001-1/', state: 'running', phase: 'files', done: 2, total: 5, attempts: 0, next_at: 0, error: '' },
    { id: '20261206100001-bbbbbb', set: 'lego/10002', number: '10002', name: '', exists: false, ignored: false, reason: 'retry', lego_url: '', rebrickable_url: '', state: 'queued', phase: '', done: 0, total: 0, attempts: 2, next_at: 1796500000, error: 'HTTP 500' },
    { id: '20261206100002-cccccc', set: 'lego/10003', number: '10003', name: '', exists: false, ignored: false, reason: 'done', lego_url: '', rebrickable_url: '', state: 'done', phase: 'storing', done: 3, total: 3, attempts: 1, next_at: 0, error: '' },
  ];
  let calls = 0;
  await page.route(/api\.php\?action=queue$/, (route) => {
    calls += 1;
    return route.fulfill({ json: { ok: true, running: true, counts: { queued: 1, running: 1, done: 1, failed: 0 }, jobs } });
  });
  // measured first, so the page does not reload itself while the test runs (#123)
  await page.request.get('/api.php?action=status');
  await page.goto('/status.php');
  await expect(page.locator('#queue-summary')).toHaveText('1 waiting, 1 running, 0 failed');
  await expect(job(page, 'running')).toContainText('Sample Propeller Plane (10001): Downloading now. downloading files 2 of 5 files');
  await expect(job(page, 'running').getByRole('link', { name: 'Set page' })).toHaveAttribute('href', 'set.php?id=lego%2F10001');
  await expect(job(page, 'running').getByRole('link', { name: 'LEGO.com' })).toHaveAttribute('href', 'https://www.lego.com/en-us/product/10001');
  await expect(job(page, 'running').getByRole('link', { name: 'Rebrickable' })).toHaveAttribute('target', '_blank');
  await expect(job(page, 'running').locator('button')).toHaveCount(0);
  await expect(job(page, 'queued')).toContainText('Set 10002: The last try did not work. Studstash tries again by itself. next try');
  await expect(job(page, 'queued')).not.toContainText('HTTP 500');
  await expect(job(page, 'queued').locator('.health-problem-text')).toHaveAttribute('title', 'HTTP 500');
  await expect(job(page, 'done').locator('button')).toHaveCount(1);
  await expect.poll(() => calls, { timeout: 10000 }).toBeGreaterThan(1);
  // an answer that never comes is reported
  await page.unroute(/api\.php\?action=queue$/);
  await page.route(/api\.php\?action=queue$/, (route) => route.abort());
  await page.locator('#queue-clear').click();
  await expect(page.locator('#queue-summary')).toContainText('Network error', { timeout: 10000 });
});

test('a set LEGO has no instructions for is said in plain words and can be ignored from the queue', async ({ page }) => {
  const job = { id: '20261206100000-aaaaaa', set: 'lego/30699', number: '30699', name: 'Sample Set', exists: true, ignored: false, reason: 'no_instructions', lego_url: '', rebrickable_url: '', state: 'failed', phase: '', done: 0, total: 0, attempts: 1, next_at: 0, error: 'no asset URLs found: set may be retired or the page format changed' };
  await page.route(/api\.php\?action=queue$/, (route) => route.fulfill({ json: { ok: true, running: false, counts: { queued: 0, running: 0, done: 0, failed: 1 }, jobs: [job] } }));
  await page.request.get('/api.php?action=status');
  await page.goto('/status.php');
  const failed = page.locator('.queue-job[data-state="failed"]');
  await expect(failed).toContainText('LEGO has no building instructions online for this set.');
  await expect(failed).not.toContainText('asset URLs');
  await failed.getByRole('button', { name: 'Ignore' }).click();
  await expect.poll(() => readData('sets/lego/30699/set.txt')).toContain('instructions_ignored: ');
  await page.request.post('/api.php?action=unignore', form({ set_id: 'lego/30699' }));
  expect(readData('sets/lego/30699/set.txt')).not.toContain('instructions_ignored');
});

test('ignoring needs advanced mode and a set that exists', async ({ page }) => {
  expect((await page.request.post('/api.php?action=ignore', form({ set_id: 'lego/12345' }))).status()).toBe(404);
  expect((await page.request.post('/api.php?action=ignore', form({ set_id: 'lego/30699' }))).status()).toBe(200);
  expect((await page.request.post('/api.php?action=unignore', form({ set_id: 'lego/30699' }))).status()).toBe(200);
});

test('the buttons call the queue endpoints and survive a failing request', async ({ page }) => {
  const seen = [];
  await page.route(/action=queue_(retry|remove)/, (route) => {
    seen.push(route.request().url().split('action=')[1] + ' ' + route.request().postData());
    return route.abort();
  });
  // measured first, so the page does not reload itself while the test runs (#123)
  await page.request.get('/api.php?action=status');
  await page.goto('/status.php');
  await page.locator('#queue-retry-all').click();
  await page.locator('#queue-clear').click();
  await expect.poll(() => seen.length).toBe(2);
  expect(seen).toEqual(['queue_retry job=all', 'queue_remove job=finished']);
});

test.describe('simple mode', () => {
  test.use({ mode: 'simple' });

  test('adding to the queue is allowed, changing it is not', async ({ page }) => {
    const added = await page.request.post('/api.php?action=download', form({ set_id: '10002', queue: '1' }));
    expect(added.status()).toBe(200);
    await expect.poll(async () => (await queue(page)).counts.done, { timeout: 30000 }).toBe(1);
    for (const action of ['queue_retry', 'queue_remove', 'ignore', 'unignore']) {
      const r = await page.request.post(`/api.php?action=${action}`, form({ job: 'all', set_id: 'lego/30699' }));
      expect(r.status(), action).toBe(403);
      expect((await r.json()).kind).toBe('simple_mode');
    }
  });
});
