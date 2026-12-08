// Part suggestions from a loose minifigure's photo (#142, docs/adr/0007-photo-part-suggestions.md).
// Opening "Suggest parts from photo" shows the photo with one box per region (hair or headgear,
// head, torso, legs, accessory), placed by the proportions of a minifigure inside the figure's
// outline; the boxes can be moved and resized with a pointer or the keyboard. Nothing is sent before
// "Send": then each chosen region is cut out here (at most 512 px, JPEG) and posted to
// parts-api.php?action=photo_suggest, one after the other. One tap on Add puts a suggestion on the
// figure's parts list (action=fig_part_add). Strings come from <script id="photo-parts-i18n">.
(function () {
    'use strict';
    const source = document.getElementById('photo-parts-i18n');
    if (!source) return;
    const I18N = JSON.parse(source.textContent);
    const REGIONS = ['hair', 'head', 'torso', 'legs', 'accessory'];
    const MAX = 512;
    const STEP = 0.01;

    function tr(key, ...args) {
        let i = 0;
        return I18N[key].replace(/%[sd]/g, () => String(args[i++]));
    }

    function el(tag, className, text) {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined) node.textContent = text;
        return node;
    }

    const clamp = (v, lo, hi) => Math.min(hi, Math.max(lo, v));

    /** The figure's outline: the pixels that differ from the colour of the photo's corners. */
    function outline(img) {
        const scale = Math.min(1, 200 / Math.max(img.naturalWidth, img.naturalHeight));
        const w = Math.max(1, Math.round(img.naturalWidth * scale));
        const h = Math.max(1, Math.round(img.naturalHeight * scale));
        const canvas = Object.assign(document.createElement('canvas'), { width: w, height: h });
        const ctx = canvas.getContext('2d', { willReadFrequently: true });
        ctx.drawImage(img, 0, 0, w, h);
        const d = ctx.getImageData(0, 0, w, h).data;
        const at = (x, y) => (y * w + x) * 4;
        const bg = [0, 1, 2].map((c) => (d[at(0, 0) + c] + d[at(w - 1, 0) + c] + d[at(0, h - 1) + c] + d[at(w - 1, h - 1) + c]) / 4);
        let x0 = w, y0 = h, x1 = -1, y1 = -1;
        for (let y = 0; y < h; y += 1) {
            for (let x = 0; x < w; x += 1) {
                const i = at(x, y);
                if (Math.abs(d[i] - bg[0]) + Math.abs(d[i + 1] - bg[1]) + Math.abs(d[i + 2] - bg[2]) > 60) {
                    x0 = Math.min(x0, x); x1 = Math.max(x1, x); y0 = Math.min(y0, y); y1 = Math.max(y1, y);
                }
            }
        }
        // nothing stands out (a plain picture, or the figure fills it): the whole photo
        if (x1 - x0 < w / 10 || y1 - y0 < h / 10) return { x: 0, y: 0, w: 1, h: 1 };
        return { x: x0 / w, y: y0 / h, w: (x1 - x0 + 1) / w, h: (y1 - y0 + 1) / h };
    }

    /** The regions inside the outline, by the proportions of a minifigure (tried on catalog photos, #142). */
    function autoBoxes(img) {
        const f = outline(img);
        const part = (x0, y0, x1, y1) => {
            const x = clamp(f.x + x0 * f.w, 0, 0.95);
            const y = clamp(f.y + y0 * f.h, 0, 0.95);
            return { x, y, w: clamp((x1 - x0) * f.w, 0.05, 1 - x), h: clamp((y1 - y0) * f.h, 0.05, 1 - y) };
        };
        return {
            hair: part(0.22, 0, 0.78, 0.24),
            head: part(0.3, 0.1, 0.7, 0.36),
            torso: part(0, 0.33, 1, 0.66),
            legs: part(0.18, 0.62, 0.82, 1),
            accessory: part(0.7, 0.35, 1, 0.75),
        };
    }

    function setup(details) {
        const article = details.closest('.loose-fig');
        const stage = details.querySelector('.photo-parts-stage');
        const status = details.querySelector('.form-status');
        const results = details.querySelector('.photo-parts-results');
        const send = details.querySelector('[data-photo-send]');
        const img = new Image();
        img.alt = '';
        const boxes = {};
        let state = {};
        let shown = false;

        function place(region) {
            const b = state[region];
            Object.assign(boxes[region].style, { left: b.x * 100 + '%', top: b.y * 100 + '%', width: b.w * 100 + '%', height: b.h * 100 + '%' });
        }

        function chosen() {
            return [...details.querySelectorAll('input[name="region"]:checked')].map((c) => c.value);
        }

        function visibility() {
            const on = chosen();
            for (const region of REGIONS) boxes[region].hidden = !on.includes(region);
        }

        function change(region, dx, dy, resize) {
            const b = state[region];
            if (resize) {
                b.w = clamp(b.w + dx, 0.05, 1 - b.x);
                b.h = clamp(b.h + dy, 0.05, 1 - b.y);
            } else {
                b.x = clamp(b.x + dx, 0, 1 - b.w);
                b.y = clamp(b.y + dy, 0, 1 - b.h);
            }
            place(region);
        }

        function box(region) {
            const node = el('div', 'photo-box');
            node.tabIndex = 0;
            node.dataset.region = region;
            node.setAttribute('role', 'group');
            node.setAttribute('aria-label', tr('photoparts.box', tr('photoparts.region.' + region)));
            node.append(el('span', 'photo-box-label', tr('photoparts.region.' + region)), el('span', 'photo-box-handle'));
            let drag = null;
            node.addEventListener('pointerdown', (event) => {
                event.preventDefault();
                node.setPointerCapture(event.pointerId);
                drag = { x: event.clientX, y: event.clientY, resize: event.target.classList.contains('photo-box-handle') };
            });
            node.addEventListener('pointermove', (event) => {
                if (!drag) return;
                const rect = stage.getBoundingClientRect();
                change(region, (event.clientX - drag.x) / rect.width, (event.clientY - drag.y) / rect.height, drag.resize);
                drag.x = event.clientX;
                drag.y = event.clientY;
            });
            node.addEventListener('pointerup', () => { drag = null; });
            node.addEventListener('keydown', (event) => {
                const keys = { ArrowLeft: [-STEP, 0], ArrowRight: [STEP, 0], ArrowUp: [0, -STEP], ArrowDown: [0, STEP] };
                if (!keys[event.key]) return;
                event.preventDefault();
                change(region, keys[event.key][0], keys[event.key][1], event.shiftKey);
            });
            return node;
        }

        function reset() {
            state = autoBoxes(img);
            for (const region of REGIONS) place(region);
        }

        /** One region of the photo: the JPEG to send, a picture of it, and its average colour (the middle half). */
        function crop(region) {
            const b = state[region];
            const sw = Math.max(1, Math.round(b.w * img.naturalWidth));
            const sh = Math.max(1, Math.round(b.h * img.naturalHeight));
            const scale = Math.min(1, MAX / Math.max(sw, sh));
            const canvas = Object.assign(document.createElement('canvas'), { width: Math.max(1, Math.round(sw * scale)), height: Math.max(1, Math.round(sh * scale)) });
            const ctx = canvas.getContext('2d', { willReadFrequently: true });
            ctx.fillStyle = '#fff';
            ctx.fillRect(0, 0, canvas.width, canvas.height);
            ctx.drawImage(img, Math.round(b.x * img.naturalWidth), Math.round(b.y * img.naturalHeight), sw, sh, 0, 0, canvas.width, canvas.height);
            const d = ctx.getImageData(Math.floor(canvas.width / 4), Math.floor(canvas.height / 4), Math.max(1, Math.floor(canvas.width / 2)), Math.max(1, Math.floor(canvas.height / 2))).data;
            const sum = [0, 0, 0];
            for (let i = 0; i < d.length; i += 4) for (let c = 0; c < 3; c += 1) sum[c] += d[i + c];
            const rgb = sum.map((v) => Math.round(v / (d.length / 4)).toString(16).padStart(2, '0')).join('');
            const url = canvas.toDataURL('image/jpeg', 0.9);
            return new Promise((done) => canvas.toBlob((blob) => done({ blob, url, rgb }), 'image/jpeg', 0.9));
        }

        async function post(action, body) {
            const res = await fetch('parts-api.php?action=' + action, {
                method: 'POST',
                headers: { Accept: 'application/json', 'X-Studstash': '1' },
                body,
            });
            return res.json();
        }

        function showButton() {
            if (shown) return;
            shown = true;
            const button = el('button', 'btn', tr('photoparts.show'));
            button.type = 'button';
            button.addEventListener('click', () => window.location.reload());
            details.querySelector('.photo-parts-actions').append(button);
        }

        function suggestion(s) {
            const row = el('div', 'photo-suggestion');
            const img = el('img', 'part-picker-img');
            img.alt = '';
            img.width = 40;
            img.height = 40;
            img.src = 'part-image.php?part=' + encodeURIComponent(s.part) + '&color=' + encodeURIComponent(s.color || '0');
            img.addEventListener('error', () => img.replaceWith(el('span', 'part-picker-img part-picker-img--none')));
            const add = el('button', 'btn btn-small btn-primary', tr('photoparts.add'));
            add.type = 'button';
            add.addEventListener('click', async () => {
                add.disabled = true;
                const body = new URLSearchParams({ fig: details.dataset.fig, part: s.part, color: s.color || '-', quantity: '1' });
                try {
                    const data = await post('fig_part_add', body);
                    if (data.ok) {
                        add.textContent = tr('photoparts.added');
                        showButton();
                        return;
                    }
                    status.textContent = tr('photoparts.failed', s.name, data.error);
                } catch (err) {
                    status.textContent = tr('status.network_error', err.message);
                }
                status.className = 'form-status err';
                add.disabled = false;
            });
            row.append(img, el('span', 'photo-suggestion-name', [s.name, s.color_name].filter(Boolean).join(' · ')), el('span', 'photo-suggestion-score', tr('photoparts.score', Math.round(s.score * 100))), add);
            return row;
        }

        /** When Brickognize is unsure: its words, a catalog search with them, and Google Lens with the saved piece. */
        function fallback(region, data, piece) {
            const out = [el('p', 'hint', data.suggestions.length ? tr('photoparts.poor') : tr('photoparts.nothing'))];
            const name = data.names.length ? data.names[0].name : '';
            if (name) out.push(el('p', 'hint', tr('photoparts.maybe', data.names.map((n) => n.name).join('; '))));
            const links = el('div', 'photo-region-links');
            const search = el('button', 'btn btn-small', tr('photoparts.search'));
            search.type = 'button';
            search.addEventListener('click', () => {
                const field = article.querySelector('form[data-action="fig_part_add"] input[name="part"]');
                field.value = name.replace(/^Minifigure,\s*/i, '').split(/[\s,/()-]+/).filter(Boolean).slice(0, 4).join(' ');
                field.dispatchEvent(new Event('input', { bubbles: true }));
                field.focus();
            });
            const save = el('a', 'btn btn-small', tr('photoparts.save_crop'));
            save.href = piece.url;
            save.download = region + '.jpg';
            const lens = el('a', 'btn btn-small', tr('photoparts.lens'));
            lens.href = 'https://lens.google.com/';
            lens.target = '_blank';
            lens.rel = 'noopener noreferrer';
            links.append(search, save, lens);
            out.push(links);
            return out;
        }

        async function run() {
            const regions = chosen();
            status.className = 'form-status';
            if (regions.length === 0) {
                status.textContent = tr('photoparts.none_chosen');
                status.classList.add('err');
                return;
            }
            send.disabled = true;
            results.replaceChildren();
            let failed = false;
            for (const region of regions) {
                const label = tr('photoparts.region.' + region);
                status.textContent = tr('photoparts.sending', label);
                const piece = await crop(region);
                const item = el('li', 'photo-region');
                item.dataset.region = region;
                const picture = el('img', 'photo-region-crop');
                picture.alt = '';
                picture.src = piece.url;
                item.append(picture, el('h5', '', label));
                const form = new FormData();
                form.append('fig', details.dataset.fig);
                form.append('region', region);
                form.append('rgb', piece.rgb);
                form.append('crop', piece.blob, region + '.jpg');
                try {
                    const data = await post('photo_suggest', form);
                    if (data.ok) {
                        for (const s of data.suggestions) item.append(suggestion(s));
                        if (data.poor) item.append(...fallback(region, data, piece));
                    } else {
                        failed = true;
                        item.append(el('p', 'form-status err', tr('photoparts.failed', label, data.error)));
                    }
                } catch (err) {
                    failed = true;
                    item.append(el('p', 'form-status err', tr('status.network_error', err.message)));
                }
                results.append(item);
            }
            status.textContent = tr('photoparts.done');
            if (failed) status.classList.add('err');
            send.disabled = false;
        }

        img.addEventListener('load', () => {
            for (const region of REGIONS) {
                boxes[region] = box(region);
                stage.append(boxes[region]);
            }
            reset();
            visibility();
        }, { once: true });
        stage.append(img);
        img.src = details.dataset.photo;
        for (const input of details.querySelectorAll('input[name="region"]')) input.addEventListener('change', visibility);
        details.querySelector('[data-photo-reset]').addEventListener('click', reset);
        send.addEventListener('click', run);
    }

    for (const details of document.querySelectorAll('details.photo-parts')) {
        details.addEventListener('toggle', () => {
            if (details.open && !details.dataset.ready) {
                details.dataset.ready = '1';
                setup(details);
            }
        });
    }
})();
