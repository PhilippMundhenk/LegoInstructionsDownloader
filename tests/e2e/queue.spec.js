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
  await expect(failed).toContainText('lego/99999: failed, attempt 1, no source knows this set');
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
    { id: '20261206100000-aaaaaa', set: 'lego/10001', state: 'running', phase: 'files', done: 2, total: 5, attempts: 0, next_at: 0, error: '' },
    { id: '20261206100001-bbbbbb', set: 'lego/10002', state: 'queued', phase: '', done: 0, total: 0, attempts: 2, next_at: 1796500000, error: 'HTTP 500' },
    { id: '20261206100002-cccccc', set: 'lego/10003', state: 'done', phase: 'storing', done: 3, total: 3, attempts: 1, next_at: 0, error: '' },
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
  await expect(job(page, 'running')).toHaveText(/lego\/10001: downloading, downloading files, 2 of 5 files/);
  await expect(job(page, 'running').locator('button')).toHaveCount(0);
  await expect(job(page, 'queued')).toContainText('lego/10002: waiting, attempt 3, next try');
  await expect(job(page, 'queued')).toContainText('HTTP 500');
  await expect(job(page, 'done').locator('button')).toHaveCount(1);
  await expect.poll(() => calls, { timeout: 10000 }).toBeGreaterThan(1);
  // an answer that never comes is reported
  await page.unroute(/api\.php\?action=queue$/);
  await page.route(/api\.php\?action=queue$/, (route) => route.abort());
  await page.locator('#queue-clear').click();
  await expect(page.locator('#queue-summary')).toContainText('Network error', { timeout: 10000 });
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
    for (const action of ['queue_retry', 'queue_remove']) {
      const r = await page.request.post(`/api.php?action=${action}`, form({ job: 'all' }));
      expect(r.status(), action).toBe(403);
      expect((await r.json()).kind).toBe('simple_mode');
    }
  });
});
