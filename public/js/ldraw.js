// 3D models (#42, #203). On the set page: "Open in Studbench" links get the address of the model file
// (only there when Studbench is connected), and in advanced mode .mpd/.ldr files are imported by
// choosing them or dropping them on the block, one request per file. On ldraw.php: start the
// download of the parts library and reload the page when it is done. Nothing here fetches from the
// LDraw OMR: the user downloads the file there. Strings come from <script id="model-i18n">.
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

    /** POSTs to model-api.php and shows a failure in `status`; resolves to the answer or null. */
    async function post(action, body, status, prefix = '') {
        try {
            const res = await fetch('model-api.php?action=' + action, { method: 'POST', headers: HEADERS, body });
            const data = await res.json();
            if (data.ok) return data;
            status.textContent = prefix + tr('model.error', data.error);
        } catch (err) {
            status.textContent = prefix + tr('status.network_error', err.message);
        }
        status.classList.add('err');
        return null;
    }

    if (block) {
        // Studbench opens the model from this address (#203); a plain http address works as well
        for (const link of block.querySelectorAll('a[data-studbench]')) {
            const file = new URL(link.dataset.file, window.location.href).href;
            link.href = link.dataset.studbench + '/?open=' + encodeURIComponent(file);
        }
        const status = document.getElementById('set-model-status');
        const upload = document.getElementById('model-upload');
        const id = block.dataset.setId;

        /** Imports the files one after the other; reloads when at least one was added and none failed. */
        async function importFiles(files) {
            if (files.length === 0) return;
            status.className = 'form-status';
            status.textContent = I18N['model.working'];
            let added = 0;
            let failed = 0;
            for (const file of files) {
                const form = new FormData();
                form.append('set_id', id);
                form.append('model', file, file.name);
                if (await post('upload', form, status, files.length > 1 ? file.name + ': ' : '')) {
                    added++;
                } else {
                    failed++;
                }
            }
            if (failed === 0) {
                window.location.reload();
            } else if (added > 0) {
                status.textContent += ' ' + tr('model.added', added);
            }
        }

        if (upload) {
            upload.addEventListener('submit', (event) => {
                event.preventDefault();
                importFiles([...upload.elements.model.files]);
            });
            // dropping files anywhere on the 3D block imports them
            block.addEventListener('dragover', (event) => {
                event.preventDefault();
                block.classList.add('model-drop');
            });
            block.addEventListener('dragleave', (event) => {
                if (!block.contains(event.relatedTarget)) block.classList.remove('model-drop');
            });
            block.addEventListener('drop', (event) => {
                event.preventDefault();
                block.classList.remove('model-drop');
                importFiles([...event.dataTransfer.files]);
            });
        }
    }

    const pageStatus = document.getElementById('ldraw-status');
    for (const button of starters) {
        button.addEventListener('click', async () => {
            button.disabled = true;
            pageStatus.className = 'form-status';
            pageStatus.textContent = I18N['model.working'];
            if (await post(button.dataset.ldraw, new FormData(), pageStatus)) {
                pageStatus.textContent = I18N['model.started'];
                wait();
            } else {
                button.disabled = false;
            }
        });
    }

    /** Asks for the status until the download does not run any more, then shows the new state. */
    function wait() {
        setTimeout(async () => {
            try {
                const res = await fetch('model-api.php?action=status', { headers: { Accept: 'application/json' } });
                const data = await res.json();
                if (data.library.running) {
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
