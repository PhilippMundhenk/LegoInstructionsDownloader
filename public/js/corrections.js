// Manual part corrections (#47) on the set page and the loose parts page: every form and button
// with data-action posts to parts-api.php; when it worked, the part of the page marked
// data-refresh is fetched again and swapped in. Part number fields suggest parts from the local
// catalog. Strings come from <script id="corrections-i18n">.
(function () {
    'use strict';
    const strings = document.getElementById('corrections-i18n');
    const region = document.querySelector('[data-refresh]');
    if (!strings || !region) return;
    const I18N = JSON.parse(strings.textContent);
    let timer = null;

    function tr(key, ...args) {
        let i = 0;
        return I18N[key].replace(/%[sd]/g, () => String(args[i++]));
    }

    // the server renders the new state; swapping it in keeps the rest of the page as it is
    async function refresh() {
        const root = document.querySelector('[data-refresh]');
        const html = await (await fetch(window.location.href, { headers: { Accept: 'text/html' } })).text();
        const fresh = new DOMParser().parseFromString(html, 'text/html').getElementById(root.id);
        root.replaceWith(fresh);
        bind(fresh);
    }

    async function send(action, body, status) {
        status.textContent = tr('corrections.saving');
        status.className = 'form-status';
        try {
            const res = await fetch('parts-api.php?action=' + action, {
                method: 'POST',
                headers: { Accept: 'application/json', 'X-Studstash': '1' },
                body,
            });
            const data = await res.json();
            if (data.ok) {
                await refresh();
                return;
            }
            status.textContent = tr('corrections.failed', data.error);
        } catch (err) {
            status.textContent = tr('status.network_error', err.message);
        }
        status.classList.add('err');
    }

    function bind(root) {
        for (const form of root.querySelectorAll('form[data-action]')) {
            form.addEventListener('submit', (event) => {
                event.preventDefault();
                send(form.dataset.action, new FormData(form), form.querySelector('.form-status'));
            });
        }
        for (const button of root.querySelectorAll('button[data-action]')) {
            button.addEventListener('click', () => {
                if (button.dataset.confirm && !window.confirm(button.dataset.confirm)) return;
                const body = new FormData();
                for (const [key, value] of Object.entries(button.dataset)) {
                    if (key !== 'action' && key !== 'confirm') body.append(key === 'setId' ? 'set_id' : key, value);
                }
                send(button.dataset.action, body, root.querySelector('#corrections-status'));
            });
        }
        for (const box of root.querySelectorAll('input[type="checkbox"][data-action]')) {
            box.addEventListener('change', () => {
                const body = new FormData();
                body.append('set_id', box.dataset.setId);
                body.append('count', box.checked ? '1' : '0');
                send(box.dataset.action, body, root.querySelector('#corrections-status'));
            });
        }
        const list = root.querySelector('#part-suggestions');
        for (const input of root.querySelectorAll('input[list="part-suggestions"]')) {
            input.addEventListener('input', () => {
                window.clearTimeout(timer);
                timer = window.setTimeout(async () => {
                    const q = input.value.trim();
                    if (q.length < 2) return;
                    const data = await (await fetch('parts-api.php?action=search&q=' + encodeURIComponent(q))).json();
                    list.replaceChildren(...data.parts.map((p) => {
                        const option = document.createElement('option');
                        option.value = p.part_num;
                        option.label = p.name;
                        return option;
                    }));
                }, 250);
            });
        }
    }

    bind(region);
})();
