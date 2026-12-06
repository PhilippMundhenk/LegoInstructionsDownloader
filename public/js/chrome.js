// The chrome every page shares (src/templates/layout.php): the side drawer with every page and the
// mode, theme and language switches (#125), and the bar's navigation, which never wraps. Loaded on
// every page before the page's own script.
(function () {
    'use strict';
    const root = document.documentElement;
    const drawer = document.getElementById('drawer');
    const menuOpen = document.getElementById('menu-open');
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

    // ---- the drawer: a modal dialog, so the focus stays in it and Escape closes it ----
    menuOpen.addEventListener('click', () => {
        drawer.showModal();
        menuOpen.setAttribute('aria-expanded', 'true');
        (drawer.querySelector('[aria-current="page"]') || drawer.querySelector('a')).focus();
    });
    document.getElementById('menu-close').addEventListener('click', () => drawer.close());
    // a click on the backdrop (outside the panel) closes it too
    drawer.addEventListener('click', (e) => {
        if (e.target === drawer) drawer.close();
    });
    drawer.addEventListener('close', () => {
        menuOpen.setAttribute('aria-expanded', 'false');
        menuOpen.focus();
    });

    // ---- the bar's navigation never wraps: what does not fit is left to the drawer ----
    const nav = document.querySelector('.nav ul');
    function fitNav() {
        const items = Array.from(nav.children);
        for (const li of items) li.hidden = false;
        const right = nav.getBoundingClientRect().right;
        // from the first item that does not fit, the rest is hidden, so the order stays
        let cut = false;
        for (const li of items) {
            if (!cut && li.getBoundingClientRect().right > right + 1) cut = true;
            li.hidden = cut;
        }
    }
    fitNav();
    window.addEventListener('resize', fitNav);
})();
