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
