// The one module of every list page (#124, #156): pictures of the first screenful first, the rest
// ahead of scrolling, and infinite scrolling. "Show more" stays as the link without script.
//
//   StudstashLists.scroll({ sentinel, load })  calls load() whenever the sentinel nears the viewport
//                                              and stops when it returns false (server-paged lists)
//   StudstashLists.reveal(list, { size })      shows a list that is in the page whole a page at a time
//   StudstashLists.pictures(root)              the pictures in view get priority, the others load lazily
(function () {
    'use strict';
    // how far ahead of the viewport the next page and its pictures are fetched
    const AHEAD = 1200;
    const MARGIN = AHEAD + 'px 0px';
    const viewportHeight = () => window.innerHeight || 800;

    // Pictures the server did not mark: those on the first screen are fetched at once, all others
    // when they come near.
    function pictures(root) {
        for (const img of root.querySelectorAll('img:not([loading]):not([fetchpriority])')) {
            const top = img.getBoundingClientRect().top;
            if (top < viewportHeight()) {
                img.fetchPriority = 'high';
            } else {
                img.loading = 'lazy';
                img.decoding = 'async';
            }
        }
    }

    // Infinite scrolling of a list the server pages: load() adds the next page and says whether
    // there is one more. reset() starts again after a filter changed the list.
    function scroll({ sentinel, load }) {
        let busy = false;
        let done = false;
        const nears = () => !sentinel.hidden && sentinel.getBoundingClientRect().top < viewportHeight() + AHEAD;
        async function check() {
            if (busy || done) return;
            busy = true;
            try {
                while (!done && nears()) {
                    if ((await load()) === false) done = true;
                }
            } finally {
                busy = false;
            }
        }
        const observer = new IntersectionObserver((entries) => {
            if (entries.some((e) => e.isIntersecting)) check();
        }, { rootMargin: MARGIN });
        observer.observe(sentinel);
        return {
            reset() {
                done = false;
                observer.unobserve(sentinel);
                observer.observe(sentinel);
                check();
            },
        };
    }

    // A list that is in the page whole (filters hide items with [hidden]): only the first `size`
    // visible items are shown, more come when the end of the list nears. The items stay in the page.
    function reveal(list, { size = 48 } = {}) {
        let limit = size;
        let more = false;
        const sentinel = document.createElement('div');
        sentinel.className = 'list-end';
        sentinel.setAttribute('aria-hidden', 'true');
        (list.tagName === 'TBODY' ? list.parentElement : list).after(sentinel);
        function refresh() {
            let shown = 0;
            more = false;
            for (const item of list.children) {
                if (item.hidden) {
                    item.classList.remove('is-later');
                } else if (shown < limit) {
                    item.classList.remove('is-later');
                    shown += 1;
                } else {
                    item.classList.add('is-later');
                    more = true;
                }
            }
            pictures(list);
        }
        const observer = new IntersectionObserver((entries) => {
            if (!entries.some((e) => e.isIntersecting) || !more) return;
            limit += size;
            refresh();
            // still near after the new page: look again
            observer.unobserve(sentinel);
            observer.observe(sentinel);
        }, { rootMargin: MARGIN });
        let pending = false;
        new MutationObserver(() => {
            if (pending) return;
            pending = true;
            queueMicrotask(() => {
                pending = false;
                refresh();
            });
        }).observe(list, { childList: true, attributes: true, attributeFilter: ['hidden'], subtree: true });
        refresh();
        observer.observe(sentinel);
    }

    window.StudstashLists = { pictures, scroll, reveal };
    document.documentElement.classList.add('has-lists');
    // lists the page holds whole: <ul data-list-reveal> shows 48 items, more while the end nears
    for (const list of document.querySelectorAll('[data-list-reveal]')) reveal(list);
})();
