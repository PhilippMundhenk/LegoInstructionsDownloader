// The instructions viewer (#25, #84): draws the pages of one PDF (with the bundled pdf.js, no CDN) or
// of a set's page scans into canvases that fill the screen. Every control is an overlay that fades
// out; a tap in the middle brings it back. Turning pages: the arrows, a tap on the left or right
// third, a swipe, the arrow keys. The last page is remembered per set and per browser (localStorage).
// Strings come from <script id="viewer-i18n">.
(function () {
    'use strict';
    const root = document.getElementById('viewer');
    if (!root) return;
    const I18N = JSON.parse(document.getElementById('viewer-i18n').textContent);
    const $ = (id) => document.getElementById(id);
    const stage = $('viewer-stage');
    const canvases = [$('viewer-canvas'), $('viewer-canvas-2')];
    const message = $('viewer-message');
    const ui = $('viewer-ui');
    const prev = $('viewer-prev');
    const next = $('viewer-next');
    const input = $('viewer-page');
    const status = $('viewer-status');
    const resume = $('viewer-resume');
    const zoomOut = $('viewer-zoom-out');
    const zoomIn = $('viewer-zoom-in');
    const fitButton = $('viewer-fit');
    const spreadButton = $('viewer-spread');
    const fullscreenButton = $('viewer-fullscreen');
    const menuButton = $('viewer-menu-btn');
    const menu = $('viewer-menu-panel');
    const ZOOMS = [1, 1.5, 2, 3];
    const MAX_PIXELS = 16e6;
    const GAP = 4;
    const HIDE_MS = 4000;
    // two pages side by side need a landscape screen of at least this width
    const SPREAD_MIN = 900;

    let source = null;
    let count = 0;
    let page = 1;
    let zoom = 0;
    let fitWidth = false;
    let spread = false;
    let failed = false;
    let job = 0;
    let running = [];
    let size = [0, 0];

    function tr(key, ...args) {
        let i = 0;
        return I18N[key].replace(/%[sd]/g, () => String(args[i++]));
    }

    // ---- the page is remembered per set and per browser; data-tag will name a bookmark per tag
    // value (#20), the key then gets that value as a suffix
    const storageKey = 'studstash.viewer.' + root.dataset.set + '/' + root.dataset.doc + (root.dataset.tag ? '/' + root.dataset.tag : '');
    // how the pages are fitted and whether two are shown: the same for every set, per browser
    const PREFS = 'studstash.viewer-prefs';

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

    function loadPrefs() {
        try {
            const prefs = JSON.parse(localStorage.getItem(PREFS)) || {};
            fitWidth = prefs.fit === 'width';
            spread = prefs.spread === true;
        } catch {
            // blocked storage or nothing saved: the defaults
        }
    }

    function savePrefs() {
        try {
            localStorage.setItem(PREFS, JSON.stringify({ fit: fitWidth ? 'width' : 'page', spread }));
        } catch {
            // not remembered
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

    // ---- pages on the screen: one, or two side by side on a wide landscape screen
    function canSpread() {
        return count > 1 && stage.clientWidth >= SPREAD_MIN && stage.clientWidth > stage.clientHeight * 1.2;
    }

    const shown = () => (spread && canSpread() && page < count ? 2 : 1);

    // drawn into hidden canvases first, so the visible pages never flicker or show half a page
    async function show() {
        const mine = ++job;
        for (const task of running) task.cancel();
        try {
            const pages = [await source.page(page)];
            if (shown() === 2) pages.push(await source.page(page + 1));
            if (mine !== job) return;
            size = [stage.clientWidth, stage.clientHeight];
            const w = pages.reduce((sum, p) => sum + p.w, 0) + GAP * (pages.length - 1);
            const h = Math.max(...pages.map((p) => p.h));
            const fit = fitWidth ? (size[0] - 16) / w : Math.min(size[0] / w, size[1] / h);
            const scale = fit * ZOOMS[zoom];
            const ratio = Math.min(window.devicePixelRatio || 1, Math.sqrt(MAX_PIXELS / (w * h * scale * scale)));
            const buffers = pages.map((p) => {
                const buffer = document.createElement('canvas');
                buffer.width = Math.round(p.w * scale * ratio);
                buffer.height = Math.round(p.h * scale * ratio);
                return buffer;
            });
            running = pages.map((p, i) => p.paint(buffers[i], scale * ratio));
            await Promise.all(running.map((task) => task.done));
            if (mine !== job) return;
            canvases.forEach((canvas, i) => {
                canvas.hidden = i >= pages.length;
                if (i >= pages.length) return;
                canvas.width = buffers[i].width;
                canvas.height = buffers[i].height;
                canvas.style.width = Math.round(pages[i].w * scale) + 'px';
                canvas.style.height = Math.round(pages[i].h * scale) + 'px';
                canvas.getContext('2d').drawImage(buffers[i], 0, 0);
            });
            message.hidden = true;
        } catch (err) {
            // a render that was cancelled by the next page is not an error
            if (mine === job) fail();
        }
    }

    function fail() {
        failed = true;
        message.hidden = false;
        message.textContent = tr('viewer.failed');
        for (const canvas of canvases) canvas.hidden = true;
        for (const control of [prev, next, input, zoomOut, zoomIn, fitButton, spreadButton]) control.disabled = true;
        showUi();
    }

    function update() {
        const two = shown() === 2;
        const text = two ? tr('viewer.pages_of', page, page + 1, count) : tr('viewer.page_of', page, count);
        status.textContent = text;
        canvases[0].setAttribute('aria-label', text);
        input.value = String(page);
        prev.disabled = page <= 1;
        next.disabled = page + (two ? 1 : 0) >= count;
        zoomOut.disabled = zoom === 0;
        zoomIn.disabled = zoom === ZOOMS.length - 1;
        fitButton.setAttribute('aria-pressed', String(fitWidth));
        spreadButton.setAttribute('aria-pressed', String(spread));
        spreadButton.disabled = !canSpread();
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

    const turn = (direction) => go(page + direction * shown());

    function redraw() {
        update();
        stage.scrollTo(0, 0);
        show();
    }

    // ---- the overlays: they fade out after a few seconds and come back on a tap in the middle
    let hideTimer = 0;

    function showUi() {
        ui.classList.remove('is-hidden');
        clearTimeout(hideTimer);
        hideTimer = setTimeout(hideUi, HIDE_MS);
    }

    function hideUi() {
        // the menu, the page box and anything a keyboard user has focused stay
        if (failed || !menu.hidden || ui.contains(document.activeElement) && document.activeElement.matches(':focus-visible')) {
            showUi();
            return;
        }
        ui.classList.add('is-hidden');
    }

    function toggleUi() {
        if (ui.classList.contains('is-hidden')) {
            showUi();
        } else {
            clearTimeout(hideTimer);
            ui.classList.add('is-hidden');
        }
    }

    function setMenu(open) {
        menu.hidden = !open;
        menuButton.setAttribute('aria-expanded', String(open));
        showUi();
    }

    menuButton.addEventListener('click', () => setMenu(menu.hidden));
    document.addEventListener('click', (event) => {
        if (!menu.hidden && !event.target.closest('.viewer-menu')) setMenu(false);
    });
    ui.addEventListener('focusin', showUi);
    // a mouse brings the overlays back; a finger does that with a tap in the middle
    document.addEventListener('pointermove', (event) => {
        if (event.pointerType === 'mouse') showUi();
    });

    // ---- turning pages and fitting them
    prev.addEventListener('click', () => turn(-1));
    next.addEventListener('click', () => turn(1));
    zoomIn.addEventListener('click', () => {
        zoom = Math.min(zoom + 1, ZOOMS.length - 1);
        redraw();
    });
    zoomOut.addEventListener('click', () => {
        zoom = Math.max(zoom - 1, 0);
        redraw();
    });
    $('viewer-restart').addEventListener('click', () => go(1));
    $('viewer-jump').addEventListener('submit', (event) => {
        event.preventDefault();
        go(parseInt(input.value, 10) || page);
    });

    function setFit(width) {
        fitWidth = width;
        zoom = 0;
        savePrefs();
        redraw();
    }

    fitButton.addEventListener('click', () => setFit(!fitWidth));
    spreadButton.addEventListener('click', () => {
        spread = !spread;
        savePrefs();
        redraw();
    });

    // the browser's own pinch-zoom scales the whole page: then taps and swipes are for panning
    const pinched = () => window.visualViewport !== undefined && window.visualViewport.scale > 1.05;

    // the left third turns back, the right third forward, the middle shows or hides the overlays;
    // a double tap in the middle switches between the whole page and the page's width
    stage.addEventListener('click', (event) => {
        if (!source || pinched()) return;
        const box = stage.getBoundingClientRect();
        const x = (event.clientX - box.left) / box.width;
        if (x < 1 / 3) turn(-1);
        else if (x > 2 / 3) turn(1);
        else toggleUi();
    });
    stage.addEventListener('dblclick', (event) => {
        const box = stage.getBoundingClientRect();
        const x = (event.clientX - box.left) / box.width;
        if (source && x >= 1 / 3 && x <= 2 / 3) setFit(!fitWidth);
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !menu.hidden) {
            setMenu(false);
            menuButton.focus();
            return;
        }
        showUi();
        if (event.altKey || event.ctrlKey || event.metaKey || event.target.closest('input, select, textarea')) return;
        const to = { ArrowRight: page + shown(), PageDown: page + shown(), ArrowLeft: page - shown(), PageUp: page - shown(), Home: 1, End: count }[event.key];
        if (to === undefined || !source) return;
        event.preventDefault();
        go(to);
    });

    // swipe left for the next page, right for the previous one (not while zoomed in: that is panning)
    let touch = null;
    stage.addEventListener('touchstart', (event) => {
        touch = event.touches.length === 1 && zoom === 0 && !pinched() ? { x: event.touches[0].clientX, y: event.touches[0].clientY } : null;
    }, { passive: true });
    stage.addEventListener('touchend', (event) => {
        if (!touch || !source) return;
        const dx = event.changedTouches[0].clientX - touch.x;
        const dy = event.changedTouches[0].clientY - touch.y;
        touch = null;
        if (Math.abs(dx) > 50 && Math.abs(dx) > 1.5 * Math.abs(dy)) turn(dx < 0 ? 1 : -1);
    }, { passive: true });

    // a rotated tablet or a resized window draws the pages again, at the new size
    let timer = 0;
    window.addEventListener('resize', () => {
        clearTimeout(timer);
        timer = setTimeout(() => {
            if (!source || (stage.clientWidth === size[0] && stage.clientHeight === size[1])) return;
            update();
            show();
        }, 150);
    });

    // ---- full screen where the browser has it (not on iPhones), and a screen that stays on
    if (document.fullscreenEnabled) {
        fullscreenButton.hidden = false;
        fullscreenButton.addEventListener('click', () => {
            if (document.fullscreenElement) document.exitFullscreen();
            else document.documentElement.requestFullscreen().catch(() => {});
        });
        document.addEventListener('fullscreenchange', () => {
            fullscreenButton.setAttribute('aria-pressed', String(Boolean(document.fullscreenElement)));
        });
    }

    // the Wake Lock API is only there on HTTPS and localhost; without it the screen may go dark
    let lock = null;

    async function keepAwake() {
        if (!('wakeLock' in navigator) || document.visibilityState !== 'visible') return;
        try {
            lock = await navigator.wakeLock.request('screen');
        } catch {
            lock = null; // refused (low battery, background tab): the screen just follows the system
        }
    }

    document.addEventListener('visibilitychange', () => {
        if (!failed) keepAwake();
    });
    window.addEventListener('pagehide', () => {
        if (lock) lock.release();
        lock = null;
    });

    async function start() {
        loadPrefs();
        showUi();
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
        for (const control of [input, fitButton]) control.disabled = false;
        const asked = parseInt(new URLSearchParams(location.search).get('page'), 10);
        const saved = remembered();
        page = Math.min(Math.max(asked || saved || 1, 1), count);
        update();
        if (!asked && page > 1) {
            $('viewer-resume-text').textContent = tr('viewer.resumed', page);
            resume.hidden = false;
        }
        keepAwake();
        show();
    }

    start();
})();
