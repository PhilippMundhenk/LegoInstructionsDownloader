// Import of a set list (#28), advanced mode: the list is sent to the server to be read (nothing is
// written), the page shows what is new, owned or ambiguous, and a second click puts the chosen sets
// in the download queue. Strings come from <script id="import-i18n">.
(function () {
    'use strict';
    const form = document.getElementById('import-form');
    if (!form) return;
    const I18N = JSON.parse(document.getElementById('import-i18n').textContent);
    const fileInput = document.getElementById('import-file');
    const textInput = document.getElementById('import-text');
    const formatInput = document.getElementById('import-format');
    const result = document.getElementById('import-result');
    const list = document.getElementById('import-list');
    const rows = document.getElementById('import-rows');
    const applyButton = document.getElementById('import-apply');
    const queueLink = document.getElementById('import-queue-link');
    const previewButton = document.getElementById('import-preview');
    let boxes = [];

    function tr(key, ...args) {
        let i = 0;
        return I18N[key].replace(/%[sd]/g, () => String(args[i++]));
    }

    function say(text, ok) {
        result.textContent = text;
        result.className = 'import-result ' + (ok ? 'ok' : 'err');
    }

    function reset() {
        boxes = [];
        rows.replaceChildren();
        list.hidden = true;
        applyButton.hidden = true;
        queueLink.hidden = true;
    }

    async function send(action, body) {
        try {
            const res = await fetch('import-api.php?action=' + action, { method: 'POST', headers: { 'X-Studstash': '1', Accept: 'application/json' }, body });
            return await res.json();
        } catch (err) {
            return { ok: false, error: tr('status.network_error', err.message) };
        }
    }

    function updateApply() {
        const n = boxes.filter((b) => b.checked).length;
        applyButton.textContent = tr('import.apply', n);
        applyButton.disabled = n === 0;
    }

    function cell(text) {
        const td = document.createElement('td');
        td.textContent = text;
        return td;
    }

    function render(data) {
        for (const item of data.items) {
            const tr1 = document.createElement('tr');
            const pick = document.createElement('td');
            const box = document.createElement('input');
            box.type = 'checkbox';
            box.checked = item.status === 'new';
            box.disabled = item.status !== 'new';
            box.value = item.id + ':' + item.quantity;
            box.setAttribute('aria-label', tr('import.pick') + ' ' + item.number);
            box.addEventListener('change', updateApply);
            pick.append(box);
            tr1.append(pick, cell(item.number), cell(item.name), cell(item.quantity > 1 ? '×' + item.quantity : ''), cell(tr('import.status.' + item.status)));
            tr1.className = 'import-row import-' + item.status;
            rows.append(tr1);
            boxes.push(box);
        }
        list.hidden = false;
        if (data.counts.new > 0) {
            applyButton.hidden = false;
            updateApply();
        }
    }

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        reset();
        const body = new FormData();
        if (fileInput.files.length > 0) body.append('file', fileInput.files[0]);
        else if (textInput.value.trim() !== '') body.append('text', textInput.value);
        else {
            say(tr('import.no_input'), false);
            return;
        }
        body.append('format', formatInput.value);
        say(tr('import.checking'), true);
        previewButton.disabled = true;
        const data = await send('preview', body);
        previewButton.disabled = false;
        if (!data.ok) {
            say(tr('import.failed', data.error), false);
            return;
        }
        const c = data.counts;
        let text = data.items.length === 0 ? tr('import.nothing') : tr('import.summary', data.items.length, c.new, c.owned, c.choose);
        if (data.skipped > 0) text += ' ' + tr('import.skipped', data.skipped);
        if (data.bad.length > 0) text += ' ' + tr('import.bad', data.bad.join(', '));
        say(text, true);
        render(data);
    });

    applyButton.addEventListener('click', async () => {
        const body = new FormData();
        for (const box of boxes) if (box.checked) body.append('items[]', box.value);
        applyButton.disabled = true;
        const data = await send('apply', body);
        if (!data.ok) {
            say(tr('import.apply_failed', data.error), false);
            applyButton.disabled = false;
            return;
        }
        let text = tr('import.queued', data.queued);
        if (data.already_queued > 0) text += ' ' + tr('import.queued_more', data.already_queued);
        say(text, true);
        applyButton.hidden = true;
        queueLink.hidden = false;
        for (const box of boxes) if (box.checked) box.disabled = true;
    });
})();
