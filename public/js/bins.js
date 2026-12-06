// The bins page (#45): "find a part" shows the parts of the library whose number, name or colour
// holds the search, each with its bin. The forms post through corrections.js, which fetches the
// page region again after a change, so the search is found anew on every input.
(function () {
    'use strict';
    // colours come from data attributes (the CSP allows no inline styles), also in a fetched region
    const paint = () => {
        for (const swatch of document.querySelectorAll('.bins-page .swatch[data-rgb]:not([data-painted])')) {
            if (/^[0-9A-Fa-f]{6}$/.test(swatch.dataset.rgb)) swatch.style.backgroundColor = '#' + swatch.dataset.rgb;
            swatch.dataset.painted = '1';
        }
    };
    paint();
    const main = document.getElementById('main');
    if (main) new MutationObserver(paint).observe(main, { childList: true, subtree: true });
    document.addEventListener('input', (event) => {
        if (event.target.id !== 'bins-find') return;
        const q = window.StudstashMatch.words(event.target.value);
        let shown = 0;
        for (const row of document.querySelectorAll('#bins-find-list .part-row')) {
            row.hidden = q.length === 0 || !window.StudstashMatch.matches(row.dataset.search, q);
            if (!row.hidden) shown += 1;
        }
        document.getElementById('bins-find-none').hidden = q.length === 0 || shown > 0;
    });
})();
