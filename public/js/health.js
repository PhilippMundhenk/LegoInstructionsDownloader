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
})();
