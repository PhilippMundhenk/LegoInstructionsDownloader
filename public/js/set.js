// One set's page: saves the number of copies owned. Strings come from <script id="set-i18n">.
(function () {
    'use strict';
    // colours come from data attributes: the page's CSP allows no inline styles
    for (const swatch of document.querySelectorAll('.swatch[data-rgb]')) {
        if (/^[0-9A-Fa-f]{6}$/.test(swatch.dataset.rgb)) swatch.style.backgroundColor = '#' + swatch.dataset.rgb;
    }

    // back to the page the set was opened from, when it is one of ours (#120)
    const back = document.getElementById('set-back');
    if (back && document.referrer) {
        const from = new URL(document.referrer);
        if (from.origin === window.location.origin && from.pathname !== window.location.pathname) back.href = from.pathname + from.search;
    }

    // the copies form exists in advanced mode only (#14)
    const form = document.getElementById('quantity-form');
    if (!form) return;
    const I18N = JSON.parse(document.getElementById('set-i18n').textContent);
    const input = document.getElementById('quantity');
    const status = document.getElementById('quantity-status');
    const counted = document.getElementById('counted');

    function tr(key, ...args) {
        let i = 0;
        return I18N[key].replace(/%[sd]/g, () => String(args[i++]));
    }


    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        status.className = 'set-status';
        try {
            const res = await fetch('api.php?action=quantity', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded', Accept: 'application/json', 'X-Studstash': '1' },
                body: new URLSearchParams({ set_id: form.dataset.id, quantity: input.value }).toString(),
            });
            const data = await res.json();
            if (data.ok) {
                status.textContent = tr('setpage.saved', data.quantity);
                status.classList.add('ok');
                if (counted) counted.textContent = tr('setpage.counted', data.quantity);
            } else {
                status.textContent = tr('setpage.failed', data.error);
                status.classList.add('err');
            }
        } catch (err) {
            status.textContent = tr('status.network_error', err.message);
            status.classList.add('err');
        }
    });
})();
