// The tags page (#20): every form, button and switch with data-action posts to api.php, and the
// page is loaded again when it worked. Strings come from <script id="tags-i18n">.
(function () {
    'use strict';
    const strings = document.getElementById('tags-i18n');
    if (!strings) return;
    const I18N = JSON.parse(strings.textContent);
    const status = document.getElementById('tags-status');

    function tr(key, ...args) {
        let i = 0;
        return I18N[key].replace(/%[sd]/g, () => String(args[i++]));
    }

    async function send(action, params) {
        let data;
        try {
            const res = await fetch('api.php?action=' + action, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'Accept': 'application/json', 'X-Studstash': '1' },
                body: new URLSearchParams(params).toString(),
            });
            data = await res.json();
        } catch (err) {
            data = { ok: false, error: I18N['status.network_error'].replace('%s', err.message) };
        }
        if (data.ok) {
            window.location.reload();
            return;
        }
        status.textContent = data.error;
        status.className = 'form-status err';
    }

    for (const box of document.querySelectorAll('input[type="checkbox"][data-action]')) {
        box.addEventListener('change', () => send(box.dataset.action, { group: box.dataset.group, mandatory: box.checked ? '1' : '0' }));
    }

    for (const button of document.querySelectorAll('button[data-action]')) {
        button.addEventListener('click', () => {
            const params = { group: button.dataset.group, value: button.dataset.value || '' };
            if (button.dataset.action === 'tag_value_rename') {
                const name = window.prompt(tr('tags.rename_prompt', params.value), params.value);
                if (name === null || name.trim() === '' || name.trim() === params.value) return;
                params.new = name.trim();
            } else if (button.dataset.confirm && !window.confirm(button.dataset.confirm)) {
                return;
            }
            send(button.dataset.action, params);
        });
    }

    for (const form of document.querySelectorAll('form[data-action]')) {
        form.addEventListener('submit', (e) => {
            e.preventDefault();
            const params = Object.fromEntries(new FormData(form));
            if (form.dataset.group) params.group = form.dataset.group;
            send(form.dataset.action, params);
        });
    }
})();
