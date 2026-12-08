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
    // a set picture that cannot be fetched on the build page shows the neutral brick (#144)
    const noPicture = document.getElementById('build-no-picture');
    const brick = (img) => img.replaceWith(noPicture.content.firstElementChild.cloneNode(true));
    for (const img of noPicture ? document.querySelectorAll('img.build-img') : []) {
        if (img.complete && img.naturalWidth === 0) brick(img);
        else img.addEventListener('error', () => brick(img));
    }

    // the tag filter (#100) is a GET form on every page of the parts area: choosing a tag loads the page again
    const tagFilter = document.getElementById('tag-filter');
    if (tagFilter) tagFilter.addEventListener('change', () => tagFilter.form.submit());

    // the filters of the library (the other pages of the parts area have none). With thousands of
    // parts (#121) the page holds only the first rows: a filter or "Show more" asks the server for
    // the matching rows (parts.php?fragment=1), which answers from the cached totals.
    const list = document.getElementById('parts-list');
    if (!list) return;
    const I18N = JSON.parse(document.getElementById('parts-i18n').textContent);
    const form = document.getElementById('parts-filter');
    const summary = document.getElementById('parts-summary');
    const none = document.getElementById('parts-none');
    const more = document.getElementById('parts-more');
    let request = 0;
    let timer = null;

    function tr(key, ...args) {
        let i = 0;
        return I18N[key].replace(/%[sd]/g, () => String(args[i++]));
    }

    function prepare(root) {
        for (const swatch of root.querySelectorAll('.swatch[data-rgb]')) {
            if (/^[0-9A-Fa-f]{6}$/.test(swatch.dataset.rgb)) swatch.style.backgroundColor = '#' + swatch.dataset.rgb;
        }
        for (const img of root.querySelectorAll('img.part-img')) img.addEventListener('error', () => emptyTile(img));
    }

    async function load(offset) {
        const token = ++request;
        const params = new URLSearchParams(new FormData(form));
        params.set('fragment', '1');
        params.set('offset', String(offset));
        try {
            const data = await (await fetch('parts.php?' + params.toString(), { headers: { Accept: 'application/json' } })).json();
            if (token !== request) return;
            const holder = document.createElement('ul');
            holder.innerHTML = data.html;
            prepare(holder);
            if (offset === 0) list.replaceChildren(...holder.children);
            else list.append(...holder.children);
            summary.textContent = tr('parts.summary', data.shown, data.pieces);
            none.hidden = data.shown > 0;
            more.parentElement.hidden = data.next === null;
            more.dataset.next = String(data.next);
            if (offset === 0) list.dispatchEvent(new Event('studstash:reloaded'));
        } catch (err) {
            summary.textContent = tr('status.network_error', err.message);
        }
    }

    form.addEventListener('submit', (event) => {
        event.preventDefault();
        load(0);
    });
    // the tag loads the page again (above); the other filters ask for the matching rows
    form.addEventListener('change', (event) => { if (event.target !== tagFilter) load(0); });
    // typing: wait until the typing pauses
    document.getElementById('parts-search').addEventListener('input', () => {
        clearTimeout(timer);
        timer = setTimeout(() => load(0), 250);
    });
    // the next rows load while the end of the list nears (public/js/lists.js); the link is the no-script fallback
    const scroller = window.StudstashLists.scroll({
        sentinel: more.parentElement,
        load: async () => {
            if (more.parentElement.hidden) return false;
            await load(Number(more.dataset.next));
            return !more.parentElement.hidden;
        },
    });
    more.addEventListener('click', (event) => {
        event.preventDefault();
        load(Number(more.dataset.next));
    });
    list.addEventListener('studstash:reloaded', () => scroller.reset());
})();
