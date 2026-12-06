// Missing and lost parts on a set's page (#26): the "Missing" button of a part marks one piece of
// it as missing or, when pressed again, none; the number field next to a marked part says how
// many. Each change posts to parts-api.php?action=missing, then the parts list and the
// "incomplete" note are fetched again and swapped in. Strings come from <script id="set-i18n">.
(function () {
    'use strict';
    if (!document.getElementById('set-parts')) return;
    const I18N = JSON.parse(document.getElementById('set-i18n').textContent);

    function tr(key, ...args) {
        let i = 0;
        return I18N[key].replace(/%[sd]/g, () => String(args[i++]));
    }

    // colours come from data attributes: the page's CSP allows no inline styles
    function paint(root) {
        for (const swatch of root.querySelectorAll('.swatch[data-rgb]')) {
            if (/^[0-9A-Fa-f]{6}$/.test(swatch.dataset.rgb)) swatch.style.backgroundColor = '#' + swatch.dataset.rgb;
        }
    }

    async function refresh() {
        const html = await (await fetch(window.location.href, { headers: { Accept: 'text/html' } })).text();
        const fresh = new DOMParser().parseFromString(html, 'text/html');
        for (const id of ['set-parts', 'set-incomplete']) {
            document.getElementById(id).replaceWith(fresh.getElementById(id));
        }
        const section = document.getElementById('set-parts');
        paint(section);
        bind(section);
    }

    async function save(el, quantity) {
        const section = document.getElementById('set-parts');
        const status = document.getElementById('missing-status');
        const body = new URLSearchParams({
            set_id: section.dataset.id,
            part: el.dataset.part,
            color: el.dataset.color,
            spare: el.dataset.spare,
            kind: el.dataset.kind,
            quantity: String(quantity),
        });
        try {
            const res = await fetch('parts-api.php?action=missing', {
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

    bind(document.getElementById('set-parts'));
})();
