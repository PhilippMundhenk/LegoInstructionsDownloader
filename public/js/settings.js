// The settings page (#90): a changed field is saved at once through settings-api.php; the admin PIN
// has its own form. Strings come from <script id="settings-i18n">.
(function () {
    'use strict';
    const strings = document.getElementById('settings-i18n');
    if (!strings) return;
    const I18N = JSON.parse(strings.textContent);

    async function send(action, params) {
        try {
            const res = await fetch('settings-api.php?action=' + action, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'Accept': 'application/json', 'X-Studstash': '1' },
                body: new URLSearchParams(params).toString(),
            });
            return await res.json();
        } catch (err) {
            return { ok: false, error: I18N['status.network_error'].replace('%s', err.message) };
        }
    }

    for (const input of document.querySelectorAll('input[data-key]:not([readonly]):not([disabled])')) {
        input.addEventListener('change', async () => {
            const status = input.parentElement.querySelector('.form-status');
            const value = input.type === 'checkbox' ? (input.checked ? '1' : '0') : input.value;
            const data = await send('set', { section: input.dataset.section, key: input.dataset.key, value: value });
            status.textContent = data.ok ? I18N['settings.saved'] : data.error;
            status.className = 'form-status ' + (data.ok ? 'ok' : 'err');
            if (data.ok && input.type !== 'checkbox') input.value = String(data.value);
            // a secret is not sent back: the field empties, the hint names its last four characters (#144)
            if (data.ok && 'tail' in data) document.getElementById(input.id + '-saved').textContent = data.tail ? I18N['settings.key_saved'].replace('%s', data.tail) : I18N['settings.key_none'];
        });
    }

    const pinForm = document.getElementById('pin-change');
    if (pinForm) {
        pinForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const data = await send('pin', Object.fromEntries(new FormData(pinForm)));
            if (data.ok) {
                window.location.reload();
                return;
            }
            const status = document.getElementById('pin-status');
            const keys = { wrong_pin: 'pin.wrong', pin_format: 'settings.pin_format' };
            status.textContent = keys[data.kind] ? I18N[keys[data.kind]] : data.error;
            status.className = 'form-status err';
        });
    }
})();
