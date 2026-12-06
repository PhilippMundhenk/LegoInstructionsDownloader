// 3D models (#42), advanced mode: on the set page, fetch the model from the LDraw OMR or upload an
// .ldr/.mpd file; on ldraw.php, start the download of the parts library or of the OMR list and
// reload the page when it is done. Strings come from <script id="model-i18n">.
(function () {
    'use strict';
    const strings = document.getElementById('model-i18n');
    const block = document.getElementById('set-model');
    const starters = document.querySelectorAll('button[data-ldraw]');
    if (!strings || (!block && starters.length === 0)) return;
    const I18N = JSON.parse(strings.textContent);
    const HEADERS = { Accept: 'application/json', 'X-Studstash': '1' };
    const POLL_MS = 2000;
    const tr = (key, ...args) => {
        let i = 0;
        return I18N[key].replace(/%[sd]/g, () => String(args[i++]));
    };

    /** POSTs to model-api.php and shows the outcome in `status`; resolves to the answer or null. */
    async function post(action, body, status) {
        status.className = 'form-status';
        status.textContent = I18N['model.working'];
        try {
            const res = await fetch('model-api.php?action=' + action, { method: 'POST', headers: HEADERS, body });
            const data = await res.json();
            if (data.ok) return data;
            status.textContent = tr('model.error', data.error);
        } catch (err) {
            status.textContent = tr('status.network_error', err.message);
        }
        status.classList.add('err');
        return null;
    }

    if (block) {
        const status = document.getElementById('set-model-status');
        const id = block.dataset.setId;
        const fetchButton = block.querySelector('button[data-model="omr_fetch"]');
        if (fetchButton) {
            fetchButton.addEventListener('click', async () => {
                fetchButton.disabled = true;
                const form = new FormData();
                form.append('set_id', id);
                if (await post('omr_fetch', form, status)) window.location.reload();
                fetchButton.disabled = false;
            });
        }
        const upload = document.getElementById('model-upload');
        if (upload) {
            upload.addEventListener('submit', async (event) => {
                event.preventDefault();
                const form = new FormData(upload);
                form.append('set_id', id);
                if (await post('upload', form, status)) window.location.reload();
            });
        }
    }

    const pageStatus = document.getElementById('ldraw-status');
    for (const button of starters) {
        button.addEventListener('click', async () => {
            button.disabled = true;
            if (await post(button.dataset.ldraw, new FormData(), pageStatus)) {
                pageStatus.textContent = I18N['model.started'];
                wait();
            } else {
                button.disabled = false;
            }
        });
    }

    /** Asks for the status until no download runs any more, then shows the new state. */
    function wait() {
        setTimeout(async () => {
            try {
                const res = await fetch('model-api.php?action=status', { headers: { Accept: 'application/json' } });
                const data = await res.json();
                if (data.library.running || data.omr.running) {
                    wait();
                    return;
                }
            } catch {
                // the server restarted or the network is gone: show what the page knows now
            }
            window.location.reload();
        }, POLL_MS);
    }
    // a download that was already running when the page was opened
    if (document.querySelector('[data-running="1"]')) wait();
})();
