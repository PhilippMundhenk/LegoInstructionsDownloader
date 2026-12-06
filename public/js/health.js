// The status page: repairs a set (downloads it again) and starts the backfill of existing sets.
// Strings come from <script id="health-i18n">; changes go to api.php with the X-Studstash header.
(function () {
  'use strict';
  const I18N = JSON.parse(document.getElementById('health-i18n').textContent);

  function tr(key, ...args) {
    const s = I18N[key] || key;
    let i = 0;
    return s.replace(/%[sd]/g, () => (i < args.length ? String(args[i++]) : ''));
  }

  async function post(action, body) {
    const res = await fetch('api.php?action=' + action, {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded', Accept: 'application/json', 'X-Studstash': '1' },
      body,
    });
    return res.json();
  }

  for (const button of document.querySelectorAll('.health-repair')) {
    button.addEventListener('click', async () => {
      const id = button.dataset.id;
      const result = button.closest('li').querySelector('.health-result');
      button.disabled = true;
      result.className = 'health-result';
      result.textContent = tr('health.repairing');
      try {
        const data = await post('repair', 'set_id=' + encodeURIComponent(id));
        if (data.ok) {
          result.classList.add('ok');
          result.textContent = tr('health.repaired', id);
          button.hidden = true;
        } else {
          result.classList.add('err');
          result.textContent = tr('health.repair_failed', data.error || '');
          button.disabled = false;
        }
      } catch {
        result.classList.add('err');
        result.textContent = tr('status.network_error');
        button.disabled = false;
      }
    });
  }

  // the download queue (#32): a list that follows the worker while jobs are waiting or running
  const list = document.getElementById('queue-list');
  if (list) {
    const summary = document.getElementById('queue-summary');
    const change = async (action, job) => {
      try {
        await post(action, 'job=' + encodeURIComponent(job));
      } catch {
        // the next look at the queue shows what is true
      }
      load();
    };
    const button = (label, action, job) => {
      const b = document.createElement('button');
      b.type = 'button';
      b.className = 'btn';
      b.textContent = label;
      b.addEventListener('click', () => change(action, job));
      return b;
    };
    const detail = (job) => {
      const parts = [tr('queue.state.' + job.state)];
      if (job.state === 'running') {
        if (job.phase) parts.push(tr('queue.phase.' + job.phase));
        if (job.total > 0) parts.push(tr('queue.files', job.done, job.total));
      }
      if (job.attempts > 0) parts.push(tr('queue.attempt', job.attempts + (job.state === 'queued' ? 1 : 0)));
      if (job.state === 'queued' && job.attempts > 0) parts.push(tr('queue.next_try', new Date(job.next_at * 1000).toLocaleTimeString()));
      if (job.error) parts.push(job.error);
      return parts.join(', ');
    };
    let timer = null;
    const render = (q) => {
      const c = q.counts;
      summary.textContent = q.jobs.length === 0 ? tr('queue.empty') : tr('queue.summary', c.queued, c.running, c.failed);
      list.replaceChildren(...q.jobs.map((job) => {
        const li = document.createElement('li');
        li.className = 'health-problem queue-job';
        li.dataset.id = job.id;
        li.dataset.state = job.state;
        const text = document.createElement('span');
        text.className = 'health-problem-text';
        text.textContent = job.set + ': ' + detail(job);
        li.append(text);
        if (job.state === 'failed') li.append(button(tr('queue.retry'), 'queue_retry', job.id));
        if (job.state !== 'running') li.append(button(tr('queue.remove'), 'queue_remove', job.id));
        return li;
      }));
      window.clearTimeout(timer);
      if (c.queued + c.running > 0) timer = window.setTimeout(load, 2000);
    };
    async function load() {
      try {
        render(await (await fetch('api.php?action=queue', { headers: { Accept: 'application/json' } })).json());
      } catch {
        summary.textContent = tr('status.network_error');
      }
    }
    document.getElementById('queue-retry-all').addEventListener('click', () => change('queue_retry', 'all'));
    document.getElementById('queue-clear').addEventListener('click', () => change('queue_remove', 'finished'));
    load();
  }

  // simple mode shows no status, so no button
  const run = document.getElementById('health-backfill-run');
  const note = document.getElementById('health-backfill-status');
  run?.addEventListener('click', async () => {
    run.disabled = true;
    note.className = 'health-note';
    try {
      const data = await post('backfill', '');
      if (!data.ok) {
        note.classList.add('err');
        note.textContent = tr('health.backfill_failed', data.error || '');
      } else {
        note.classList.add('ok');
        note.textContent = tr(data.started ? 'health.backfill_started' : 'health.backfill_running');
      }
    } catch {
      note.classList.add('err');
      note.textContent = tr('status.network_error');
    }
    run.disabled = false;
  });
  // #123: disk use and problems are measured in the background; the page loads again when done
  const measured = document.getElementById('health-measured');
  if (measured && measured.dataset.measuring === '1') {
    // a measurement that has not begun yet (the process is starting) is given a few more looks
    let looks = 0;
    const poll = async () => {
      looks += 1;
      try {
        const data = await (await fetch('api.php?action=status&measured=1', { headers: { Accept: 'application/json' } })).json();
        if (data.measured !== measured.dataset.measured && !data.measuring) {
          window.location.reload();
        } else if (data.measuring || looks < 4) {
          setTimeout(poll, 1500);
        }
      } catch {
        // the next visit shows what was measured
      }
    };
    setTimeout(poll, 1000);
  }
})();
