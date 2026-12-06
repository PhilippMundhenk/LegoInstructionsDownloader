// The parts area: part colours and pictures on every page; on the library, filters by text, colour, category and set; with a set chosen, the quantities
// are that set's. Strings come from the JSON in <script id="parts-i18n">.
(function () {
    'use strict';
    // colours come from data attributes: the page's CSP allows no inline styles
    for (const swatch of document.querySelectorAll('.swatch[data-rgb]')) {
        if (/^[0-9A-Fa-f]{6}$/.test(swatch.dataset.rgb)) swatch.style.backgroundColor = '#' + swatch.dataset.rgb;
    }
    // a picture that cannot be fetched leaves an empty tile instead of a broken image
    const emptyTile = (img) => {
        const tile = document.createElement('span');
        tile.className = 'part-img part-img--none';
        img.replaceWith(tile);
    };
    for (const img of document.querySelectorAll('img.part-img')) {
        if (img.complete && img.naturalWidth === 0) emptyTile(img);
        else img.addEventListener('error', () => emptyTile(img));
    }

    // the tag filter (#100) is a GET form on every page of the parts area: choosing a tag loads the page again
    const tagFilter = document.getElementById('tag-filter');
    if (tagFilter) tagFilter.addEventListener('change', () => tagFilter.form.submit());

    // the filters of the library (the other pages of the parts area have none)
    const list = document.getElementById('parts-list');
    if (!list) return;
    const I18N = JSON.parse(document.getElementById('parts-i18n').textContent);
    const search = document.getElementById('parts-search');
    const color = document.getElementById('parts-color');
    const category = document.getElementById('parts-category');
    const set = document.getElementById('parts-set');
    const summary = document.getElementById('parts-summary');
    const none = document.getElementById('parts-none');
    const rows = Array.from(list.querySelectorAll('.part-row'));

    function tr(key, ...args) {
        let i = 0;
        return I18N[key].replace(/%[sd]/g, () => String(args[i++]));
    }

    function apply() {
        const q = search.value.trim().toLowerCase();
        let shown = 0;
        let pieces = 0;
        for (const row of rows) {
            const sets = JSON.parse(row.dataset.sets);
            const quantity = set.value === '' ? Number(row.dataset.quantity) : (sets[set.value] || 0);
            const visible = quantity > 0
                && (q === '' || row.dataset.search.includes(q))
                && (color.value === '' || row.dataset.color === color.value)
                && (category.value === '' || row.dataset.cat === category.value);
            row.hidden = !visible;
            row.querySelector('.qty').textContent = String(quantity);
            const spare = row.querySelector('.spare');
            if (spare) spare.hidden = set.value !== '';
            if (visible) {
                shown += 1;
                pieces += quantity;
            }
        }
        summary.textContent = tr('parts.summary', shown, pieces);
        none.hidden = shown > 0;
    }

    search.addEventListener('input', apply);
    for (const select of [color, category, set]) select.addEventListener('change', apply);
    if (set.value !== '') apply();
})();
