// Labels for bins and set boxes (#35), advanced mode, only when labels are switched on: a button
// opens a dialog with the label drawn in black and white at the height of the printer's tape (from
// the Labeler's status), *Print* sends it through label-api.php to the Labeler, and the PDF sheet
// works without a printer. Strings come from <script id="labels-i18n">.
(function () {
    'use strict';
    const dialog = document.getElementById('label-dialog');
    if (!dialog) return;
    const I18N = JSON.parse(document.getElementById('labels-i18n').textContent);
    const $ = (id) => document.getElementById(id);
    const preview = $('label-preview');
    const status = $('label-status');
    const printButton = $('label-print');
    const copies = $('label-copies');
    // the height of a label without a printer: 12 mm at 180 dpi, like the smallest common tape
    const DEFAULT_PX = 76;
    let printer = null;
    let png = '';

    const say = (text, error = false) => {
        status.textContent = text;
        status.className = 'form-status' + (error ? ' err' : '');
    };
    const tr = (key, ...args) => {
        let i = 0;
        return I18N[key].replace(/%[sd]/g, () => String(args[i++]));
    };

    function loadImage(src) {
        return new Promise((resolve) => {
            if (!src) {
                resolve(null);
                return;
            }
            const img = new Image();
            img.onload = () => resolve(img);
            img.onerror = () => resolve(null);
            img.src = src;
        });
    }

    /** The label as a black-and-white PNG (data: URL), `height` pixels high. */
    async function draw(label, height) {
        const img = await loadImage(label.image);
        const canvas = document.createElement('canvas');
        const ctx = canvas.getContext('2d');
        const pad = Math.round(height * 0.08);
        const titleSize = Math.round(height * (label.lines.length > 1 ? 0.34 : 0.45));
        const lineSize = Math.max(8, Math.round((height - 2 * pad - titleSize) / Math.max(1, label.lines.length) * 0.9));
        const font = (size, bold) => `${bold ? 'bold ' : ''}${size}px sans-serif`;
        ctx.font = font(titleSize, true);
        let width = ctx.measureText(label.title).width;
        ctx.font = font(lineSize, false);
        for (const line of label.lines) width = Math.max(width, ctx.measureText(line).width);
        const picture = img ? height - 2 * pad : 0;
        canvas.width = Math.ceil(pad * 3 + picture + width);
        canvas.height = height;
        ctx.fillStyle = '#fff';
        ctx.fillRect(0, 0, canvas.width, canvas.height);
        if (img) ctx.drawImage(img, pad, pad, picture, picture);
        const x = picture > 0 ? pad * 2 + picture : pad;
        ctx.fillStyle = '#000';
        ctx.textBaseline = 'top';
        ctx.font = font(titleSize, true);
        ctx.fillText(label.title, x, pad);
        ctx.font = font(lineSize, false);
        label.lines.forEach((line, i) => ctx.fillText(line, x, pad + titleSize + i * lineSize));
        // the printers print black or nothing: every pixel becomes one or the other
        const pixels = ctx.getImageData(0, 0, canvas.width, canvas.height);
        const d = pixels.data;
        for (let i = 0; i < d.length; i += 4) {
            const v = d[i] * 0.3 + d[i + 1] * 0.59 + d[i + 2] * 0.11 < 150 ? 0 : 255;
            d[i] = d[i + 1] = d[i + 2] = v;
            d[i + 3] = 255;
        }
        ctx.putImageData(pixels, 0, 0);
        return canvas.toDataURL('image/png');
    }

    async function open(kind, value) {
        preview.hidden = true;
        printButton.hidden = true;
        $('label-copies-field').hidden = true;
        say(I18N['labels.loading']);
        $('label-pdf').href = 'label-api.php?action=sheet&' + (kind === 'bin' ? 'bins=' : 'sets=') + encodeURIComponent(value);
        if (!dialog.open) dialog.showModal();
        try {
            const query = new URLSearchParams({ action: 'label', [kind]: value });
            const [answer, state] = await Promise.all([
                fetch('label-api.php?' + query).then((r) => r.json()),
                printer ? Promise.resolve(printer) : fetch('label-api.php?action=status').then((r) => r.json()),
            ]);
            printer = state;
            if (!answer.ok) {
                say(tr('labels.failed', answer.error), true);
                return;
            }
            const ready = printer.can_print && printer.printer.ready && printer.printer.tape_px > 0;
            png = await draw(answer.label, ready ? printer.printer.tape_px : DEFAULT_PX);
            preview.src = png;
            preview.hidden = false;
            if (!printer.can_print) {
                say(I18N['labels.no_printer']);
            } else if (!ready) {
                say(tr('labels.not_ready', printer.printer.message), true);
            } else {
                say('');
                printButton.hidden = false;
                $('label-copies-field').hidden = false;
            }
        } catch (err) {
            say(tr('status.network_error', err.message), true);
        }
    }

    document.addEventListener('click', (event) => {
        const button = event.target.closest('[data-label-kind]');
        if (button) open(button.dataset.labelKind, button.dataset.labelValue);
    });
    $('label-close').addEventListener('click', () => dialog.close());
    printButton.addEventListener('click', async () => {
        printButton.disabled = true;
        try {
            const res = await fetch('label-api.php?action=print', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded', Accept: 'application/json', 'X-Studstash': '1' },
                body: new URLSearchParams({ png, copies: copies.value }).toString(),
            });
            const data = await res.json();
            if (data.ok) say(tr('labels.printed', copies.value));
            else say(tr('labels.failed', data.error), true);
        } catch (err) {
            say(tr('status.network_error', err.message), true);
        }
        printButton.disabled = false;
    });
})();
