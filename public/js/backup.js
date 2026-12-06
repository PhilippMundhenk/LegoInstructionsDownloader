// Restore of a backup (#34), advanced mode only: the zip is sent to the server first to be checked
// (nothing is written), the page shows what would change, and only a second click writes it. Files
// that differ from the backup are only replaced after an explicit confirmation. Strings come from
// <script id="backup-i18n">.
(function () {
    'use strict';
    const form = document.getElementById('restore-form');
    if (!form) return;
    const I18N = JSON.parse(document.getElementById('backup-i18n').textContent);
    const fileInput = document.getElementById('backup-file');
    const result = document.getElementById('backup-result');
    const changed = document.getElementById('backup-changed');
    const restoreNew = document.getElementById('backup-restore-new');
    const restoreAll = document.getElementById('backup-restore-all');
    const SHOWN = 20;
    let checked = null;

    function tr(key, ...args) {
        let i = 0;
        return I18N[key].replace(/%[sd]/g, () => String(args[i++]));
    }

    function say(text, ok) {
        result.textContent = text;
        result.className = 'backup-result ' + (ok ? 'ok' : 'err');
    }

    function reset() {
        checked = null;
        changed.hidden = true;
        changed.replaceChildren();
        restoreNew.hidden = true;
        restoreAll.hidden = true;
    }

    async function send(apply, overwrite) {
        const body = new FormData();
        body.append('archive', fileInput.files[0]);
        body.append('apply', apply ? '1' : '0');
        body.append('overwrite', overwrite ? '1' : '0');
        try {
            const res = await fetch('backup-api.php?action=restore', { method: 'POST', headers: { 'X-Studstash': '1', Accept: 'application/json' }, body });
            return await res.json();
        } catch (err) {
            return { ok: false, error: tr('status.network_error', err.message) };
        }
    }

    function setBusy(busy) {
        for (const button of [document.getElementById('backup-check'), restoreNew, restoreAll]) button.disabled = busy;
    }

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        reset();
        if (fileInput.files.length === 0) {
            say(tr('backup.no_file'), false);
            return;
        }
        say(tr('backup.checking'), true);
        setBusy(true);
        const data = await send(false, false);
        setBusy(false);
        if (!data.ok) {
            say(tr('backup.failed', data.error), false);
            return;
        }
        checked = data;
        const differ = data.conflicts.length;
        if (data.new.length === 0 && differ === 0) {
            say(tr('backup.nothing'), true);
            return;
        }
        say(tr('backup.summary', data.new.length, data.same.length, differ), true);
        if (differ > 0) {
            changed.hidden = false;
            for (const name of data.conflicts.slice(0, SHOWN)) {
                const item = document.createElement('li');
                item.textContent = name;
                changed.appendChild(item);
            }
            if (differ > SHOWN) {
                const more = document.createElement('li');
                more.textContent = tr('backup.more', differ - SHOWN);
                changed.appendChild(more);
            }
        }
        restoreNew.hidden = data.new.length === 0;
        restoreAll.hidden = differ === 0;
        restoreAll.textContent = tr('backup.restore_all', differ);
    });

    async function apply(overwrite) {
        setBusy(true);
        const data = await send(true, overwrite);
        setBusy(false);
        reset();
        say(data.ok ? tr('backup.result', data.written, data.skipped) : tr('backup.failed', data.error), data.ok);
    }

    restoreNew.addEventListener('click', () => apply(false));
    restoreAll.addEventListener('click', () => {
        if (checked && window.confirm(tr('backup.confirm_replace', checked.conflicts.length))) apply(true);
    });
})();
