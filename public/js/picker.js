// The part picker (#134): one search box for a part number, an element ID, a BrickLink number or
// words; the minifigure categories with pictures; the colour list limited to the colours the chosen
// part exists in. Used by corrections.js on every form with a [data-picker] field. The server does
// the searching (parts-api.php?action=search|colors|categories|browse).
(function () {
    'use strict';
    let categories = null;

    // colours come from data attributes (the CSP allows no inline styles); a missing picture leaves an empty tile
    for (const swatch of document.querySelectorAll('.part-line .swatch[data-rgb]')) {
        if (/^[0-9A-Fa-f]{6}$/.test(swatch.dataset.rgb)) swatch.style.backgroundColor = '#' + swatch.dataset.rgb;
    }
    for (const img of document.querySelectorAll('img.part-line-img')) {
        const tile = () => img.replaceWith(Object.assign(document.createElement('span'), { className: 'part-line-img part-line-img--none' }));
        if (img.complete && img.naturalWidth === 0) tile();
        else img.addEventListener('error', tile);
    }

    function el(tag, className, text) {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined) node.textContent = text;
        return node;
    }

    function picture(part, color) {
        const img = el('img', 'part-picker-img');
        img.alt = '';
        img.width = 40;
        img.height = 40;
        img.loading = 'lazy';
        img.src = 'part-image.php?part=' + encodeURIComponent(part) + '&color=' + encodeURIComponent(color || '0');
        // a part without a picture leaves an empty tile
        img.addEventListener('error', () => img.replaceWith(el('span', 'part-picker-img part-picker-img--none')));
        return img;
    }

    async function getJson(query) {
        return (await fetch('parts-api.php?' + query, { headers: { Accept: 'application/json' } })).json();
    }

    function bindOne(picker, tr) {
        const form = picker.closest('form');
        const input = picker.querySelector('input[name="part"]');
        const results = picker.querySelector('.part-picker-results');
        const cats = picker.querySelector('.part-picker-cats');
        const select = form.querySelector('select[name="color"]');
        const allOptions = Array.from(select.options).map((o) => [o.value, o.textContent]);
        const state = el('p', 'part-picker-chosen');
        state.hidden = true;
        picker.append(state);
        let timer = null;
        let sequence = 0;

        function setColors(list, preferred) {
            const wanted = list.length ? list.map((c) => [c.id, c.name]) : allOptions;
            const keep = preferred || select.value;
            select.replaceChildren(...wanted.map(([value, label]) => {
                const option = el('option', '', label);
                option.value = value;
                return option;
            }));
            if (list.length) {
                const none = el('option', '', allOptions[allOptions.length - 1][1]);
                none.value = '-';
                select.append(none);
            }
            if (Array.from(select.options).some((o) => o.value === keep)) select.value = keep;
        }

        async function choose(item) {
            input.value = item.part_num;
            results.hidden = true;
            cats.hidden = true;
            state.hidden = false;
            state.textContent = tr('picker.chosen', item.part_num, item.name);
            const data = await getJson('action=colors&part=' + encodeURIComponent(item.part_num));
            setColors(data.colors || [], item.color_id || '');
        }

        // what became of a number no part has (#162): asked at Rebrickable, no key, nobody knows it
        const LOOKUPS = { queued: 'picker.lookup_queued', nokey: 'picker.lookup_nokey', unknown: 'picker.lookup_unknown', failed: 'picker.lookup_failed' };

        function show(parts, lookup) {
            results.replaceChildren();
            if (parts.length === 0) {
                results.append(el('li', 'part-picker-none', tr(LOOKUPS[lookup] || 'picker.no_results')));
            }
            for (const item of parts) {
                const li = el('li');
                const button = el('button', 'part-picker-item');
                button.type = 'button';
                button.append(picture(item.part_num, item.color_id));
                const text = el('span', 'part-picker-text');
                text.append(el('strong', '', item.part_num), el('span', '', item.name), el('small', '', item.category));
                if (item.bricklink) text.append(el('small', 'part-picker-element', tr('picker.bricklink', item.bricklink)));
                if (item.element) text.append(el('small', 'part-picker-element', tr('picker.element', item.element)));
                button.append(text);
                button.addEventListener('click', () => choose(item));
                li.append(button);
                results.append(li);
            }
            results.hidden = false;
        }

        async function search() {
            const q = input.value.trim();
            const mine = ++sequence;
            state.hidden = true;
            if (q === '') {
                results.hidden = true;
                cats.hidden = categories === null || categories.length === 0;
                return;
            }
            cats.hidden = true;
            // a BrickLink number is asked at Rebrickable by the queue worker: look again in a few seconds
            for (let tries = 0; tries < 8; tries++) {
                const data = await getJson('action=search&q=' + encodeURIComponent(q));
                if (mine !== sequence) return;
                show(data.parts || [], data.lookup);
                if (data.lookup !== 'queued') return;
                await new Promise((resolve) => window.setTimeout(resolve, 3000));
                if (mine !== sequence) return;
            }
        }

        input.addEventListener('input', () => {
            window.clearTimeout(timer);
            timer = window.setTimeout(search, 200);
        });
        input.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') results.hidden = true;
        });

        async function loadCategories() {
            if (categories === null) categories = (await getJson('action=categories')).categories || [];
            cats.replaceChildren(...categories.map((c) => {
                const li = el('li');
                const button = el('button', 'part-picker-cat');
                button.type = 'button';
                button.append(picture(c.sample, '0'), el('span', '', c.name));
                button.addEventListener('click', async () => {
                    cats.hidden = true;
                    show((await getJson('action=browse&cat=' + encodeURIComponent(c.id))).parts || []);
                });
                li.append(button);
                return li;
            }));
            cats.hidden = categories.length === 0 || input.value.trim() !== '';
        }
        input.addEventListener('focus', () => {
            if (input.value.trim() === '') loadCategories();
        });
    }

    window.StudstashPicker = {
        bind(root, tr) {
            for (const picker of root.querySelectorAll('[data-picker]')) bindOne(picker, tr);
        },
    };
})();
