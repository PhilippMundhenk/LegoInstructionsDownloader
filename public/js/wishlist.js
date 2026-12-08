// The wishlist (#27): adds a wanted set, "got it" (downloads the set through the queue and takes it
// off the list) and remove (advanced mode), and follows a download that is running.
// Strings come from <script id="wishlist-i18n">.
(function () {
    'use strict';
    const form = document.getElementById('wish-form');
    if (!form) return;
    const I18N = JSON.parse(document.getElementById('wishlist-i18n').textContent);
    const message = document.getElementById('wish-message');
    const number = document.getElementById('wish-number');
    const page = document.querySelector('.wish-page');
    const list = page.dataset.list;

    function tr(key, ...args) {
        let i = 0;
        return I18N[key].replace(/%[sd]/g, () => String(args[i++]));
    }

    function say(text, ok) {
        message.textContent = text;
        message.className = 'wish-message ' + (ok ? 'ok' : 'err');
    }

    async function post(action, fields) {
        try {
            const res = await fetch('wishlist-api.php?action=' + action, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded', Accept: 'application/json', 'X-Studstash': '1' },
                body: new URLSearchParams(fields).toString(),
            });
            return await res.json();
        } catch (err) {
            return { ok: false, error: tr('status.network_error', err.message) };
        }
    }

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (number.value.trim() === '') {
            say(tr('wishlist.no_number'), false);
            return;
        }
        say(tr('wishlist.adding'), true);
        const data = await post('add', { list, set_id: number.value, name: document.getElementById('wish-name').value, note: document.getElementById('wish-note').value });
        if (!data.ok) {
            say(tr('wishlist.failed', data.error), false);
            return;
        }
        window.location.reload();
    });

    for (const button of document.querySelectorAll('.wish-got, .wish-remove')) {
        button.addEventListener('click', async () => {
            const removing = button.classList.contains('wish-remove');
            if (removing && !window.confirm(tr('wishlist.confirm_remove', button.dataset.id))) return;
            button.disabled = true;
            say(tr('wishlist.working'), true);
            const data = await post(removing ? 'remove' : 'got', { list, set_id: button.dataset.id });
            if (!data.ok) {
                say(tr('wishlist.failed', data.error), false);
                button.disabled = false;
                return;
            }
            window.location.reload();
        });
    }

    // lists: a new one (every mode), rename and delete (advanced mode)
    document.getElementById('wish-list-form').addEventListener('submit', async (event) => {
        event.preventDefault();
        const name = document.getElementById('wish-list-name').value.trim();
        if (name === '') {
            say(tr('wishlist.no_name'), false);
            return;
        }
        const data = await post('create', { name });
        if (!data.ok) {
            say(tr('wishlist.failed', data.error), false);
            return;
        }
        window.location.href = 'wishlist.php?list=' + encodeURIComponent(data.list);
    });

    const rename = document.getElementById('wish-list-rename');
    if (rename) {
        rename.addEventListener('click', async () => {
            const name = window.prompt(tr('wishlist.rename_prompt'), page.dataset.label);
            if (name === null) return;
            const data = await post('rename', { list, name });
            if (!data.ok) {
                say(tr('wishlist.failed', data.error), false);
                return;
            }
            window.location.reload();
        });
    }

    const del = document.getElementById('wish-list-delete');
    if (del) {
        del.addEventListener('click', async () => {
            if (!window.confirm(tr('wishlist.confirm_delete_list', page.dataset.label, del.dataset.count))) return;
            const data = await post('delete_list', { list });
            if (!data.ok) {
                say(tr('wishlist.failed', data.error), false);
                return;
            }
            window.location.href = 'wishlist.php';
        });
    }

    const print = document.getElementById('wish-print');
    if (print) print.addEventListener('click', () => window.print());

    // a download of a wanted set runs: look again until it is in the collection
    if (document.querySelector('.wish-page[data-busy]')) window.setTimeout(() => window.location.reload(), 4000);
})();
