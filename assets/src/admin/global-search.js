(() => {
    const trigger = document.querySelector('.gs-trigger');
    const dialog = document.getElementById('global-search');
    if (!trigger || !dialog) return;

    const input = dialog.querySelector('input');
    const results = dialog.querySelector('#gs-results');
    const status = dialog.querySelector('.gs-status');
    const storageKey = 'admin.search.' + dialog.dataset.user;
    const icons = {section: 'grid', action: 'plus', record: 'file-text', user: 'user', content: 'file-text'};
    const normalize = value => value.toLocaleLowerCase().replace(/ё/g, 'е').trim();
    let recent = [], menu = [], catalog = [], matches = [], links = [];
    let active = -1, timer, lookup, initial, failed, loading, catalogError;

    if (/Mac|iPhone|iPad/.test(navigator.platform)) trigger.querySelector('kbd').textContent = '⌘ K';

    // Используем то же меню, включая пользовательские пункты и необязательные модули.
    function sections() {
        const items = [];
        for (const link of document.querySelectorAll('.section-menu-left .menu-list a[href]')) {
            const title = link.querySelector('.text')?.textContent.trim();
            if (!title || !link.getAttribute('href') || link.getAttribute('href').startsWith('#')
                || link.hasAttribute('data-method') || link.origin !== location.origin) continue;
            const parent = link.closest('.sub-menu')?.parentElement.querySelector('.menu-item-button .text')
                || link.closest('.center-item')?.querySelector('.center-heading');
            items.push({
                title, kind: 'section', url: link.href, key: 'menu:' + link.pathname,
                detail: parent?.textContent.trim() || ''
            });
        }
        return items;
    }

    function history() {
        try {
            const saved = JSON.parse(sessionStorage.getItem(storageKey));
            if (Array.isArray(saved)) return saved.filter(key => typeof key === 'string').slice(0, 5);
        } catch { /* Хранилище вкладки может быть недоступно. */ }
        return [];
    }

    function remember(key) {
        recent = [key, ...recent.filter(value => value !== key)].slice(0, 5);
        try { sessionStorage.setItem(storageKey, JSON.stringify(recent)); } catch {}
    }

    async function request(q, signal) {
        const body = new URLSearchParams({q});
        if (!q) recent.filter(key => /^([upb]|r:\d+):\d+$/.test(key)).forEach(key => body.append('recent[]', key));
        const response = await fetch(dialog.dataset.url, {
            method: 'POST', signal, body,
            headers: {'X-CSRF-Token': yii.getCsrfToken(), 'X-Requested-With': 'XMLHttpRequest'}
        });
        if (!response.ok) throw new Error();
        const data = await response.json();
        if (!Array.isArray(data)) throw new Error();
        return data;
    }

    function node(tag, className, text) {
        const el = document.createElement(tag);
        el.className = className;
        if (text) el.textContent = text;
        return el;
    }

    function select(index, scroll = true) {
        links[active]?.setAttribute('aria-selected', 'false');
        active = index;
        const link = links[index];
        if (!link) {
            input.removeAttribute('aria-activedescendant');
            return;
        }
        input.setAttribute('aria-activedescendant', link.id);
        link.setAttribute('aria-selected', 'true');
        if (scroll) link.scrollIntoView({block: 'nearest'});
    }

    function render() {
        const selected = links[active]?.dataset.key;
        const term = normalize(input.value);
        const words = term.split(/\s+/);
        const all = [...menu, ...catalog, ...matches];
        const commands = all.filter(item => ['section', 'action'].includes(item.kind)
            && words.every(word => normalize(item.title + ' ' + (item.detail || '')).includes(word)));
        if (term) commands.sort((a, b) => Number(normalize(b.title).startsWith(term)) - Number(normalize(a.title).startsWith(term)));

        const seen = new Set();
        results.replaceChildren();
        links = [];
        active = -1;
        function group(label, items, limit = Infinity) {
            const box = node('div', 'gs-group');
            box.setAttribute('role', 'group');
            box.setAttribute('aria-label', label);
            box.append(node('div', 'gs-heading', label));
            for (const item of items) {
                if (!item || limit === 0) continue;
                const url = new URL(item.url, location.href);
                if (url.origin !== location.origin || seen.has(url.href)) continue;
                seen.add(url.href);
                limit--;
                const index = links.length;
                const row = node('a', 'gs-option');
                row.href = url.href;
                row.id = 'gs-option-' + index;
                row.dataset.key = item.key;
                row.tabIndex = -1;
                row.setAttribute('role', 'option');
                row.setAttribute('aria-selected', 'false');
                const icon = node('i', 'icon-' + icons[item.kind]);
                const enter = node('i', 'icon-corner-down-left');
                icon.setAttribute('aria-hidden', 'true');
                enter.setAttribute('aria-hidden', 'true');
                row.append(icon, node('span', 'gs-title', item.title));
                if (item.detail) row.append(node('span', 'gs-detail', item.detail));
                row.append(enter);
                row.addEventListener('pointermove', event => {
                    if (event.pointerType === 'mouse' && active !== index) select(index, false);
                });
                row.addEventListener('click', () => remember(item.key));
                box.append(row);
                links.push(row);
            }
            if (box.childElementCount > 1) results.append(box);
        }
        const byKind = kind => commands.filter(item => item.kind === kind);
        if (!term) {
            group('Недавние', recent.map(key => all.find(item => item.key === key)));
            group('Быстрые действия', byKind('action'), 4);
            group('Разделы', byKind('section'), 4);
        } else {
            group('Разделы', byKind('section'));
            group('Записи', matches.filter(item => item.kind === 'record'));
            group('Контент', matches.filter(item => item.kind === 'content'));
            group('Пользователи', matches.filter(item => item.kind === 'user'));
            group('Быстрые действия', byKind('action'));
        }
        select(links.length ? Math.max(0, links.findIndex(link => link.dataset.key === selected)) : -1);
        status.textContent = loading || initial ? 'Идёт поиск…'
            : failed || catalogError ? 'Часть результатов недоступна. Попробуйте ещё раз.'
            : term.length === 1 && !/^\d$/.test(term) ? 'Введите ещё один символ для поиска записей'
            : !links.length ? (term ? 'Ничего не найдено. Проверьте запрос или введите #ID.' : 'Введите название или #ID') : '';
    }

    function search() {
        clearTimeout(timer);
        lookup?.abort();
        matches = [];
        active = -1;
        failed = false;
        const q = input.value.trim();
        loading = q.length >= 2 || /^[1-9]$/.test(q);
        render();
        results.scrollTop = 0;
        if (!loading) return;
        timer = setTimeout(async () => {
            lookup = new AbortController();
            const {signal} = lookup;
            try {
                const rows = await request(q, signal);
                if (!signal.aborted) matches = rows;
            } catch {
                if (!signal.aborted) failed = true;
            }
            if (!signal.aborted) {
                loading = false;
                render();
            }
        }, 220);
    }

    async function open() {
        if (dialog.open) return;
        recent = history();
        menu = sections();
        catalog = [];
        catalogError = false;
        input.value = '';
        initial = new AbortController();
        const {signal} = initial;
        dialog.showModal();
        input.focus();
        search();
        try {
            const rows = await request('', signal);
            if (!signal.aborted) catalog = rows;
        } catch {
            if (!signal.aborted) catalogError = true;
        }
        if (!signal.aborted) {
            initial = null;
            if (!input.value.trim() && active === 0) active = -1;
            render();
        }
    }

    trigger.addEventListener('click', open);
    dialog.querySelector('button').addEventListener('click', () => dialog.close());
    dialog.addEventListener('click', event => {
        if (event.target === dialog) dialog.close();
    });
    dialog.addEventListener('close', () => {
        clearTimeout(timer);
        lookup?.abort();
        initial?.abort();
    });
    input.addEventListener('input', search);
    input.addEventListener('keydown', event => {
        if (event.isComposing || !links.length) return;
        if (event.key === 'Enter') {
            event.preventDefault();
            links[active]?.click();
        } else if (['ArrowDown', 'ArrowUp'].includes(event.key)) {
            event.preventDefault();
            select((active + (event.key === 'ArrowDown' ? 1 : -1) + links.length) % links.length);
        }
    });
    document.addEventListener('keydown', event => {
        if (event.defaultPrevented || event.isComposing || event.shiftKey || event.altKey
            || !(event.ctrlKey || event.metaKey) || event.code !== 'KeyK') return;
        if (!dialog.open && document.querySelector('.modal.show, dialog[open]')) return;
        event.preventDefault();
        if (dialog.open) input.select();
        else open();
    });
})();
