// The instructions viewer (#25): draws the pages of one PDF (with the bundled pdf.js, no CDN) or of
// a set's page scans into a canvas, with big turn buttons, swipe and the arrow keys, and remembers
// the last page per set and per browser (localStorage). Strings come from <script id="viewer-i18n">.
(function () {
    'use strict';
    const root = document.getElementById('viewer');
    if (!root) return;
    const I18N = JSON.parse(document.getElementById('viewer-i18n').textContent);
    const $ = (id) => document.getElementById(id);
    const stage = $('viewer-stage');
    const canvas = $('viewer-canvas');
    const message = $('viewer-message');
    const prev = $('viewer-prev');
    const next = $('viewer-next');
    const input = $('viewer-page');
    const status = $('viewer-status');
    const resume = $('viewer-resume');
    const zoomOut = $('viewer-zoom-out');
    const zoomIn = $('viewer-zoom-in');
    const ZOOMS = [1, 1.5, 2, 3];
    const MAX_PIXELS = 16e6;
    const PADDING = 16;

    let source = null;
    let count = 0;
    let page = 1;
    let zoom = 0;
    let job = 0;
    let running = null;
    let size = [0, 0];

    function tr(key, ...args) {
        let i = 0;
        return I18N[key].replace(/%[sd]/g, () => String(args[i++]));
    }

    // ---- the page is remembered per set and per browser; data-tag will name a bookmark per tag
    // value (#20), the key then gets that value as a suffix
    const storageKey = 'studstash.viewer.' + root.dataset.set + '/' + root.dataset.doc + (root.dataset.tag ? '/' + root.dataset.tag : '');

    function remembered() {
        try {
            return parseInt(localStorage.getItem(storageKey), 10) || 0;
        } catch {
            return 0; // storage is blocked: nothing to continue from
        }
    }

    function remember(n) {
        try {
            localStorage.setItem(storageKey, String(n));
        } catch {
            // storage is blocked or full: the page is just not remembered
        }
    }

    // ---- where the pages come from
    async function openPdf() {
        const lib = await import('../vendor/pdfjs/pdf.min.mjs');
        lib.GlobalWorkerOptions.workerSrc = 'vendor/pdfjs/pdf.worker.min.mjs';
        const pdf = await lib.getDocument({ url: root.dataset.src, wasmUrl: new URL('vendor/pdfjs/wasm/', document.baseURI).href }).promise;
        return {
            count: pdf.numPages,
            async page(n) {
                const p = await pdf.getPage(n);
                const v = p.getViewport({ scale: 1 });
                return {
                    w: v.width,
                    h: v.height,
                    paint(target, scale) {
                        const task = p.render({ canvas: target, viewport: p.getViewport({ scale }) });
                        return { done: task.promise, cancel: () => task.cancel() };
                    },
                };
            },
        };
    }

    // page scans without a PDF: one picture per page
    function openImages() {
        const urls = JSON.parse(root.dataset.pages);
        return {
            count: urls.length,
            async page(n) {
                const img = new Image();
                img.src = urls[n - 1];
                await img.decode();
                return {
                    w: img.naturalWidth,
                    h: img.naturalHeight,
                    paint(target) {
                        target.getContext('2d').drawImage(img, 0, 0, target.width, target.height);
                        return { done: Promise.resolve(), cancel() {} };
                    },
                };
            },
        };
    }

    // ---- drawing: into a hidden canvas first, so the visible page never flickers or shows half a page
    async function show() {
        const mine = ++job;
        running?.cancel();
        try {
            const pg = await source.page(page);
            if (mine !== job) return;
            size = [stage.clientWidth, stage.clientHeight];
            const scale = Math.min((size[0] - PADDING) / pg.w, (size[1] - PADDING) / pg.h) * ZOOMS[zoom];
            const ratio = Math.min(window.devicePixelRatio || 1, Math.sqrt(MAX_PIXELS / (pg.w * pg.h * scale * scale)));
            const buffer = document.createElement('canvas');
            buffer.width = Math.round(pg.w * scale * ratio);
            buffer.height = Math.round(pg.h * scale * ratio);
            running = pg.paint(buffer, scale * ratio);
            await running.done;
            if (mine !== job) return;
            canvas.width = buffer.width;
            canvas.height = buffer.height;
            canvas.style.width = Math.round(pg.w * scale) + 'px';
            canvas.style.height = Math.round(pg.h * scale) + 'px';
            canvas.getContext('2d').drawImage(buffer, 0, 0);
            canvas.hidden = false;
            message.hidden = true;
        } catch (err) {
            // a render that was cancelled by the next page is not an error
            if (mine === job) fail();
        }
    }

    function fail() {
        message.hidden = false;
        message.textContent = tr('viewer.failed');
        canvas.hidden = true;
        for (const control of [prev, next, input, zoomOut, zoomIn, $('viewer-zoom-fit')]) control.disabled = true;
    }

    function update() {
        const text = tr('viewer.page_of', page, count);
        status.textContent = text;
        canvas.setAttribute('aria-label', text);
        input.value = String(page);
        prev.disabled = page <= 1;
        next.disabled = page >= count;
        zoomOut.disabled = zoom === 0;
        zoomIn.disabled = zoom === ZOOMS.length - 1;
    }

    function go(n) {
        const target = Math.min(Math.max(n, 1), count);
        resume.hidden = true;
        if (target === page) return;
        page = target;
        remember(page);
        // the address keeps the page, so a reload or a shared link opens the same one
        const url = new URL(location.href);
        url.searchParams.set('page', String(page));
        history.replaceState(null, '', url);
        update();
        stage.scrollTo(0, 0);
        show();
    }

    function setZoom(level) {
        zoom = Math.min(Math.max(level, 0), ZOOMS.length - 1);
        update();
        show();
    }

    prev.addEventListener('click', () => go(page - 1));
    next.addEventListener('click', () => go(page + 1));
    zoomIn.addEventListener('click', () => setZoom(zoom + 1));
    zoomOut.addEventListener('click', () => setZoom(zoom - 1));
    $('viewer-zoom-fit').addEventListener('click', () => setZoom(0));
    $('viewer-restart').addEventListener('click', () => go(1));
    $('viewer-jump').addEventListener('submit', (event) => {
        event.preventDefault();
        go(parseInt(input.value, 10) || page);
    });

    document.addEventListener('keydown', (event) => {
        if (event.altKey || event.ctrlKey || event.metaKey || event.target.closest('input, select, textarea')) return;
        const to = { ArrowRight: page + 1, PageDown: page + 1, ArrowLeft: page - 1, PageUp: page - 1, Home: 1, End: count }[event.key];
        if (to === undefined || !source) return;
        event.preventDefault();
        go(to);
    });

    // swipe left for the next page, right for the previous one (not while zoomed in: that is panning)
    let touch = null;
    stage.addEventListener('touchstart', (event) => {
        touch = event.touches.length === 1 && zoom === 0 ? { x: event.touches[0].clientX, y: event.touches[0].clientY } : null;
    }, { passive: true });
    stage.addEventListener('touchend', (event) => {
        if (!touch || !source) return;
        const dx = event.changedTouches[0].clientX - touch.x;
        const dy = event.changedTouches[0].clientY - touch.y;
        touch = null;
        if (Math.abs(dx) > 50 && Math.abs(dx) > 1.5 * Math.abs(dy)) go(page + (dx < 0 ? 1 : -1));
    }, { passive: true });

    // a rotated phone or a resized window draws the page again, at the new size
    let timer = 0;
    window.addEventListener('resize', () => {
        clearTimeout(timer);
        timer = setTimeout(() => {
            if (source && (stage.clientWidth !== size[0] || stage.clientHeight !== size[1])) show();
        }, 150);
    });

    async function start() {
        try {
            source = root.dataset.kind === 'pdf' ? await openPdf() : openImages();
            count = source.count;
        } catch {
            fail();
            return;
        }
        // the service worker (#33) keeps the PDF that is open, to read it offline later
        if (root.dataset.kind === 'pdf' && navigator.serviceWorker && navigator.serviceWorker.controller) {
            navigator.serviceWorker.controller.postMessage({ type: 'keep', url: root.dataset.src });
        }
        input.max = String(count);
        for (const control of [input, $('viewer-zoom-fit')]) control.disabled = false;
        const asked = parseInt(new URLSearchParams(location.search).get('page'), 10);
        const saved = remembered();
        page = Math.min(Math.max(asked || saved || 1, 1), count);
        update();
        if (!asked && page > 1) {
            $('viewer-resume-text').textContent = tr('viewer.resumed', page);
            resume.hidden = false;
        }
        show();
    }

    start();
})();
