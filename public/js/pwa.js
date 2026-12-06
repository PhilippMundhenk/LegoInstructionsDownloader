// Installable app and offline use (#33): registers the service worker (sw.js) and says when the
// network is away or the app was updated. The worker only exists on HTTPS and on localhost; on a
// plain http address of the home network the page works as before, without it.
(function () {
    'use strict';
    const I18N = JSON.parse(document.getElementById('i18n').textContent);
    const status = document.getElementById('status');

    function notice(text, ok) {
        status.className = 'toast ' + (ok ? 'ok' : 'err');
        status.textContent = text;
    }

    window.addEventListener('offline', () => notice(I18N['pwa.offline'], false));
    window.addEventListener('online', () => {
        if (status.textContent === I18N['pwa.offline']) notice('', true);
    });
    if (!navigator.onLine) notice(I18N['pwa.offline'], false);

    if (!('serviceWorker' in navigator)) return;
    // the version in the address makes the browser install a new worker with every release
    const version = document.querySelector('meta[name="app-version"]').content;
    const hadWorker = Boolean(navigator.serviceWorker.controller);
    navigator.serviceWorker.addEventListener('controllerchange', () => {
        if (hadWorker) notice(I18N['pwa.updated'], true);
    });
    navigator.serviceWorker.register('sw.js?v=' + encodeURIComponent(version), { updateViaCache: 'none' }).catch(() => {});
})();
