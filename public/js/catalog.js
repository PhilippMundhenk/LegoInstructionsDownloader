// The catalog page: downloads or updates the local catalog and shows its progress.
// Strings come from the JSON in <script id="i18n">; the update goes to api.php with the X-Studstash header.
(function () {
    'use strict';
    const I18N = JSON.parse(document.getElementById('catalog-i18n').textContent);
    const btn = document.getElementById('catalog-refresh');
    const status = document.getElementById('catalog-status');
    const facts = document.getElementById('catalog-facts');
    const number = new Intl.NumberFormat(document.documentElement.lang || 'en');

    function tr(key, ...args) {
        const s = I18N[key] || key;
        let i = 0;
        return s.replace(/%[sd]/g, () => (i < args.length ? String(args[i++]) : ''));
    }

    function show(text, kind) {
        status.textContent = text;
        status.classList.toggle('ok', kind === 'ok');
        status.classList.toggle('err', kind === 'err');
    }

    function fill(s) {
        const set = (field, value) => {
            facts.querySelector('[data-field="' + field + '"]').textContent = value;
        };
        // the time stamp as people read it, like the page itself (Page::when, #157)
        set('downloaded', s.downloaded ? String(s.downloaded).replace(/^(\d{4}-\d{2}-\d{2})T(\d{2}:\d{2}).*$/, '$1 $2') : tr('catalog.never'));
        for (const field of ['sets', 'parts', 'minifigs', 'inventory_parts']) {
            set(field, number.format(s.rows[field]));
        }
    }

    // while the update request runs, the status endpoint tells which step it is at
    let polling = null;
    async function poll() {
        try {
            const s = await (await fetch('api.php?action=catalog', { headers: { Accept: 'application/json' } })).json();
            if (s.running && polling !== null) show(tr('catalog.running', tr('catalog.step.' + s.step)));
        } catch {
            // the next poll or the update's own answer reports the problem
        }
    }

    // simple mode has no update button (#130)
    if (btn !== null) btn.addEventListener('click', async () => {
        btn.disabled = true;
        show(tr('catalog.running', tr('catalog.step.checking')));
        polling = window.setInterval(poll, 1500);
        try {
            const res = await fetch('api.php?action=catalog_refresh', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded', Accept: 'application/json', 'X-Studstash': '1' },
                body: '',
            });
            const data = await res.json();
            if (data.status) fill(data.status);
            if (data.result === 'updated') show(tr('catalog.updated', data.backfill ? data.backfill.filled : 0), 'ok');
            else if (data.result === 'current') show(tr('catalog.current'), 'ok');
            else if (data.result === 'wait') show(data.error, 'err');
            else if (data.result === 'busy') show(tr('catalog.busy'), 'err');
            else show(tr('catalog.failed', data.error || res.status), 'err');
        } catch {
            show(tr('status.network_error'), 'err');
        } finally {
            window.clearInterval(polling);
            polling = null;
            btn.disabled = false;
        }
    });
})();
