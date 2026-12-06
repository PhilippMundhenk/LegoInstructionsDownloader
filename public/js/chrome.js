// The chrome every page shares (src/templates/layout.php): the menu in the brand bar with the
// theme and language switches. Loaded on every page before the page's own script.
(function () {
    'use strict';
    const root = document.documentElement;
    const menu = document.getElementById('app-menu');
    const lang = document.getElementById('lang');
    const YEAR = 365 * 24 * 3600;
    const BAR = { light: '#2A6FDB', dark: '#1E1E1E' };

    // The server renders data-theme from the cookie, so a reload shows the right colours at once.
    function applyTheme(theme) {
        root.dataset.theme = theme;
        document.cookie = 'theme=' + theme + '; path=/; max-age=' + YEAR + '; samesite=lax';
        document.querySelector('meta[name="color-scheme"]').content = theme === 'system' ? 'light dark' : theme;
        for (const meta of document.querySelectorAll('meta[name="theme-color"]')) meta.remove();
        const modes = theme === 'system' ? ['light', 'dark'] : [theme];
        for (const mode of modes) {
            const meta = document.createElement('meta');
            meta.name = 'theme-color';
            meta.content = BAR[mode];
            if (theme === 'system') meta.media = '(prefers-color-scheme: ' + mode + ')';
            document.head.appendChild(meta);
        }
    }

    for (const radio of document.querySelectorAll('input[name="theme"]')) {
        radio.addEventListener('change', () => applyTheme(radio.value));
    }

    lang.addEventListener('change', () => lang.form.submit());

    // ---- simple and advanced mode (#14); the server checks it on every change ----
    const I18N = JSON.parse(document.getElementById('i18n').textContent);
    const modeSwitch = document.querySelector('.mode-switch');
    const pinDialog = document.getElementById('pin-dialog');
    const pinForm = document.getElementById('pin-form');
    const pinInput = document.getElementById('pin-input');
    const pinError = document.getElementById('pin-error');
    const current = root.dataset.mode;

    function showMode(mode) {
        modeSwitch.querySelector('input[value="' + mode + '"]').checked = true;
    }

    /** Asks the server to switch; reloads on success, else returns the error key. */
    async function switchMode(mode, pin) {
        let data;
        try {
            const res = await fetch('api.php?action=mode', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'Accept': 'application/json', 'X-Studstash': '1' },
                body: new URLSearchParams({ mode: mode, pin: pin }).toString(),
            });
            data = await res.json();
        } catch (err) {
            return 'mode.failed';
        }
        if (data.ok) {
            window.location.reload();
            return null;
        }
        return data.kind === 'wrong_pin' ? 'pin.wrong' : 'mode.failed';
    }

    function failed(key) {
        const status = document.getElementById('status');
        status.textContent = I18N[key];
        status.className = 'toast err';
        showMode(current);
    }

    for (const radio of modeSwitch.querySelectorAll('input[name="mode"]')) {
        radio.addEventListener('change', async () => {
            if (radio.value === 'advanced' && modeSwitch.dataset.pin === '1') {
                pinInput.value = '';
                pinError.textContent = '';
                pinDialog.showModal();
                pinInput.focus();
                return;
            }
            const error = await switchMode(radio.value, '');
            if (error !== null) failed(error);
        });
    }

    pinForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        const error = await switchMode('advanced', pinInput.value);
        if (error !== null) {
            pinError.textContent = I18N[error];
            pinInput.select();
        }
    });
    document.getElementById('pin-cancel').addEventListener('click', () => pinDialog.close());
    // closed without the right PIN: the switch shows the mode the page is in
    pinDialog.addEventListener('close', () => showMode(current));

    // the menu closes on a click elsewhere and on Escape, with the focus back on its button
    document.addEventListener('click', (e) => {
        if (menu.open && !menu.contains(e.target)) menu.open = false;
    });
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && menu.open) {
            menu.open = false;
            menu.querySelector('summary').focus();
        }
    });
})();
