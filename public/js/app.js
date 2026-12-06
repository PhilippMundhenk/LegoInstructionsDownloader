// The collection page: download form, search, sold filter, card menus, rename, sold and delete.
// Strings come from the JSON in <script id="i18n">; changes go to api.php with the X-Studstash header.
(function () {
    'use strict';
    const I18N = JSON.parse(document.getElementById('i18n').textContent);
    const form = document.getElementById('download-form');
    const btn = document.getElementById('download-btn');
    const input = document.getElementById('set_id');
    const status = document.getElementById('status');
    const search = document.getElementById('search');
    const cards = document.getElementById('cards');
    const count = document.getElementById('count');
    const topbar = document.querySelector('.topbar');
    const showSoldBox = document.getElementById('show-sold');
    const soldCount = document.getElementById('sold-count');
    const emptyFiltered = document.getElementById('empty-filtered');
    const lang = document.getElementById('lang');

    // sprintf-lite: replaces %s and %d in order
    function tr(key, ...args) {
        const s = I18N[key] || key;
        let i = 0;
        return s.replace(/%[sd]/g, () => (i < args.length ? String(args[i++]) : ''));
    }

    async function post(action, params) {
        const res = await fetch('api.php?action=' + action, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
                'Accept': 'application/json',
                'X-Studstash': '1',
            },
            body: new URLSearchParams(params).toString(),
        });
        return res.json();
    }

    lang.addEventListener('change', () => lang.form.submit());

    // Collapse the brand and the download form once the page scrolls; the search row stays. The
    // hysteresis (collapse > 120, expand < 40) keeps the bar from flickering when its own height
    // change moves the scroll position.
    let collapsed = false;
    let ticking = false;
    const applyScroll = () => {
        ticking = false;
        const y = window.scrollY;
        if (!collapsed && y > 120) {
            topbar.classList.add('is-scrolled');
            collapsed = true;
        } else if (collapsed && y < 40) {
            topbar.classList.remove('is-scrolled');
            collapsed = false;
        }
    };
    window.addEventListener('scroll', () => {
        if (ticking) return;
        ticking = true;
        window.requestAnimationFrame(applyScroll);
    }, { passive: true });
    applyScroll();

    function setBusy(busy) {
        btn.disabled = busy;
        input.disabled = busy;
        btn.classList.toggle('busy', busy);
        form.setAttribute('aria-busy', busy ? 'true' : 'false');
    }

    function setStatus(msg, ok) {
        status.textContent = msg;
        status.className = 'status ' + (ok ? 'ok' : 'err');
    }

    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        const value = input.value.trim();
        if (!value) return;
        setBusy(true);
        setStatus(tr('status.downloading', value), true);
        try {
            const data = await post('download', { set_id: value });
            if (data.ok) {
                setStatus(tr('status.done'), true);
                window.location.reload();
            } else {
                setBusy(false);
                setStatus(data.error || tr('status.download_failed'), false);
            }
        } catch (err) {
            setBusy(false);
            setStatus(tr('status.network_error', err.message), false);
        }
    });

    if (!cards) return;
    let items = Array.from(cards.children);

    function isVisible(it) {
        return !it.hidden && (cards.classList.contains('show-sold') || !it.classList.contains('is-sold'));
    }

    function refreshCount() {
        const visible = items.filter(isVisible).length;
        count.textContent = tr(visible === 1 ? 'count.set' : 'count.sets', visible);
        soldCount.textContent = tr('filter.sold_count', items.filter((it) => it.classList.contains('is-sold')).length);
        emptyFiltered.hidden = visible > 0 || items.length === 0;
    }

    search.addEventListener('input', () => {
        const q = search.value.trim().toLowerCase();
        for (const it of items) {
            it.hidden = !!q && !it.dataset.number.toLowerCase().includes(q) && !it.dataset.title.includes(q);
        }
        refreshCount();
    });

    // "Show sold sets": kept in a cookie so the server renders the same state next time
    showSoldBox.addEventListener('change', () => {
        cards.classList.toggle('show-sold', showSoldBox.checked);
        document.cookie = 'show_sold=' + (showSoldBox.checked ? '1' : '0') + '; path=/; max-age=' + (365 * 24 * 3600) + '; samesite=lax';
        refreshCount();
    });

    function closeAllMenus(except) {
        for (const p of document.querySelectorAll('.card-menu-popover')) {
            if (p === except) continue;
            p.hidden = true;
            p.parentElement.querySelector('.card-menu-btn').setAttribute('aria-expanded', 'false');
            p.closest('.card').classList.remove('menu-open');
        }
    }

    document.addEventListener('click', (e) => {
        if (!e.target.closest('.card-menu')) closeAllMenus(null);
    });

    // "/" focuses the search, Escape closes menus and clears the search
    document.addEventListener('keydown', (e) => {
        const tag = e.target.tagName.toLowerCase();
        if (e.key === '/' && tag !== 'input' && tag !== 'textarea') {
            e.preventDefault();
            search.focus();
        } else if (e.key === 'Escape') {
            closeAllMenus(null);
            if (document.activeElement === search) {
                search.value = '';
                search.dispatchEvent(new Event('input'));
            }
        }
    });

    cards.addEventListener('click', (e) => {
        const card = e.target.closest('.card');
        if (e.target.closest('.card-menu-btn')) {
            e.stopPropagation();
            toggleMenu(card);
        } else if (e.target.closest('.card-rename')) {
            closeAllMenus(null);
            startRename(card);
        } else if (e.target.closest('.card-sold')) {
            closeAllMenus(null);
            toggleSold(card, e.target.closest('.card-sold'));
        } else if (e.target.closest('.card-delete')) {
            closeAllMenus(null);
            deleteSet(card, e.target.closest('.card-delete'));
        }
    });

    function toggleMenu(card) {
        const trigger = card.querySelector('.card-menu-btn');
        const popover = card.querySelector('.card-menu-popover');
        const willOpen = popover.hidden;
        closeAllMenus(willOpen ? popover : null);
        popover.hidden = !willOpen;
        trigger.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
        // lifts the card above its neighbours so the menu is not painted under the next row
        card.classList.toggle('menu-open', willOpen);
    }

    async function deleteSet(card, button) {
        const id = card.dataset.id;
        if (!window.confirm(tr('delete.confirm', card.dataset.number))) return;
        button.disabled = true;
        card.classList.add('deleting');
        try {
            const data = await post('delete', { set_id: id });
            if (data.ok) {
                card.remove();
                items = items.filter((it) => it !== card);
                refreshCount();
                setStatus(tr('delete.success', card.dataset.number), true);
                return;
            }
            setStatus(data.error || tr('delete.failed'), false);
        } catch (err) {
            setStatus(tr('status.network_error', err.message), false);
        }
        button.disabled = false;
        card.classList.remove('deleting');
    }

    function applySoldState(card, sold, soldOn) {
        card.classList.toggle('is-sold', sold);
        let badge = card.querySelector('.sold-badge');
        if (sold && !badge) {
            badge = document.createElement('span');
            badge.className = 'sold-badge';
            badge.textContent = tr('card.sold_badge');
            card.querySelector('.card-image').appendChild(badge);
        } else if (!sold && badge) {
            badge.remove();
        }
        let dateEl = card.querySelector('.card-sold-on');
        if (sold && soldOn) {
            if (!dateEl) {
                dateEl = document.createElement('span');
                dateEl.className = 'card-sold-on';
                card.querySelector('.card-id').appendChild(dateEl);
            }
            dateEl.textContent = ' · ' + tr('card.sold_on', soldOn);
        } else if (dateEl) {
            dateEl.remove();
        }
        card.querySelector('.card-sold').textContent = tr(sold ? 'menu.mark_unsold' : 'menu.mark_sold');
    }

    async function toggleSold(card, button) {
        const next = !card.classList.contains('is-sold');
        button.disabled = true;
        try {
            const data = await post('sold', { set_id: card.dataset.id, sold: next ? '1' : '0' });
            if (data.ok) {
                applySoldState(card, data.sold, data.sold_on);
                refreshCount();
                setStatus(tr(data.sold ? 'sold.success' : 'unsold.success', card.dataset.number), true);
            } else {
                setStatus(data.error || tr('sold.failed'), false);
            }
        } catch (err) {
            setStatus(tr('status.network_error', err.message), false);
        }
        button.disabled = false;
    }

    function startRename(card) {
        if (card.classList.contains('renaming')) return;
        const titleEl = card.querySelector('.card-title');
        const original = titleEl.textContent;
        card.classList.add('renaming');

        const renameForm = document.createElement('form');
        renameForm.className = 'rename-form';
        const field = document.createElement('input');
        field.type = 'text';
        field.className = 'rename-input';
        field.value = original;
        field.maxLength = 200;
        field.setAttribute('aria-label', tr('rename.label'));
        const save = document.createElement('button');
        save.type = 'submit';
        save.className = 'rename-save';
        save.textContent = tr('rename.save');
        const cancel = document.createElement('button');
        cancel.type = 'button';
        cancel.className = 'rename-cancel';
        cancel.textContent = tr('rename.cancel');
        renameForm.append(field, save, cancel);
        titleEl.replaceWith(renameForm);
        field.focus();
        field.select();

        const setDisabled = (disabled) => {
            save.disabled = disabled;
            cancel.disabled = disabled;
            field.disabled = disabled;
        };
        const finish = (title) => {
            const h2 = document.createElement('h2');
            h2.className = 'card-title';
            h2.textContent = title;
            renameForm.replaceWith(h2);
            card.classList.remove('renaming');
            card.dataset.title = title.toLowerCase();
        };

        cancel.addEventListener('click', () => finish(original));
        field.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') {
                e.preventDefault();
                e.stopPropagation();
                finish(original);
            }
        });
        renameForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const next = field.value.trim();
            if (!next || next === original) {
                finish(original);
                return;
            }
            setDisabled(true);
            try {
                const data = await post('rename', { set_id: card.dataset.id, name: next });
                if (data.ok) {
                    finish(data.name);
                    setStatus(tr('rename.success', card.dataset.number), true);
                    return;
                }
                setStatus(data.error || tr('rename.failed'), false);
            } catch (err) {
                setStatus(tr('status.network_error', err.message), false);
            }
            setDisabled(false);
        });
    }
})();
