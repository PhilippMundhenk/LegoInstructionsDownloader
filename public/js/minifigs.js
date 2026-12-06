// The minifigures page (#31): filters by text and source, and marks figures as lost. A figure from
// a set is lost through the set's missing parts (parts-api.php?action=missing, #26), a loose one
// through action=fig_lost; the list is then fetched again and swapped in. Strings come from
// <script id="minifigs-i18n">.
(function () {
    'use strict';
    if (!document.getElementById('minifigs-list')) return;
    const I18N = JSON.parse(document.getElementById('minifigs-i18n').textContent);
    const search = document.getElementById('minifigs-search');
    const source = document.getElementById('minifigs-source');
    const status = document.getElementById('minifigs-status');

    function tr(key, ...args) {
        let i = 0;
        return I18N[key].replace(/%[sd]/g, () => String(args[i++]));
    }

    function apply() {
        const q = window.StudstashMatch.words(search.value);
        let shown = 0;
        for (const row of document.querySelectorAll('#minifigs-list .fig-row')) {
            const visible = window.StudstashMatch.matches(row.dataset.search, q)
                && (source.value === '' || row.dataset.source === source.value || (source.value === 'lost' && row.dataset.lost === '1'));
            row.hidden = !visible;
            if (visible) shown += 1;
        }
        document.getElementById('minifigs-none').hidden = shown > 0;
    }

    async function refresh() {
        const html = await (await fetch(window.location.href, { headers: { Accept: 'text/html' } })).text();
        const fresh = new DOMParser().parseFromString(html, 'text/html').getElementById('minifigs-region');
        document.getElementById('minifigs-region').replaceWith(fresh);
        bind(fresh);
        apply();
    }

    async function save(el, quantity) {
        const body = new URLSearchParams({ quantity: String(quantity) });
        for (const [key, value] of Object.entries(el.dataset)) {
            // data-set-id arrives as setId: the server wants set_id
            if (key !== 'action') body.append(key.replace(/[A-Z]/g, (c) => '_' + c.toLowerCase()), value);
        }
        status.className = 'form-status';
        status.textContent = '';
        try {
            const res = await fetch('parts-api.php?action=' + el.dataset.action, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded', Accept: 'application/json', 'X-Studstash': '1' },
                body: body.toString(),
            });
            const data = await res.json();
            if (data.ok) {
                await refresh();
                return;
            }
            status.textContent = tr('missing.failed', data.error);
        } catch (err) {
            status.textContent = tr('status.network_error', err.message);
        }
        status.classList.add('err');
    }

    function bind(root) {
        for (const button of root.querySelectorAll('.missing-toggle')) {
            button.addEventListener('click', () => save(button, button.getAttribute('aria-pressed') === 'true' ? 0 : 1));
        }
        for (const input of root.querySelectorAll('.missing-count input')) {
            input.addEventListener('change', () => save(input, input.value));
        }
    }

    search.addEventListener('input', apply);
    source.addEventListener('change', apply);
    bind(document.getElementById('minifigs-region'));
})();
